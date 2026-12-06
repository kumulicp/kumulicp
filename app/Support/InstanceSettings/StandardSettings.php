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
        '/-mail-smtp-|^mail-/' => 'mail',
        '/(Probe|^probe)-/' => 'probes',
        '/^persistence-/' => 'storage',
        '/^image-/' => 'image',
        '/^(redis|mariadb)$|^externalDatabase-/' => 'services',
    ];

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
        $key = "admin.standard_settings.names.{$name}.{$part}";

        return Lang::has($key) ? __($key) : null;
    }
}
