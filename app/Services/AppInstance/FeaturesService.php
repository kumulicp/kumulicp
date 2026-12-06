<?php

namespace App\Services\AppInstance;

use App\AppInstance;
use App\AppPlan;
use App\AppRole;
use App\Integrations\Applications\AppFeature;
use App\Support\Facades\Application;
use Illuminate\Support\Arr;
use InvalidArgumentException;

class FeaturesService
{
    private $features = [];

    private $plan;

    public $app_instance;

    private $updated_features = [];

    public function __construct(AppInstance $app_instance)
    {
        $this->app_instance = Application::instance($app_instance);
        $this->build();
    }

    private function build()
    {
        $app_features = Application::features($this->app_instance->application->slug, $this->app_instance->get());
        $currency = $this->app_instance->organization?->billingCurrency() ?? 'USD';

        foreach ($app_features as $app_feature) {
            $name = $app_feature->name;

            $this->features[$name] = array_merge(
                (array) $app_feature,
                [
                    'class' => $app_feature,
                    'plan_status' => $this->plan()?->featureValue("$name.status"),
                    'price' => $this->plan()?->featurePriceAmount($name, $currency),
                    'price_id' => $this->plan()?->featurePriceId($name, $currency),
                    'status' => $this->status($name),
                    'settings' => $this->settings($app_feature),
                    'override' => $this->override($name),
                ]);
        }
    }

    public function all()
    {
        return $this->features;
    }

    public function feature(string $name)
    {
        return $this->features[$name];
    }

    public function paidFeatures()
    {
        $features = collect();
        foreach ($this->all() as $feature) {
            if (Arr::get($feature, 'price') && Arr::get($feature, 'price_id')) {
                $features->push($feature);
            }
        }

        return $features;
    }

    public function active()
    {
        $features = [];

        foreach ($this->features as $name => $feature) {
            if ($this->isActive($name)) {
                $features[$name] = $feature;
            }
        }

        return $features;
    }

    public function optional()
    {
        $this->build();
        $features = [];

        foreach ($this->features as $name => $feature) {
            if ($feature['plan_status'] == 'optional') {
                $features[$name] = $feature;
            }
        }

        return $features;
    }

    public function isActive(string $name)
    {
        $override = $this->hasOverride($name);

        return ($override && $this->app_instance->feature("$name.status") === 'enabled')
                || (! $override
                    && ($this->plan()->featureStatus($name) === 'enabled'
                    || ($this->plan()->featureStatus($name) === 'optional' && $this->app_instance->feature("$name.status") === 'enabled')));
    }

    public function update(array $features)
    {
        foreach ($this->optional() as $name => $feature) {
            // An admin's override is not the customer's to change, and was not changed
            if ($this->hasOverride($name)) {
                continue;
            }

            $current_status = $feature['status'];
            $status = 'disabled';

            if (array_key_exists($name, $features)) {
                if (is_string($features[$name])) {
                    $status = $features[$name] == true ? 'enabled' : 'disabled';
                } elseif (is_array($features[$name])) {
                    $status = $features[$name]['status'];
                } elseif (is_bool($features[$name])) {
                    $status = $features[$name] == true ? 'enabled' : 'disabled';
                }
            }

            $this->updateStatus($name, $status);

            if ($current_status !== $status) {
                array_push($this->updated_features, $this->features[$name]);
            }
        }
        $this->updateSettingFeatures();
    }

    public function updateSettingFeatures()
    {
        $stored = (array) $this->app_instance->setting('features');

        $parsed_features = collect($this->features)->map(function ($feature, $name) use ($stored) {
            $entry = [
                'name' => $feature['name'],
                'status' => $feature['status'],
                'override' => $feature['override'],
            ];

            // What an admin overrode it with, and the choice it gives back, are kept
            return $feature['override'] ? $entry + Arr::only((array) Arr::get($stored, $name), ['settings', 'previous']) : $entry;
        });

        $this->app_instance->updateSetting('features', $parsed_features->all());
    }

    public function updatedFeatures()
    {
        return collect($this->updated_features);
    }

