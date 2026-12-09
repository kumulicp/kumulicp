<?php

namespace App\Support\InstanceSettings;

use Illuminate\Support\Facades\Lang;

/**
 * What every app says of the settings they share (docs/app-plan-settings-plan.md, Slice 1): replicas, resources,
 * ingress, autoscaling, sign-in, the Redis and the MariaDB an app installs with it. The built-in apps, a generic app, a
 * chart from the catalog and an app from a plugin name them alike, so the page can give them the same group, label
 * and description once, instead of every profile declaring them.
 *
 * It only supplies what a definition leaves out: a profile that declares its own label, description or group keeps it.
 * The group of a name is the first of the patterns below that matches; the label and description are the
 * `admin.standard_settings.names.<name>` strings, so they are translated, and a name without them has none.
 */
final class StandardSettings
{
    /** The groups of the names that are alike across apps, by the pattern of the name, first match wins */
    private const GROUPS = [
        '/^(replicaCount$|updateStrategy|hpa-)/' => 'scaling',
        '/^cronjob-/' => 'cronjob',
        '/^resources-/' => 'resources',
        '/^ingress-/' => 'ingress',
        '/^(oidc-|ldap-|enable-sso$)/' => 'signin',
        '/-mail-smtp-|^([a-z]+-)?mail-/' => 'mail',
        '/(Probe|^probe)-/' => 'probes',
        '/^persistence-/' => 'storage',
        '/^image-/' => 'image',
        '/^[a-z]+-php-/' => 'php',
        '/^preview-/' => 'preview',
        '/^(redis|mariadb)$|^externalDatabase-/' => 'services',
    ];

    /** Names an app puts its own name in front of, that are the same setting in every app that has it */
    private const ALIASES = ['/^(nextcloud|civicrm|wordpress)-(mail|php)-/' => '$2-'];

    public static function group(string $name): ?string
    {
        foreach (self::GROUPS as $pattern => $group) {
            if (preg_match($pattern, $name)) {
                return $group;
            }
        }

        return null;
    }

    public static function label(string $name): ?string
    {
        return self::string($name, 'label');
    }

    public static function description(string $name): ?string
    {
        return self::string($name, 'description');
    }

    private static function string(string $name, string $part): ?string
    {
        foreach ([$name, self::alias($name)] as $candidate) {
            $key = "admin.standard_settings.names.{$candidate}.{$part}";

            if (Lang::has($key)) {
                return __($key);
            }
        }

        return null;
    }

    /** The name without the app's own name in front of it, which says what every app means by it */
    private static function alias(string $name): string
    {
        return (string) preg_replace(array_keys(self::ALIASES), array_values(self::ALIASES), $name);
    }
}
