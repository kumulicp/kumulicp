<?php

namespace App\Support\InstanceSettings;

use App\Actions\Apps\ApplicationVolumeResize;
use App\Actions\Apps\ApplicationWebMove;
use App\AppInstance;
use App\Services\AppInstance\PendingAppChanges;
use App\Support\Facades\Application;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Every key an app instance's settings may hold, and every configuration, and whose they are
 * (docs/instance-settings-plan.md, "The pieces"): the one place that knows the list.
 *
 * A top-level key is the core's (CORE below) or one a profile declares for itself (AppProfile::instanceSettings(),
 * for a plugin that keeps a few of its own). Each has a kind (what the plan's model calls it), who may write it, and
 * the aspect of the instance a change to it puts out of date, where it is not the default.
 *
 * A configuration is declared by the profile ($configurations, and what an extension adds), or by the plan
 * (`additionalConfigs`). Its owners are the admin, and the customer too when the profile says it is personalized.
 */
final class InstanceSettings
{
    // The kinds
    public const VALUE = 'value';

    public const FEATURE = 'feature';

    public const VOLUME = 'volume';

    public const SYSTEM = 'system';

    // The owners: who may write it
    public const ADMIN = 'admin';

    public const CUSTOMER = 'customer';

    public const OWNERS = [self::ADMIN, self::CUSTOMER, self::SYSTEM];

    // Where a declaration is from
    public const CORE_SOURCE = 'core';

    public const PROFILE_SOURCE = 'profile';

    /**
     * The core's keys. `legacy` ones are going away: the volume stack stops writing them.
     *
     * @var array<string, array{kind: string, owners: array<int, string>, legacy?: bool}>
     */
    private const CORE = [
        'configurations' => ['kind' => self::VALUE, 'owners' => [self::ADMIN, self::CUSTOMER]],
        'override' => ['kind' => self::VALUE, 'owners' => [self::ADMIN]],
        'features' => ['kind' => self::FEATURE, 'owners' => [self::ADMIN, self::CUSTOMER]],
        'volumes' => ['kind' => self::VOLUME, 'owners' => [self::ADMIN]],
        'self_registration_enabled' => ['kind' => self::VALUE, 'owners' => [self::CUSTOMER]],
        'sso' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        'sso_client_id' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        'sso_client_secret' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        'site_api_key' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        'availability' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        'maintenance' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        PendingAppChanges::SETTING => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        ApplicationWebMove::QUIESCE_SETTING => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        ApplicationVolumeResize::STOP_SETTING => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        'managed_externally' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        'storage_quota' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM]],
        'expand_storage' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM], 'legacy' => true],
        'existing_claim' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM], 'legacy' => true],
        'chart_storage' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM], 'legacy' => true],
        // Where what was set aside is kept, until a later release removes it (see IgnoredOverrides)
        'legacy' => ['kind' => self::SYSTEM, 'owners' => [self::SYSTEM], 'legacy' => true],
    ];

    /** A key a profile declares is one word, so it is one key and not a path */
    private const KEY = '/^[a-z][a-z0-9_]*$/';

    /**
     * @param  array<string, array{kind: string, owners: array<int, string>, aspect: string|null, source: string, legacy: bool}>  $keys
     */
    private function __construct(private AppInstance $app_instance, private array $keys) {}

    public static function for(AppInstance $app_instance): self
    {
        $keys = [];

        foreach (self::CORE as $key => $entry) {
            $keys[$key] = $entry + ['aspect' => null, 'source' => self::CORE_SOURCE, 'legacy' => false];
        }

        foreach (self::normalize(Application::profileFor($app_instance)->instanceSettings()) as $key => $entry) {
            $keys[$key] = $entry;
        }

        return new self($app_instance, $keys);
    }

    /** Whether the core knows a key, which needs no profile to say so */
    public static function isCore(string $key): bool
    {
        return array_key_exists($key, self::CORE);
    }

    /**
     * The keys a profile declares for itself, checked: a typing mistake is found when it is read, as a volume's is.
     *
     * @param  array<string, mixed>  $declared  `key => ['owner' => 'system'|'admin'|'customer', 'aspect' => ?string]`
     * @return array<string, array{kind: string, owners: array<int, string>, aspect: string|null, source: string, legacy: bool}>
     */
    public static function normalize(array $declared): array
    {
        $keys = [];

        foreach ($declared as $key => $entry) {
            $key = (string) $key;

            if (! preg_match(self::KEY, $key)) {
                throw new InvalidArgumentException("A setting a profile declares is named in lowercase letters, digits and underscores, with no dots: '{$key}'");
            }

            if (self::isCore($key)) {
                throw new InvalidArgumentException("The setting '{$key}' is the core's, and is not for a profile to declare");
            }

            if (! is_array($entry) || ! in_array($entry['owner'] ?? null, self::OWNERS, true)) {
                throw new InvalidArgumentException("The setting '{$key}' needs an owner: ".implode(', ', self::OWNERS));
            }

            if ($unknown = array_diff(array_keys($entry), ['owner', 'aspect'])) {
                throw new InvalidArgumentException("The setting '{$key}' has no ".implode(', ', $unknown));
            }

            $keys[$key] = [
                'kind' => self::SYSTEM === $entry['owner'] ? self::SYSTEM : self::VALUE,
                'owners' => [$entry['owner']],
                'aspect' => $entry['aspect'] ?? null,
                'source' => self::PROFILE_SOURCE,
                'legacy' => false,
            ];
        }

        return $keys;
    }

    /**
     * The keys an owner may write: what the admin's page offers to change, for 'admin'.
     *
     * @return array<int, string>
     */
    public function ownedBy(string $owner): array
    {
        return array_keys(array_filter($this->keys, fn (array $entry) => in_array($owner, $entry['owners'], true)));
    }

    /** @return array<int, string> */
    public function keys(): array
    {
        return array_keys($this->keys);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->keys);
    }

    /**
     * @return array{kind: string, owners: array<int, string>, aspect: string|null, source: string, legacy: bool}|null
     */
    public function get(string $key): ?array
    {
        return $this->keys[$key] ?? null;
    }

    /**
     * A configuration the profile or the plan declares: its definition, whether it is persistent (the profile's flag,
     * or the plan's own for one it adds) and who may write it. Null for a name nothing declares.
     *
     * @return array{definition: array<string, mixed>, persistent: bool, personalized: bool, owners: array<int, string>, aspect: string|null, added: bool}|null
     */
    public function configuration(string $name): ?array
    {
        $profile = Application::profileFor($this->app_instance);
        $definition = $profile->configuration($name);
        $added = Arr::get((array) $this->app_instance->plan?->additionalConfigs(), $name);

        if (! is_array($definition) && ! is_array($added)) {
            return null;
        }

        // The profile's definition, else the plan's: the profile's wins for a name both have
        $source = is_array($definition) ? $definition : $added;
        $persistent = (bool) Arr::get((array) $definition, 'persistent', false) || (bool) Arr::get((array) $added, 'persistent', false);
        // The plan's choice, else the profile's flag, as SettingValue reads it. A configuration only the plan adds is not
        // the customer's
        $personalized = is_array($definition) && ConfigurationDefinition::personalized($definition, $this->app_instance->plan, $name);

        return [
            'definition' => $source,
            'persistent' => $persistent,
            'personalized' => $personalized,
            'owners' => $personalized ? [self::ADMIN, self::CUSTOMER] : [self::ADMIN],
            'aspect' => Arr::get($source, 'aspect'),
            'added' => ! is_array($definition),
        ];
    }

    /**
     * Says when a setting that nothing declares is written, and never refuses it: the plan's slice 1 only watches.
     * A plugin's own key is the case it is for, until the plugin declares it (AppProfile::instanceSettings()). It
     * says it once an hour for each key of each app, so that a key written on every release is one line.
     */
    public static function guard(AppInstance $app_instance, string $path): void
    {
        $key = Str::before($path, '.');

        if (self::isCore($key)) {
            return;
        }

        try {
            if (self::for($app_instance)->has($key)) {
                return;
            }

            if (Cache::add("instance-settings.undeclared.{$app_instance->application_id}.{$key}", true, now()->addHour())) {
                Log::warning("The setting '{$key}' is written to an app instance and is not declared by its app", [
                    'app_instance_id' => $app_instance->id,
                    'application_id' => $app_instance->application_id,
                    'key' => $key,
                ]);
            }
        } catch (Throwable) {
            // Watching must not stop a write
        }
    }
}
