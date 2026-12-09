# Declaring an app's settings

What an app's profile (or a plugin, or the chart catalog) says about the settings it has decides how every admin page shows
them: the app's edit page, the plan's configuration page and the bulk editor. They all read one definition, so a setting
looks and groups the same on each. See `docs/app-plan-settings-plan.md` for how the pages are built.

## The shape

A profile's `$configurations` is a map of definitions by name:

```php
protected $configurations = [
    'replicaCount' => [
        'name' => 'replicaCount',
        'type' => 'int',               // string, int, bool, password, textarea, enum, yaml or json
        'default' => 1,
        'validations' => 'integer|required|min:0',
        'persistent' => false,         // true: fixed when the app is activated, the plan no longer changes it
        'personalized' => false,       // true: the customer may change it on their own page (a plan may say otherwise)
    ],
];
```

Only `name`, `type` and `default` are needed. What a definition leaves out is filled in by
`ConfigurationDefinition::normalize()`, the same way for every app:

| Key | When the definition does not declare it |
| --- | --- |
| `label` | the standard name's label, else the name written as words (`custom-number` is "Custom Number") |
| `description` | the standard name's description, else none |
| `group` | the standard name's group, else the first part of the name before a `-`, else `general` |
| `options` | none; an `enum` needs `[['text' => ..., 'value' => ...]]` |
| `editor` | none; `key_value` shows a flat map of text as rows |
| `aspect` | none; it then belongs to the release (`AspectInputs::DEFAULT_CONFIGURATION_ASPECT`) |

**A label, description or group that is declared always wins.** Keys that are not listed here (a plugin's own) are kept.

## The standard names

Replicas, autoscaling (`hpa-*`), resources (`resources-*`), ingress, sign-in (`oidc-*`, `ldap-*`), mail, health checks, storage, the
image, the scheduled job (`cronjob-*`) and the Redis and MariaDB an app installs with it have a label, a description
and a group in `StandardSettings`, in both languages (`admin.standard_settings.names.<name>` in `resources/lang`).
Use the same names for the same things, and the setting is labelled and grouped without a line of work.

An app that puts its own name in front of a mail or PHP setting (`nextcloud-mail-smtp-host`, `civicrm-php-memory-limit`) is
read as the setting every app means (`mail-smtp-host`, `php-memory-limit`).

A name that is only the app's (`nextcloud-trusted-domains`) has no standard label: declare one on the definition, or add it
to `admin.standard_settings.names` in both languages if it should be translated (a static `$configurations` cannot call `__()`).

## What the pages show

- **Group headings** come from `group`; the title is `admin.instance_settings.groups.<group>`, else the group written as words.
- **"Set at activation"** is `persistent`. The plan changes what a new app starts with; the app does not follow it afterwards.
- **"Customers can change this"** is `personalized`, which the plan may turn on or off for the setting
  (`ConfigurationDefinition::personalized()`).
- **A feature's settings** (`admin_settings()` of an `AppFeature`) are a map by name; a list of entries that carry their `name` also works.
  `FeatureSettings::schema()` gives each a label, a type (`string`, `int`, `bool` or `password`) and whether it is a secret.

## The chart catalog

`ChartConventionDetector` builds the settings of a catalog chart from the concerns it finds (replicas, resources, ingress), with the
standard names, and says the group of each. A chart gets nothing it does not expose.

## Checking it

`php artisan settings:audit` lists what an instance holds that nothing declares, and `--plans` does the same for the plans. The
tests in `tests/Feature/Applications/ConfigurationDefinitionTest.php` show how a definition is filled in.