    public function hasRolesDependentOnUpdatedFeatures()
    {
        foreach ($this->updatedFeatures() as $feature) {
            // only features that are disabled will affect user permissions
            if ($feature['status'] === 'disabled') {
                if (AppRole::whereJsonContains('required_features', $feature['name'])->count() > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    public function setPlan(AppPlan $plan)
    {
        $this->plan = $plan;

        return $this;
    }

    private function plan()
    {
        if (! $this->plan) {
            $this->plan = $this->app_instance->plan;
        }

        return $this->plan;
    }

    private function status($name)
    {
        if ($this->hasOverride($name)) {
            return $this->app_instance->feature("$name.status");
        } else {
            $plan_feature_status = $this->plan()?->featureValue("$name.status");

            if ($plan_feature_status == 'enabled') {
                return 'enabled';
            } elseif ($plan_feature_status == 'optional') {
                $app_feature_status = $this->app_instance->feature("$name.status");

                return $app_feature_status ?? 'disabled';
            }
        }

        return 'disabled';
    }

    private function updateStatus($name, $status)
    {
        if (! $this->hasOverride($name)) {
            switch ($this->plan()->featureValue("$name.status")) {
                case 'enabled':
                    $this->features[$name]['status'] = 'enabled';
                    break;
                case 'disabled':
                    $this->features[$name]['status'] = 'disabled';
                    break;
                case 'optional':
                    $this->features[$name]['status'] = $status;
                    break;
            }
        }
    }

    public function settings(AppFeature $app_feature)
    {
        $name = $app_feature->name;
        $settings = [];
        $auto_settings = [];
        if ($this->hasOverride($name)) {
            $settings = $this->app_instance->feature("$name.settings") ?? [];
        } else {
            $settings = $this->plan()?->featureValue("$name.settings") ?? [];
        }

        $auto_settings = $this->autoSettings($app_feature);

        return array_merge($settings, $auto_settings);
    }

    private function autoSettings(AppFeature $app_feature)
    {
        $settings = [];
        if (method_exists($app_feature, 'auto_settings')) {
            foreach ($app_feature->auto_settings() as $setting) {
                $settings[$setting['name']] = $setting['value'];
            }
        }

        return $settings;
    }

    public function appFeature($feature, $info = null)
    {
        switch (gettype($info)) {
            case 'string':
                $info_array = [$info];
                break;
            case 'array':
                $info_array = $info;
                break;
            default:
                $info_array = [];
                break;
        }

        $get = implode('.', array_merge([$feature], $info_array));

        return Arr::get($this->features, $get);
    }

    private function override($name)
    {
        return Arr::get($this->app_instance->feature($name), 'override', false) === true;
    }

    private function hasOverride($name)
    {
        return Arr::get($this->features, "$name.override", false) === true;
    }

    public function setFeatureOverride($name, $override = false)
    {
        $this->features[$name]['override'] = $override;
    }

    public function rebuild()
    {
        $this->build();

        return $this;
    }

    /**
     * Overrides the plan for this app: the feature is on or off, with the settings given, whatever the plan says and
     * whatever the customer chose, and a later change of the plan does not reach it. What the customer had chosen is
     * kept (`previous`), and is what removeOverride() gives back.
     *
     * @param  string  $status  'enabled' or 'disabled'; anything else is refused
     * @param  array<string, mixed>  $settings  by the names the feature declares in admin_settings()
     */
    public function applyOverride(string $name, string $status, array $settings = []): void
    {
        $feature = $this->features[$name] ?? throw new InvalidArgumentException("The app has no feature '{$name}'");

        if (! in_array($status, ['enabled', 'disabled'], true)) {
            throw new InvalidArgumentException("A feature is 'enabled' or 'disabled', not '{$status}'");
        }

        if ($unknown = array_diff(array_keys($settings), array_keys($feature['class']->admin_settings()))) {
            throw new InvalidArgumentException("The feature '{$name}' has no setting ".implode(', ', $unknown));
        }

        $stored = (array) $this->app_instance->feature($name);
        $before = $feature['status'];

        $this->write($name, [
            'name' => $name,
            'status' => $status,
            'override' => true,
            'settings' => $settings,
            // Already overridden: what it gives back is still the customer's choice, not this override
            'previous' => $this->hasOverride($name) ? Arr::get($stored, 'previous', []) : ['status' => Arr::get($stored, 'status')],
        ], $before);
    }

    /**
     * Gives the feature back to the plan and the customer: what the customer had chosen, where the plan lets them.
     */
    public function removeOverride(string $name): void
    {
        $feature = $this->features[$name] ?? throw new InvalidArgumentException("The app has no feature '{$name}'");

        if (! $this->hasOverride($name)) {
            return;
        }

        $previous = Arr::get((array) $this->app_instance->feature($name), 'previous.status');

        $this->write($name, ['name' => $name, 'status' => $previous ?? 'disabled', 'override' => false], $feature['status']);
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function write(string $name, array $entry, string $before): void
    {
        $this->app_instance->get()->updateSettings(["features.{$name}" => $entry]);
        $this->rebuild();

        if ($this->features[$name]['status'] !== $before) {
            $this->updated_features[] = $this->features[$name];
        }
    }
}
