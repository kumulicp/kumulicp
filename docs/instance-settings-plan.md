# Plan: instance settings, one way

Status: proposed, for review. Nothing here is built. It follows the volume stack (#299 to #309) and is written
against `volumes/fingerprint`, the top of it: the volume settings already live at `volumes.<name>`, the charts
read them through `Volumes`, and the admin edit page has a Volumes card. What this plan does is take what
the volume work did for one kind of setting and do it for the rest, so there is one way to define, resolve,
show, edit and fingerprint a setting.

The next session is the plan and profile overhaul (like volumes, for the app plan's configuration and the
profile's `$configurations`). This plan keeps that in view: see "What the next session inherits".

## Why

`app_instances.settings` is one JSON column that holds three different things, and the admin edit page lets
an admin rewrite all of it in one textarea.

1. **What an admin chose for this instance**: configuration values, features.
2. **What the organization chose**: self-registration, and in principle "personalized" configurations.
3. **What the system keeps there for itself**: SSO ids and secrets, availability, maintenance, pending
   changes, the Helm release's name, a move's quiesce flag.

Problems found reading it (each checked in the code, not assumed):

- **A configuration has two stores, chosen silently.** `AppInstanceService::configuration()` reads
  `override.<name>` if the configuration is *not* `persistent`, and `configurations.<name>` if it *is*
  `persistent` (or `personalized`). The other store is ignored. So `override.<x>` on a persistent
  configuration does nothing, and `configurations.<x>` on a non-persistent one does nothing. An admin can't
  tell which applies without reading the profile.
- **Ignored keys still count.** `ReleaseAspect` and `SettingsAspect` fingerprint every `configurations` and
  `override` key of the instance by its aspect, live or not. A key that changes nothing can put an app out
  of date.
- **`override` is hand-written JSON only.** Nothing in the UI sets `override.*`, and nothing sets a feature's
  `override`. The textarea is the only way.
- **The textarea replaces everything.** `Applications@update` does `$app->settings = json_decode(...)`. It
  is not locked, so it can erase what the system wrote since the page was opened (`AvailabilityService` takes
  `lockForUpdate()` on the same column for exactly that reason). It also shows and posts `sso_client_secret`
  and `site_api_key` (encrypted, but still secrets) because the page is given `$app->settings` whole.
- **`override` also holds bookkeeping.** `override.chart.*` (the release's name, written by the charts) and
  `override.pvc.*` live beside what an admin chose, so "override" means two things.
- **Features are written in two shapes.** `FeaturesService::updateSettingFeatures()` writes
  `{name, status, override}`, `save()` writes `{name, status, settings}` and drops `override`. I found no
  caller of `save()`. All five features today return `[]` from `admin_settings()`, so feature settings are a
  hook with nothing behind it.
- **Two flags nobody sets.** `personalized` (org-editable configuration) and `aspect` (which fingerprint a
  configuration belongs to) are read, but no profile declares either, and no admin screen sets them. They can
  only arrive through a plan's `additionalConfigs`. The org-facing personalized screen is unreachable unless
  production data says otherwise (the audit checks).
- **`persistent` mostly stopped being about volumes.** 31 of the 164 declared configurations are persistent. The
  volume stack removes 12 of the 23 in Nextcloud, CiviCRM and WordPress (the generic chart keeps its
  `persistence-*` list, which is plan data). What is left is the install-time and topology settings: `redis`,
  `mariadb`, `replicaCount`, `rbac-enabled`, and the initial `username` / `civicrm-username` /
  `civicrm-email`, plus the generic chart's `env`. They mean "fixed when the app was activated".

## Inventory

Every key in `app_instances.settings`, on `main`. "Fingerprint" is whether a change puts the app out of date.

### What an admin or the organization manages

| Key | Shape | Written by | Read by | Who | Fingerprint | Fate |
|---|---|---|---|---|---|---|
| `configurations.<name>` | scalar, list or map by config `type` | `resetSettings()` (the plan's persistent values, at activation), `ApplicationActivate` (the activation form, any config), `Account\Applications@update` (the org), the textarea | `configuration()` only when `persistent` or `personalized`; `personalized_settings()`; `ShadowedImages`; the aspects | admin, org | yes, by the config's `aspect` (default `release`) | **the one value store** |
| `override.<name>` | same | the textarea only | `configuration()` only when not `persistent`; `ShadowedImages`; the aspects | admin | yes | **merged into `configurations`** |
| `features.<name>` | `{name, status, override, settings}` | `FeaturesService::update()` (the org's optional features), activation, the textarea | `FeaturesService`, `FeatureAspect`, `AspectInputs`, the five Nextcloud addons (`features.<x>.status`) | org (optional), admin (`override`) | yes | normalize one shape; UI for `override` |
| `volumes.<name>.*` | `{enabled, size, storage_class, access_mode, claim}` | the Volumes card, `volumes:migrate`, `Volume::size()` | `Volumes`, the charts | admin | yes (since #309) | done by the stack |
| `self_registration_enabled` | bool | `Account\Applications@update` | `selfRegistrationEnabled()` | org | no | keep; declare it |

### What the system keeps

| Key | Shape | Written by | Read by | Fingerprint | Fate |
|---|---|---|---|---|---|
| `override.chart.name`, `.chart.<chart>.name`, `.chart.values.fullNameOverride` | strings | `HelmChart::name()`, each chart's `setOverrideIfEmpty()` | the charts, the job charts, `RedirectChart` | yes (inside `override`) | **move to `release.*`**, out of the fingerprint |
| `override.chart.{wordpress,nextcloud,civicrm-standalone}.name` | strings | same | the job charts | yes | same |
| `sso` | the SSO provider's object (`slug`, `pk`, `provider_obj.pk`, ...) | the Authentik jobs and interface, `ApplicationDelete`, `ClearSso` | `NextcloudEnvVars`, the WordPress and Nextcloud jobs, the Authentik API | no (`SsoAspect` uses the server ids) | view only; keep the key |
| `sso_client_id`, `sso_client_secret` | encrypted strings | `Authentik\API\Providers` | the env vars of the jobs | no | view only, masked |
| `site_api_key` | encrypted string | `AppInstance::siteApiKey()` | the same | no | view only, masked |
| `availability` | `{since, previous_status, blocked_at}` | `AvailabilityService` | the notifications, the service | no | view only |
| `maintenance.enabled` | bool | `AppMaintenance` | `inMaintenance()` | no | view only; has its own button |
| `pending_changes` | map, with `since` | `PendingAppChanges` | the same | no | view only |
| `quiesced_for_move` | bool | `Quiesce`, `SwitchServer` | `HelmChart` | no | view only |
| `managed_externally` | bool | `Admin\SharedApps` | `isManagedExternally()` | no | view only |
| `storage_quota`, `expand_storage` | int, bool | `AppStorageService`, `ApplicationUpgrade` | the same, `HelmChart` | no | view only; overlaps `volumes.data.size`, left for a volumes follow-up |

### Going away with the volume stack

`override.pvc.{name,override}`, `existing_claim`, `chart_storage` and `configurations.persistence-*` (plus the
persistence keys inside `redis` and `mariadb`). Listed so the audit below can confirm none is left.

### Configuration definitions (what `configurations.*` and `override.*` are keyed by)

Declared in each profile's `$configurations`, one entry per name (Nextcloud 58, CiviCRM 45, WordPress 26 once
the stack lands; the generic profile builds its list in code). Every entry has `name`, `type`, `default`,
`persistent` and `validations`; one has `options`. **None declares a `label`, `description` or `group`**: the
pages make a label with `Str::headline()` and group by the name's prefix.

| Type | Count (before the stack) | Where | UI today (plan page) |
|---|---|---|---|
| `string`, `int`, `bool` | 85, 34, 33 | everywhere | input, number, checkbox |
| `password` | 2 | SMTP passwords | password input, "leave blank" |
| `yaml` | 7 | `redis`, `mariadb` (Helm subchart values), `ingress-annotations`, generic `env` | `YamlEditor` |
| `json` | 2 | WordPress `mariadb` and `persistence-accessModes` (the stack moves the second) | a plain input, which is how a JSON blob ends up edited as a line of text |
| `enum` | 1 | generic profile | select |

Names carry their own grouping: `resources-requests-cpu`, `ingress-tls`, `oidc-mode`,
`nextcloud-mail-smtp-host`. It is guessed from the prefix, in `arrayConfigs.ts` and the plan page.

## The model

Every instance setting is one of four kinds. The kind decides how it is resolved, edited and fingerprinted.

| Kind | What it is | Resolves | Edited |
|---|---|---|---|
| **value** | a configuration | instance, else plan, else profile default | field component, reset to inherit |
| **feature** | on, off, or optional, with settings | the plan says; the instance's `override` pins its own | switch plus the feature's `admin_settings()` |
| **volume** | a persistent volume | instance, else plan, else profile (as built) | the Volumes card (as built) |
| **system** | the system's bookkeeping | not resolved | not edited; shown read-only |

One rule for values, the one `Volume` already follows:

> **A value is the instance's own, else the plan's, else the profile's default.** The instance holds a value
> only when it was chosen for it. Removing it makes the instance follow the plan again.

What `persistent` becomes: **fixed when the app is activated.** At activation the plan's value is copied into
the instance (what `resetSettings()` does now), so a later plan change doesn't reach it. After that it is an
ordinary instance value. The UI says so ("set when the app was activated, the plan no longer changes it") and
may warn before changing it, as the Volumes card does for a volume in use.

**Overriding a plan value for one app still works, and is now a first-class action.** For a configuration that
is not persistent, the instance's value is the override: set it on the app's page and it wins over the plan,
including when it equals the plan's current value; reset it and the app follows the plan again. A plan change
reaches every instance that has no value of its own, as it does today.

This makes `override` and `configurations` one store, `configurations.<name>`, and removes the silent choice
between them. Two behaviors change on purpose, both for the better, and the migration is built so that no app
renders differently (see "The migration"):

- An instance value for a non-persistent configuration, which is written in `configurations` today and
  ignored, would start to apply. The migration drops those, since they have no effect now.
- `override.<x>` on a persistent configuration, ignored today, is dropped and listed.

## The pieces

### Backend

- **`InstanceSettings` (the registry).** Knows every key an instance may hold, from three sources: the profile's
  `$configurations` (and the plan's `additionalConfigs`), the profile's features, and a short fixed list for the
  rest (`self_registration_enabled`, the system keys above). Each entry says its kind, who manages it
  (`admin`, `org`, `system`), its aspect and its validation. It is the only place that knows the list.
- **`SettingValue`.** One resolved value: `value`, `source` (`instance`, `plan` or `default`), the instance's own,
  the plan's and the default, and whether it is fixed at activation. `AppInstanceService::configuration()`
  becomes `SettingValue::for(...)->value`, so there is one resolver. This is `Volume`'s shape, for any setting.
- **`InstanceSettingsForm`.** What `VolumesForm` is for volumes: `fields($app)` gives the page what to show,
  `rules($app)` what it accepts, `update($app, $changes)` writes. It writes **only the keys it is given**,
  through `SettingsSnapshot::apply()` (already in the stack), under a row lock, and **rejects any key the
  registry doesn't list as admin- or org-managed**. A `null` removes the instance's value.
- **One route**, `PUT .../apps/{app}/settings`, takes `{configurations: {name: value|null}, features: {...}}`.
  The volume routes stay: a volume's rules (set once, then locked; the claim) are its own. Both go through the
  same form class pattern; the point is the same page parts, not one endpoint.
- **Fingerprints read the registry.** Each aspect asks the registry for its inputs instead of naming
  `configurations`, `override`, `features` and `volumes` by hand, and the registry only offers *live* values: a
  key that is not declared, or not a value the instance holds, is not in it.
- **A guard against new loose keys.** `AppInstance::updateSetting()` checks the top-level key against the
  registry: it throws under test and local, and logs in production. A new key has to be declared, with its
  kind and owner, before it can be written.

### Frontend (`resources/js/components/Settings/`)

- **`SettingField.vue`**: one field for any definition. Chooses the input by `type`, shows a **source badge**
  (`this app`, `plan`, `default`), the plan's value as a hint when the instance differs, the validation errors,
  and a **reset icon** that removes the instance's value. This is what `PlanConfigurations.vue` repeats by hand
  for each type (the reset icon is copied five times); it is extracted from it, not rewritten.
- **`SettingsGroup.vue`**: a collapsible card for one group (Resources, Ingress, Mail, OIDC...), with a count of
  what differs from the plan. Groups come from the name's prefix, as on the plan page, until a definition
  declares its own `group` (see the next session).
- **`KeyValueEditor.vue`**: for the flat maps (`ingress-annotations`, the generic `env`), so they are rows, not
  text. `YamlEditor` stays for what is truly structured: the `redis` and `mariadb` subchart blobs.
- **`FeatureField.vue`**: the plan's status, the effective status, and "set for this app" with the feature's own
  `admin_settings()` rendered with `SettingField`.
- **`SystemSettings.vue`**: the system keys, read only, secrets masked. A redacted raw view sits here for support,
  so nothing the admin could see in the textarea is lost, and none of it can be edited.

### The admin edit page

The textarea is replaced by, in order: **Configuration** (groups, a filter for "only what differs from the
plan", search), **Features**, **Volumes** (as built, restyled onto the same parts), **Organization options**
(self-registration), **System** (collapsed, read only). The same components serve the plan page next session.

## The migration

Same method as the volumes, because the volumes plan's proof is the right proof here: `backup:charts` before,
`volumes:verify` after, and a person comparing the Helm values page. A correct migration changes no rendered
chart, so any difference is a stop. (`volumes:verify` is not volume-specific; it is renamed to `charts:verify`
with the old name kept as an alias for one release.)

| From | To |
|---|---|
| `override.<name>`, for a configuration that is **not** persistent | `configurations.<name>` (it wins over an existing `configurations.<name>`, which is what the code does today) |
| `override.<name>`, for a configuration that **is** persistent | dropped, and listed: it never applied |
| `configurations.<name>`, for a configuration that is **not** persistent and **not** personalized, with no `override.<name>` | dropped: it never applied |
| `configurations.<name>` for a persistent or personalized configuration | kept |
| `override.chart.*` | `release.*` (`release.name`, `release.<chart>.name`, `release.full_name`) |
| `features.<name>` in the `save()` shape | `{status, override, settings}`; `name` (the key says it) is dropped |
| a key in none of the above and not in the registry | listed, **left where it is**; the audit decides |

Rules that keep it honest:

- **Only the value that applies is kept.** The migration uses the same test `configuration()` uses today, not a
  guess, so an instance resolves to exactly what it did.
- **Nothing is dropped for being equal to the plan.** An `override` is a deliberate choice, and one that equals the
  plan's value today is still a pin: if the plan changes later, the instance must keep its own. The same holds
  for a persistent value, which is fixed at activation. (The volume migration could skip equal values because
  activation copied every default into every instance; here the instance's value is the choice.)
- **It copies first.** The old keys stay until a later migration removes them, so rolling the code back finds its
  settings as they were.
- **The fingerprints are re-stamped** in the same migration, as `restamp_fingerprints_for_version_images` and the
  volumes migration do, so an app that renders as it did is not shown as out of date, and one that already
  was out of date is left alone.
- **The chart identity move is the sensitive part.** The release name must come out identical or Helm loses the
  release. It has its own test per chart (`ChartIdentityTest` and `ChartIdentityMigrationTest` are the model), and it runs only after the
  instance's current name has been copied, never recomputed.

## Build order

0. **Pin the behavior and read production.** Tests for today's precedence (persistent ignores `override`,
   non-persistent ignores instance `configurations`, personalized, the aspects counting dead keys) *before*
   anything changes, as the volumes' Slice 0 did. And `settings:audit`, a read-only command that prints, for the
   instances in the database: every top-level key and how many instances have it; keys the registry wouldn't
   know; dead keys (a `configurations` or `override` key that doesn't apply); instances with both stores for one
   name and which wins; features in each shape; any `personalized` or `aspect` in a plan's `additionalConfigs`;
   and any `override.pvc`, `existing_claim` or `chart_storage` the stack should have removed. **Run it on a copy
   of production before slice 3 is written.** It answers whether anyone relies on a free-form key, which is the
   one thing that could keep the textarea.
1. **The registry and `SettingValue`.** `configuration()` is rebuilt on it and every test from slice 0 still
   passes: no behavior change. `AppInstance::updateSetting()` gets the guard (logging, not throwing, until the
   audit is clean).
2. **The components and the new page, beside the textarea.** `SettingField`, `SettingsGroup`, `KeyValueEditor`,
   `SystemSettings`, the settings route and form, and the page sections. The textarea becomes read-only and
   redacted (its posted `settings` is no longer accepted), so there is one writer from here. `PlanConfigurations`
   is not changed; it is the next session's, and #306 touches it. The Volumes card moves onto the shared parts.
3. **The migration, the chart identity move, the fingerprint change.** Together in one release, since the code
   stops reading `override` in the release that fills `configurations` (the reason volumes slices 2 and 3 ship
   together). With the proof above.
4. **Features.** One writer, one shape, `override` as a switch, the feature's settings rendered from
   `admin_settings()`.
5. **Organization options.** The account page renders self-registration and any `personalized` configuration
   with the same `SettingField`.
6. **Cleanup.** Delete the old `override` keys and the `settings` param, turn the guard into a throw in
   production, remove the dead `FeaturesService::save()`.
7. **System settings, last, view only.** SSO (provider, slug, whether a client is set, never the secret),
   availability (since, previous status), maintenance, pending changes, the move flag. A structured view in
   place of the redacted raw one. Any action stays where it is (maintenance has its button).

Slices 0 and 1 are safe to merge on their own. 2 can ship alone. 3 is the one with risk and the proof. 4 to 7
are independent of each other.

## What the next session inherits

The plan and the profile are the other two layers of the same rule (profile default, plan, instance). What this
plan fixes, so the next session builds on it:

- **One definition shape.** The profile's `$configurations` entry, the plan's `additionalConfigs` entry and a
  feature's `admin_settings()` entry become one shape: `name`, `type`, `default`, `label`, `description`,
  `group`, `options`, `validations`, `persistent` (fixed at activation), `aspect`, `managed`. The registry reads
  it; `SettingField` renders it. The plan page then uses the same component, with the plan's value as the
  thing being edited and, new, **how many instances hold their own value** for it.
- **`label` and `group` declared**, in place of `Str::headline()` and the name-prefix guess, and the flat names (`resources-requests-cpu`) can be
  declared as nested groups that still produce the same names, so no stored key changes.
- **The plan's own settings** (prices, limits, trial, domain options, `server_type`, `admin_access`, secrets,
  `additionalConfigs`) are not instance settings. They are the plan overhaul's to inventory the same way: this
  plan covers only `plan.settings.configurations`, `.features` and `.volumes`, the three that instances resolve
  against.
- **Plan-enforced values.** The model lets a plan say "this value is fixed for all instances" (the instance can't
  hold its own). Nothing here builds it; the registry's `managed` and the "set by plan" badge leave a place for it.
- **App profile overhaul**: the `$configurations` arrays are the largest file content in each profile (Nextcloud's
  runs to about 60 entries). Moving them to grouped declarations is mechanical once `group` is explicit and the
  registry reads them.

## Decisions I made, which you can overrule

- **One store for values, `configurations`.** `override` goes away rather than being renamed, since everything
  it did is "the instance's own value".
- **System keys stay where they are.** They are declared and shown read only, and the textarea can no longer
  touch them. Moving them to columns (as `db_password` was) or under a `system` key is not needed to make them
  safe, and each key has many readers (`ClearSso::KEYS` alone is used by three actions). The chart identity is
  the exception, because it is mixed into `override`.
- **No free-form keys.** An instance can hold only a value for a declared configuration (the profile's or the
  plan's `additionalConfigs`). An admin who needs one more adds it to the plan, which is where it belongs and
  where it is visible to every instance. The audit says whether this loses anything.
- **`persistent` keeps its name**, meaning "fixed when activated". Renaming it touches every declaration for
  no behavior.
- **The YAML editor stays for the Helm subchart blobs** (`redis`, `mariadb`), which are real nested values. The
  flat maps and the text-JSON configuration get proper fields.
- **The volume routes stay separate.** Their rules differ (set once, then locked), and the stack is already
  in review.
- **The read-only raw view stays under System**, redacted, for support.

## Out of scope

Server, organization and plan settings (they share the JSON-textarea habit: the server edit page has one for the
driver settings, which can use `SettingField` later); billing; the version's settings; resources, ingress and
replicas as typed groups of their own (they fall out of `SettingsGroup` and the declared `group`s, and the
profile overhaul may give them more); a "re-sync from plan" action for persistent values; per-field audit
history.

## Decisions and open questions

Decided:

1. **The textarea goes**, with no free-form escape hatch. The audit still reports any key that matters, so
   nothing is lost without being seen.
2. **An admin can edit a persistent value after activation**, with a warning.

Open:

3. **Should customers be able to edit configuration values themselves?** `personalized` is a flag on a
   configuration that lets the organization change it from its own app settings page. The code exists
   (`Account\Applications@update`, `Discover`), but no profile sets it and no admin screen can. If yes, slice 5
   builds it on `SettingField`, and the plan and profile overhaul gets a way to mark such a setting. If no,
   the flag and its code are removed and slice 5 shrinks to self-registration.
