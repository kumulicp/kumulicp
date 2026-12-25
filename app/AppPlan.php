<?php

namespace App;

use App\Enums\AccessType;
use App\Enums\ApplicationSource;
use App\Services\Application\PlanSecretsService;
use App\Support\Billing\HasPlanPrices;
use App\Support\Facades\Application as ApplicationFacade;
use App\Support\Facades\Subscription;
use App\Support\Facades\Tenancy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $application_id
 * @property string $name
 * @property array|null $settings
 * @property bool $is_default
 * @property bool $payment_enabled
 * @property bool $domain_enabled
 * @property bool $archive
 * @property bool $hidden
 * @property array|null $features
 * @property int|null $web_server_id
 * @property int|null $database_server_id
 * @property int|null $sso_server_id
 * @property int|null $shared_app_id
 * @property int|null $version_group_id
 * @property-read Application|null $application
 * @property-read Collection<int, AppInstance> $subscribers
 * @property-read Server|null $web_server
 * @property-read Server|null $database_server
 * @property-read Server|null $sso_server
 * @property-read AppInstance|null $shared_app
 * @property-read AppInstance|null $instance
 */
class AppPlan extends Model
{
    use HasFactory;
    use HasPlanPrices;

    private $app_instance;

    protected $casts = [
        'settings' => 'array',
        'is_default' => 'boolean',
        'payment_enabled' => 'boolean',
        'domain_enabled' => 'boolean',
        'archive' => 'boolean',
        'hidden' => 'boolean',
        'features' => 'array',
    ];

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo('App\Application', 'application_id');
    }

    /**
     * The group of versions this plan is upgraded within. A plan that picks none
     * follows the default group of its app (see versionGroup()).
     *
     * @return BelongsTo<AppVersionGroup, $this>
     */
    public function selectedVersionGroup(): BelongsTo
    {
        return $this->belongsTo(AppVersionGroup::class, 'version_group_id');
    }

    /**
     * The group of versions this plan is upgraded within.
     */
    public function versionGroup(): AppVersionGroup
    {
        return $this->selectedVersionGroup ?? $this->application->defaultVersionGroup();
    }

    /**
     * The version new installs of this plan get, and that its installs are
     * upgraded to: the enabled one of its group.
     */
    public function activeVersion(): ?AppVersion
    {
        return $this->versionGroup()->activeVersion;
    }

    public function subscribers()
    {
        return $this->hasMany('App\AppInstance', 'plan_id');
    }

    /**
     * The settings the plan will have with its next version, while they are being prepared.
     *
     * @return HasOne<AppPlanDraft, $this>
     */
    public function draft(): HasOne
    {
        return $this->hasOne(AppPlanDraft::class, 'app_plan_id');
    }

    /**
     * The states the plan has been left in, oldest first (see PlanRevisions).
     *
     * @return HasMany<AppPlanRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(AppPlanRevision::class)->orderBy('number');
    }

    public function web_server()
    {
        return $this->belongsTo('App\Server', 'web_server_id');
    }

    public function database_server()
    {
        return $this->belongsTo('App\Server', 'database_server_id');
    }

    public function sso_server()
    {
        return $this->belongsTo('App\Server', 'sso_server_id');
    }

    public function shared_app()
    {
        return $this->belongsTo('App\AppInstance', 'shared_app_id');
    }

    // The single AppInstance this plan was auto-generated for when a shared
    // app is added (see SharedApps::store()). Only meaningful for a hidden
    // plan -- a regular, user-facing plan can have many subscribers.
    public function instance()
    {
        return $this->hasOne('App\AppInstance', 'plan_id');
    }

    // Whether the plan has settings, features, configurations and secrets worth
    // showing. A plan a customer can pick always does. A shared app's hidden plan
    // only does for an app with a registered profile (source `profile`): the
    // profile is what defines those. A generic app, like GitLab, has none, and
    // kumulicp only manages its users centrally.
    //
    // Uses getAttribute() rather than $this->hidden: the "hidden" column
    // collides with Eloquent Model's own protected $hidden property (used
    // for array/JSON serialization), so a direct property access here would
    // silently read that instead of the database column.
    public function hasFullSettings(): bool
    {
        return ! $this->getAttribute('hidden') || $this->application->source === ApplicationSource::Profile;
    }

    // Whether this plan connects to an app that is already running (shared),
    // instead of each organization activating one of its own.
    public function usesSharedApp(): bool
    {
        return $this->setting('server_type') === 'shared';
    }

    /**
     * Which of the plan's admin tabs have anything to configure. Features,
     * configurations (the helm chart) and secrets of a plan that connects to a
     * shared app are set on the shared app itself, so they only matter here for
     * a plan that gets its own app. Features are the exception for a multisite
     * app (like ERPNext), where each organization's site keeps its own.
     *
     * What organizations pay for is the exception: it's only for the plans organizations subscribe to, so a
     * shared app's hidden plan has none, and nor does a single-organization install, where nobody subscribes.
     * The features tab is not there either: a single-organization install offers every feature when an app is activated.
     *
     * @return array{subscription: bool, features: bool, configurations: bool, secrets: bool, history: bool}
     */
    public function tabs(): array
    {
        $full = $this->hasFullSettings();
        $shared = $this->usesSharedApp();
        $multisite = $shared && ApplicationFacade::profileFor($this)->isCompatible('multisite');

        return [
            'subscription' => ! $this->getAttribute('hidden') && Tenancy::isMulti(),
            // Which features are on is chosen when the app is activated in a single-organization install
            'features' => $full && (! $shared || $multisite) && ! Tenancy::isSingle(),
            'configurations' => $full && ! $shared,
            'secrets' => $full && ! $shared,
            'history' => $full,
        ];
    }

    /**
     * @param  string|null  $currency  the currency the prices are shown in; the default currency when none is given
     */
    public function displayFeatures(?string $currency = null)
    {
        $basic_label = Subscription::base()->accessTypeLabel(AccessType::BASIC);

        return [
            'prices' => collect([
                [
                    'name' => 'Base Price',
                    'description' => '$'.$this->amountFor('base', $currency),
                    'price' => $this->amountFor('base', $currency),
                ],
                [
                    'name' => 'Users',
                    'description' => '$'.$this->amountFor('standard', $currency).' per user',
                    'price' => $this->amountFor('standard', $currency),
                ],
                [
                    'name' => Str::plural(strtolower($basic_label)),
                    'description' => '$'.$this->amountFor('basic', $currency).' for every '.$this->setting('basic.amount').' '.Str::plural(strtolower($basic_label)),
                    'price' => $this->amountFor('basic', $currency),
                ],
                [
                    'name' => 'Additional Storage',
                    'description' => '$'.$this->amountFor('storage', $currency).' for every '.$this->setting('storage.amount').'GB',
                    'price' => $this->amountFor('storage', $currency),
                ],
            ])->filter(function ($feature) {
                return ! empty($feature['description']) && ! empty($feature['price']);
            })->values(),
            'features' => $this->features,
        ];
    }

    public function additionalConfigs()
    {
        $configs = [];
        foreach (Arr::get($this->settings, 'additionalConfigs', []) as $key => $config) {
            $config['value'] = Arr::get($this->settings, "configurations.$key");
            $config['additional'] = true;

            $configs[$key] = $config;
        }

        return $configs;
    }

    public function dependsOn()
    {
        return 'app_instance';
    }

    public function hasValue($value)
    {
        return $this->$value ? true : false;
    }

    public function featureEnabled(string $name)
    {
        return $this->featureValue("$name.status") == 'enabled';
    }

    public function featureStatus(string $name)
    {
        return $this->featureValue("$name.status");
    }

    public function featureValue(string $name)
    {
        return Arr::get($this->settings, "features.$name", null);
    }

    public function setting($setting, $default = null)
    {
        return is_array($this->settings) ? Arr::get($this->settings, $setting, $default) : $default;
    }

    public function selfRegistrationEnabled(): bool
    {
        return (bool) $this->setting('self_registration_enabled');
    }

    /**
     * The kinds of domain an app on this plan can be reached at: subdomains, primary,
     * base or parent.
     *
     * @return array<int, string>
     */
    public function domainOptions(): array
    {
        $options = $this->setting('domain_option', []);

        return is_array($options) ? array_values($options) : [];
    }

    /**
     * Determine whether the given domain type(s) are allowed for an app on this plan.
     *
     * @param  string|array<int, string>  $types
     */
    public function hasDomainOption($types): bool
    {
        return count(array_intersect((array) $types, $this->domainOptions())) > 0;
    }

    /**
     * Whether the domain of an app on this plan can be changed once it is activated.
     */
    public function canUpdateDomain(): bool
    {
        return (bool) $this->setting('can_update_domain');
    }

    /**
     * The app an app on this plan is an addon to (a CiviCRM in a WordPress), which has to be
     * activated first.
     */
    public function parentApplication(): ?Application
    {
        $id = $this->setting('parent_app_id');

        return $id ? Application::find($id) : null;
    }

    // The settings that are safe to send to the browser: everything except the
    // plan's custom secrets (see PlanSecretsService), which only the server uses.
    /**
     * What the admin pages are shown. A plan not made through the admin form
     * (or one that was reset) can lack the pricing components, which the pages
     * read directly, so each one is always present. Prices live in plan_prices,
     * so they are laid back over the settings in the shape the admin forms expect.
     *
     * @return array<string, mixed>
     */
    public function publicSettings(): array
    {
        $settings = Arr::except($this->settings ?? [], [PlanSecretsService::SETTING]);

        foreach (['base', 'standard', 'basic', 'storage', 'application'] as $component) {
            $settings[$component] ??= [];
        }

        return $this->overlayPrices($settings);
    }

    public function updateSetting($setting, $value)
    {
        $settings = $this->settings ?? [];

        // A path, as setting() reads it: a dotted name as one key would be found first by Arr::get, and shadow
        // what is written as a path
        Arr::set($settings, $setting, $value);

        $this->settings = $settings;
        $this->save();
    }

    public function updateSettings(array $settings)
    {
        $current_settings = $this->settings;
        foreach ($settings as $setting => $value) {
            Arr::set($current_settings, $setting, $value);
        }

        $this->settings = $current_settings;
    }

    public function scopeActive($query)
    {
        return $query->where('archive', 0);
    }

    public function scopeVisible($query)
    {
        return $query->where('hidden', 0);
    }
}
