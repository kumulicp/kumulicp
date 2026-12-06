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
2. **What the organization chose**: self-registration, and "personalized" configurations (the ones a customer may
   change themselves; used by plugins such as the ERPNext one).
3. **What the system keeps there for itself**: SSO ids and secrets, availability, maintenance, pending
   changes, the Helm release's name, a move's quiesce flag.

Problems found reading it (each checked in the code, not assumed):

- **A configuration has two instance layers, and `persistent` silently decides which is read.**
  `AppInstanceService::configuration()` reads `override.<name>` (an admin's pin) if the configuration is *not*
  `persistent`, and `configurations.<name>` (what was copied at activation, or what the customer set) if it *is*
  `persistent` or `personalized`. The other is ignored: `override.<x>` on a persistent configuration does
  nothing, and `configurations.<x>` on a non-persistent, non-personalized one does nothing. The two layers are
  right (for a personalized setting the admin's pin beats the customer's value, which is worth keeping); the
  silent rule and the ignored keys are the problem. An admin can't tell which applies without reading the profile.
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
- **`personalized` and `aspect` are plugin contract.** Core reads them (`personalized`: the customer may edit it;
  `aspect`: which fingerprint it belongs to), but none of the built-in profiles declares either and no admin
  screen sets them. They are for profiles that come from plugin modules, which register through
  `Application::register()` and are not in this repo. The ERPNext plugin uses `personalized`. So the customer
  page that reads them is real, reached today only by plugins, and nothing about them may be removed or renamed
  (see "Plugins").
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
| `configurations.<name>` | scalar, list or map by config `type` | `resetSettings()` (the plan's persistent values, at activation), `ApplicationActivate` (the activation form, any config), `Account\Applications@update` (the customer), the textarea | `configuration()` only when `persistent` or `personalized`; `personalized_settings()`; `ShadowedImages`; the aspects | admin (at activation), customer | yes, by the config's `aspect` (default `release`) | **kept: the instance's own layer**; dead keys dropped |
| `override.<name>` | same | the textarea only | `configuration()` only when not `persistent`; `ShadowedImages`; the aspects | admin | yes | **kept: the admin's pin**, on any configuration, with a UI |
| `features.<name>` | `{name, status, override, settings}` | `FeaturesService::update()` (the customer's optional features, and a snapshot of every feature's effective status), activation, the textarea | `FeaturesService`, `FeatureAspect`, `AspectInputs`, the five Nextcloud addons (`features.<x>.status`) | customer (optional), admin (`override`) | yes | **kept and built out**: the admin's override of the plan, per app (see "Features") |
| `volumes.<name>.*` | `{enabled, size, storage_class, access_mode, claim}` | the Volumes card, `volumes:migrate`, `Volume::size()` | `Volumes`, the charts | admin | yes (since #309) | done by the stack |
| `self_registration_enabled` | bool | `Account\Applications@update` | `selfRegistrationEnabled()` | org | no | keep; declare it |

### What the system keeps

| Key | Shape | Written by | Read by | Fingerprint | Fate |
|---|---|---|---|---|---|
| `override.chart.name`, `.chart.<chart>.name`, `.chart.values.fullNameOverride` | strings | `HelmChart::name()`, each chart's `setOverrideIfEmpty()` | the charts, the job charts, `RedirectChart` | yes (inside `override`) | **stays, reserved**: declared `system`, never offered as a pin, out of the fingerprint |
| `override.chart.{wordpress,nextcloud,civicrm-standalone}.name` | strings | same | the job charts, read directly with `setting('override.chart.<chart>.name')` | yes | same |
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
the stack lands; the generic profile builds its list in code; plugin profiles are not counted). Every entry has `name`, `type`, `default`,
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
| **value** | a configuration | the admin's pin, else the instance's own, else the plan's, else the profile's default | field component, reset to inherit |
| **feature** | on, off, or optional, with settings | the admin's override, else the customer's choice (when the plan says optional), else the plan | override switch, status and the feature's `admin_settings()` |
| **volume** | a persistent volume | instance, else plan, else profile (as built) | the Volumes card (as built) |
| **system** | the system's bookkeeping | not resolved | not edited; shown read-only |

One rule for values, which is `configuration()` today with the layers named and the silent choice removed:

> **A value is the admin's pin, else the instance's own, else the plan's, else the profile's default.** Each layer
> holds a value only when it was chosen. Removing one lets the next show through.

| Layer | Key | Set by | Applies to |
|---|---|---|---|
| **Pin** | `override.<name>` | an admin, for this app | every configuration |
| **The instance's own** | `configurations.<name>` | activation (a copy of the plan's value, for a `persistent` configuration) or the customer (a `personalized` one) | `persistent` and `personalized` configurations |
| **Plan** | the plan's `configurations.<name>` | an admin, for the plan | every configuration |
| **Default** | the profile | the profile | every configuration |

**Overriding a plan value for one app is the pin, and it works as it did:** for a configuration that is not
persistent, set a pin on the app's page and it wins over the plan, including when it equals the plan's current
value; reset it and the app follows the plan again. A plan change reaches every instance with no pin and no value
of its own, as it does today. The page shows which layer a value comes from (`pinned`, `set by the customer`,
`set at activation`, `plan`, `default`) with the layers below it as hints, and "reset" removes the pin, so the
value underneath shows again.

What `persistent` becomes: **fixed when the app is activated.** At activation the plan's value is copied into the
instance (what `resetSettings()` does now), so a later plan change doesn't reach it. The UI says so and warns
before a pin is set over it, as the Volumes card does for a volume in use.

What changes, on purpose, with the migration built so that no app renders differently (see "The migration"):

- **A pin now applies to a persistent configuration too.** Today it is ignored. The pins that exist on persistent
  configurations are dropped and listed, so none starts to apply by surprise.
- **A value in `configurations` on a configuration that is neither persistent nor personalized**, ignored today, is
  dropped, so it can neither start to apply nor keep counting in a fingerprint.
- **`override.chart` is reserved for the release's name.** It stays where it is (see "Decisions"), but the registry
  declares it `system`: the page never shows it as a pin, and the fingerprints stop counting it.

## The pieces

### Backend

- **`InstanceSettings` (the registry).** Knows every key an instance may hold, from four sources: the profile's
  `$configurations` (with what an extension adds through `addConfiguration()`, and the plan's `additionalConfigs`),
  the profile's features, the extra keys a plugin profile declares (see "Plugins"), and a short fixed list for the
  rest (`self_registration_enabled`, the system keys above). Each entry says its kind, who manages it
  (`admin`, `customer`, `system`; a `personalized` configuration is `customer` as well as `admin`), its aspect and
  its validation. It is the only place that knows the list.
- **`SettingValue`.** One resolved value: `value`, `source` (`pin`, `instance`, `plan` or `default`), what each
  layer holds, and whether it is fixed at activation. `AppInstanceService::configuration()` becomes
  `SettingValue::for(...)->value`, so there is one resolver. This is `Volume`'s shape, for any setting.
- **`InstanceSettingsForm`.** What `VolumesForm` is for volumes: `fields($app)` gives the page what to show,
  `rules($app)` what it accepts, `update($app, $changes)` writes. It writes **only the keys it is given**,
  through `SettingsSnapshot::apply()` (already in the stack), re-reading the row under `lockForUpdate()` first, and **rejects any key the
  registry doesn't list as admin-managed**. An admin's write goes to the pin (`override.<name>`); removing a pin
  deletes the key. (A `null` that is stored is a value today: `configuration()` returns it and does not fall through
  to the plan, and a test pins that. The audit lists the nulls there are, and what to do with them is decided from
  that list.) The customer's page uses the same class and writes `configurations.<name>`, only for `personalized` ones.
- **One route**, `PUT .../apps/{app}/settings`, takes `{configurations: {name: value|null}, features: {...}}`.
  The volume routes stay: a volume's rules (set once, then locked; the claim) are its own. Both go through the
  same form class pattern; the point is the same page parts, not one endpoint.
- **Fingerprints read the registry.** Each aspect asks the registry for its inputs instead of naming
  `configurations`, `override`, `features` and `volumes` by hand, and the registry only offers *live* values: a
  key that is not declared, or not a value the instance holds, is not in it.
- **Writes that don't lose each other.** Every writer today reads the settings the model holds, changes one path
  and saves the whole column (`updateSetting()` has 45 callers; `SettingsSnapshot`, `ClearSso`, `PendingAppChanges`
  and the textarea assign the column whole). Jobs write it while a release is being built (`setOverrideIfEmpty()`,
  `Volume::size()`), while availability checks and SSO jobs run, so two writers can each erase the other's change.
  Only `AvailabilityService` and `PendingAppChanges` guard against it. `updateSetting()` and
  `SettingsSnapshot::apply()` move to the same pattern: in a transaction, re-read the row with `lockForUpdate()`, set
  the one path, save, and put the fresh settings back on the model. (A JSON path update in SQL would be lighter, but
  MySQL's `JSON_SET` neither creates a missing parent nor works on a `NULL` column, so it is not a drop-in.)
- **A guard against new loose keys.** `AppInstance::updateSetting()` checks the top-level key against the
  registry: it throws under test and local for the built-in apps, and only logs otherwise, and always for a plugin's
  app, until plugins have had a release to declare theirs. A new key has to be declared, with its kind and owner,
  before it can be written.

### Frontend (`resources/js/components/Settings/`)

- **`SettingField.vue`**: one field for any definition. Chooses the input by `type`, shows a **source badge**
  (`pinned`, `set by the customer`, `set at activation`, `plan`, `default`), the value underneath as a hint,
  the validation errors, and a **reset icon** that removes the pin. This is what `PlanConfigurations.vue` repeats by hand
  for each type (the reset icon is copied five times); it is extracted from it, not rewritten.
- **`SettingsGroup.vue`**: a collapsible card for one group (Resources, Ingress, Mail, OIDC...), with a count of
  what differs from the plan. Groups come from the name's prefix, as on the plan page, until a definition
  declares its own `group` (see the next session).
- **`KeyValueEditor.vue`**: for the flat maps (`ingress-annotations`, the generic `env`), so they are rows, not
  text. `YamlEditor` stays for what is truly structured: the `redis` and `mariadb` subchart blobs.
- **`FeatureField.vue`**: what the plan says (status, price), what the app has, and "override the plan for this
  app", with the status and the feature's own `admin_settings()` rendered with `SettingField` (see "Features").
- **`SystemSettings.vue`**: the system keys, read only, secrets masked. A redacted raw view sits here for support,
  so nothing the admin could see in the textarea is lost, and none of it can be edited.

### The admin edit page

The textarea is replaced by, in order: **Configuration** (groups, a filter for "only what differs from the
plan", search), **Features**, **Volumes** (as built, restyled onto the same parts), **Organization options**
(self-registration), **System** (collapsed, read only). The same components serve the plan page next session.

## Features, and overriding the plan's

A feature is the same idea as a value, with the same layers: **the admin's override, else the customer's choice
(only where the plan says `optional`), else the plan's, else off.** The override exists so that an admin can give
one app something other than its plan says (a feature on that the plan has off, or off where the plan has it on)
and have the plan's later changes leave that app alone. Today it works in the code (`FeaturesService`
checks `override` in `status()`, `isActive()`, `settings()` and `update()`) but can only be set by writing
`features.<name>.override: true` into the textarea, so the plan removes the textarea and builds the real thing.

**What it does now, which stays:**

- An overridden feature's `status` and `settings` are the instance's, whatever the plan says, and a later plan change
  doesn't touch them. The customer's save skips it (`update()` leaves it as it is).
- It counts everywhere `isActive()` is used: permissions (`PermissionsManager`, roles that need a feature), the
  chart's feature env vars, billing (`featureOptions()`), the install apps (ERPNext's `hr`, `oidc_extended`).
- The feature's own fingerprint (`FeatureAspect`) includes the instance's `features.<name>`, so changing it puts the
  app out of date.

**What is built:**

1. **The Features section of the admin edit page.** One row per feature the profile has: what the plan says
   (status, price), what the app has now, and a switch **"Override the plan for this app"**. Switched on, it shows
   a status (on or off) and the feature's `admin_settings()` fields (secrets masked, "leave blank to keep"). A
   reset puts back what the app had before: `features.<name>.previous` keeps the customer's choice and settings
   while an override is set, and reset restores them (without it the pinned value would become the customer's
   choice, which is wrong).
2. **One method, `FeaturesService::override($name, $status, $settings)` and `clearOverride($name)`**, written
   under a row lock, through the one writer. They reject a feature the profile doesn't have, and a setting the
   feature doesn't declare.
3. **The same follow-ups as when the customer changes a feature.** `Account\Applications@update` does more than
   write the setting: it runs `updateCustomizations()` (each feature's action), `SubscriptionUpdate`,
   `UpdateLDAPGroups`, and `updateAllUsersAccessType()` when a role needs the feature. Written into the textarea,
   none of that ran. That code moves out of the controller into one method that both pages call, so an override
   is a real change. Slice 4 starts by tracing which of these the update steps (`FeatureActionStep`) already cover,
   so nothing runs twice.
4. **The customer's page tells the truth.** An overridden feature that is `optional` in the plan shows today as a
   toggle that is silently ignored on save. It shows read-only, "set by your administrator", instead.
5. **One shape.** `{status, override, settings, previous}`; the dead `FeaturesService::save()` (no caller; it writes
   a different shape and drops `override`) and the redundant `name` are removed.
6. **Billing is unchanged:** a feature that is active, and has a price in the plan, is charged at the plan's price,
   override or not. An override that turns a priced feature on adds the charge; one that turns it off removes it.
   A "complimentary" override (on, not charged) is not built; it would be a decision for the plan overhaul.

**Tests:** the override beats the plan in both directions; a plan change doesn't move an overridden app, and moves
one that isn't; the customer can't change it and the page says so; reset restores what was before; the follow-ups run
once; the Nextcloud addons' `features.<x>.status` still says what the feature is; billing follows `isActive()`;
a plugin's feature (ERPNext's `initial_setup`) still works.

**For the plan overhaul:** the plan's feature page shows how many apps override each feature, and lists them.

## Plugins

Plugins are separate modules (installed by `PackageManagerService`, gated with `CoreVersion::satisfies()`) that
register their own profiles with `Application::register()`. Their code is not in this repo, so what they rely on
is a contract, and this plan only adds to it.

- **Relied on, and so kept as is:** the `$configurations` entry shape including `personalized`, `aspect` and
  `persistent`; `AppProfile::addConfiguration()` for an extension's own setting; `AppFeature` (`aspect`,
  `admin_settings()`); `$volumes`; on `AppInstance`: `setting()`, `updateSetting()`, `getOverride()`,
  `setOverrideIfEmpty()`, `feature()`; and through `Application::instance($app)`: `configuration()` (the model has
  none of its own; ERPNext calls it on its hub this way) and `features()->isActive()`. A plugin's chart class is
  likely to call `setOverrideIfEmpty('chart.values.fullNameOverride', ...)` as every built-in chart does.
- **`getOverride()` and `setOverrideIfEmpty()` keep working unchanged**, because nothing they read moves: for a
  configuration's name they are the pin layer, and under `chart.*` the release's name.
- **A plugin may keep its own top-level keys** in an instance's settings, which I can't see. A plugin profile can
  declare them through an optional `AppProfile::instanceSettings()` (default `[]`: `[key => [owner, aspect]]`).
  Until it does, they are logged, never refused, and shown read-only under System as "From the plugin".
- **The audit groups what it finds by where the app comes from** (built in, or a plugin module), so a key that
  belongs to a plugin is not mistaken for a stray one.
- **The migration covers plugin apps' data** (same columns), proved by `backup:charts`, which includes them. Tests
  use a plugin-style profile (like `tests/Support/Applications/DemoAppProfile`) that declares `personalized`.

### What the ERPNext plugin does (read from `kumulicp-plugins/erpnext-app`)

- **Its own top-level keys**, all written with `updateSetting()`: `initial_setup_complete` (bool),
  `social_login_key.name`, `erpnext_api_key` (plain; it is an id) and `erpnext_api_secret` (encrypted). These are
  what `AppProfile::instanceSettings()` is for: the plugin declares them as `system`, and they show read-only under
  System.
- **`personalized` is used on two configurations**, `timezone` and `currency`, both `enum`s with long option lists,
  so `SettingField`'s select has to be searchable. This is the customer page's first real case.
- **A free-form pin.** `adminUsername()` and `ApiToken` read `getOverride('username')`, and `username` is **not** a
  declared configuration in that profile: the pin is hand-written JSON today. So "no free-form keys" has an
  exception to handle: `getOverride()` keeps reading undeclared pins, they are listed under System as "pinned, not
  declared" so they are not invisible, and the plugin declares `username` (persistent, default `Administrator`) in
  its next release so the page can edit it.
- **Shared-app hubs.** The chart reads the hub's settings (`$hub->configuration(...)`, `$hub->setting(...)`), not the
  child's. `SettingValue` resolves for the instance it is given, as `configuration()` does, and the page for a child
  says which values come from its hub (read-only, with a link) and which are its own.
- **It still reads the old volume keys** (`chart_storage`, `override.pvc.*`, `persistence-*`). It moves to
  `Volumes` in its own update, gated with `CoreVersion::satisfies()`; this plan doesn't depend on it, but the
  cleanup slice (which deletes old keys) must wait for that release.
- **Its charts find their release as before.** They call `setOverrideIfEmpty("chart.{$chart}.name", ...)` and
  `getOverride('chart.values.fullNameOverride')`, and the release's name stays where those read it.

## The migration

Same method as the volumes, because the volumes plan's proof is the right proof here: `backup:charts` before,
`volumes:verify` after, and a person comparing the Helm values page. A correct migration changes no rendered
chart, so any difference is a stop. (`volumes:verify` is not volume-specific; it is renamed to `charts:verify`
with the old name kept as an alias for one release.)

| From | To |
|---|---|
| `override.<name>`, for a configuration that is **not** persistent | kept: it is the pin |
| `override.<name>`, for a configuration that **is** persistent | set aside under `legacy.ignored_pins.<name>`, and listed: it never applied, and would start to |
| `configurations.<name>`, for a configuration that is **not** persistent and **not** personalized | left where it is: the rule for it doesn't change, so it still doesn't apply; it stops counting in the fingerprints |
| `configurations.<name>` for a persistent or personalized configuration | kept: it is the instance's own |
| `override.chart.*` | left where it is, declared `system` |
| `features.<name>` in the `save()` shape | `{status, override, settings}`; `name` (the key says it) is dropped |
| a key in none of the above and not in the registry | listed, **left where it is**; the audit decides |

Rules that keep it honest:

- **Only a value that applies is kept.** The migration uses the same test `configuration()` uses today, not a
  guess, so an instance resolves to exactly what it did. Plugin configurations go through it the same way.
- **Nothing is dropped for being equal to the plan.** An `override` is a deliberate choice, and one that equals the
  plan's value today is still a pin: if the plan changes later, the instance must keep its own. The same holds
  for the instance's own value, which is fixed at activation or chosen by the customer. (The volume migration could skip equal values because
  activation copied every default into every instance; here the instance's value is the choice.)
- **It copies first.** The old keys stay until a later migration removes them, so rolling the code back finds its
  settings as they were.
- **The fingerprints are re-stamped** in the same migration, as `restamp_fingerprints_for_version_images` and the
  volumes migration do, so an app that renders as it did is not shown as out of date, and one that already
  was out of date is left alone.
- **The only data that moves is the ignored pins.** Everything else is a change in what is read and fingerprinted,
  which is why the proof (render before and after) is enough.

## Build order

0. **Pin the behavior and read production.** Tests for today's precedence (persistent ignores `override`,
   non-persistent ignores instance `configurations`, personalized with both layers, the aspects counting dead
   keys, a plugin-style profile) *before* anything changes, as the volumes' Slice 0 did. And `settings:audit`, a
   read-only command that prints, for the instances in the database: every top-level key and how many instances have
   it, by whether the app is built in or from a plugin; keys the registry wouldn't know; dead keys (a
   `configurations` or `override` key that doesn't apply); pins on persistent configurations; instances with both
   layers for one name and which wins; features in each shape, and with `override: true`; any `persistent` or
   `aspect` in a plan's `additionalConfigs`; and any `override.pvc`, `existing_claim` or `chart_storage` the stack
   should have removed. **Run it on a copy of production before slice 2 is written.**

   *Built*, in two stacked PRs: the precedence tests with a plugin-style `PrecedenceDemoProfile` (#320), and
   `settings:audit` (#321). Writing the tests found two things that are now pinned: a plan can make a configuration it adds persistent, but a
   `personalized` it sets there is ignored (only the profile's flag is read), and a stored `null` override is a value.
1. **The registry, `SettingValue`, and writes that don't lose each other.** `configuration()` is rebuilt on it and
   every test from slice 0 still passes: no behavior change. `updateSetting()` and `SettingsSnapshot::apply()` take
   the row lock (`SettingsSnapshot` is on the volume stack, and takes it when that lands). `updateSetting()` gets the
   guard (logging, not throwing, until the audit is clean), and `AppProfile::instanceSettings()` is added, for
   plugins. *Built*: #327 (`SettingValue`), #328 (the lock), #329 (`InstanceSettings`). `ShadowedImages` is left as it
   is: it reports what the instance *holds* for an image the version sets itself, a `configurations` value
   included that `configuration()` does not read, and it reads `override` before `configurations`, which is now the
   order for every configuration. `PlanValuesPreview` is left as it is too: it strips the instance's layers on
   purpose, so that an edit to the plan is what the preview shows.
2. **The rule change, the migration, the fingerprint change.** Together in one release: pins start to apply to
   persistent configurations, the ignored ones are set aside, the fingerprints read the registry (live values only,
   without `override.chart`), and the fingerprints are re-stamped. With the proof above. *Built in two*: the rule
   and the migration first (`SettingValue` reads a pin for every configuration; `IgnoredOverrides` and the migration
   set aside, under `legacy.ignored_overrides`, the overrides of a persistent configuration, which were never read, so
   no app changes for what was typed long ago, and `down()` puts them back; the form and the page lose the flag that
   said a pin could not be made; the audit reports what was set aside), then the fingerprints and the re-stamp
   (`AspectInputs::instanceConfigurations()`: the release and the settings count the values an instance holds that are
   read, and its overrides, and not a value of a configuration that is neither persistent nor personalized, the
   release's name or the claim a job found; the migration `restamp_fingerprints_for_live_settings` stamps what was
   current with the new fingerprint, and leaves what was out of date). The re-stamp tells what an instance's old
   fingerprint was by folding `legacy.ignored_overrides` back under `override`, which is why they are kept and not
   dropped, and why it runs after the migration that sets them aside.
3. **The components and the configuration section.** `SettingField`, `SettingsGroup`, `KeyValueEditor`,
   `SystemSettings`, the settings route and form, and the page's Configuration, Organization options and System
   sections. The Volumes card moves onto the shared parts. `PlanConfigurations` is not changed; it is the next
   session's, and #306 touches it. **The textarea stays editable**, since it is still the only way to set a
   feature's override, but from here it is given and accepts the settings without the system keys (secrets
   included), and saves through the locked writer, so it can no longer erase what the system wrote. *Built* in four
   branches: the form (#332), the route and the JSON (#333), the field components (#334) and the page (#335). The
   page is Vuestic's own components in the list layout of the plan page. A value is read only until **Override** is
   pressed, which starts a pin at the value as it is. The JSON is under Advanced, collapsed, and the Features and
   the customer's options are not in it yet (slices 4 and 5). Where the code would not read a pin yet (a persistent
   configuration), Override is disabled with the reason, and turns on with the rule change, since the page asks
   `SettingValue::reads()`. A profile says `'editor' => 'key_value'` of a flat map of text to have it as rows.
4. **Features** (see "Features, and overriding the plan's"). The Features section with the override switch and the
   feature's settings; one method for the override and the same follow-ups as the customer's change; the
   customer's page showing an overridden feature read-only; one shape. **With this the textarea becomes read-only**
   (redacted, under System), since everything it was used for now has a place.
5. **Customer-editable settings.** The account page renders self-registration and every `personalized`
   configuration, for any app, with `SettingField`, validated by the definition's own rules, passwords never sent
   back. Not yet traced, and to check first: what happens after a customer changes one (the fingerprint says the
   app is out of date; whether `Account\Applications@update` leads to the update, and who is told).
6. **Cleanup.** Delete `legacy.ignored_overrides` and the `settings` param, turn the guard into a throw, remove the
   dead `FeaturesService::save()`. After the plugins' releases that declare their keys and use `Volumes`.
   *Built*: `IgnoredOverrides`, the `live_settings` parameter of the two aspects and the fold-back in
   `AspectInputs` are gone; the two migrations of slice 2 are no-ops (the files stay, so the migrations table and the
   files agree), and `remove_overrides_that_were_set_aside` deletes `legacy.ignored_overrides` from the rows (the
   values were never read, and are not given back). The guard throws `UndeclaredSetting` where
   `instance_settings.strict` (env `INSTANCE_SETTINGS_STRICT`) is on, and is off by default: turn it on when
   `settings:audit` reports no unknown keys. `FeaturesService::save()` went with slice 4. **Deploy this only after the
   release of slice 2 has gone out and its migrations have run in every environment.**
7. **System settings, last, view only.** SSO (provider, slug, whether a client is set, never the secret),
   availability (since, previous status), maintenance, pending changes, the move flag, the plugin's keys. A
   structured view in place of the redacted raw one. Any action stays where it is (maintenance has its button).
   *Built* (#369): `InstanceSettingsForm::system()` gives `sections` of labelled rows (text, flag, set or not, date) for the
   core's own keys, and `keys` as stored for the rest (a plugin's, one nothing declares, one going away). The raw JSON
   stays under it for support.

0 and 1 are safe to merge on their own. 2 is the one with risk and the proof, and is much smaller than a data
move: only the ignored pins move. 3 and 4 build on 1's registry and need 2 merged. 5 and 7 need 3's components.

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
- **Plan-level control of what customers can edit.** `personalized` is decided by the profile today, which means a
  plugin author. A plan switch per configuration, "customers can change this", defaulting to the definition's flag,
  gives current apps the same ability with no profile change (a Nextcloud's mail settings, say). It is the plan
  overhaul's to build; slice 5 makes the customer's page ready for it, and the registry reads the plan's choice
  before the definition's.
- **Plan-enforced values.** The model lets a plan say "this value is fixed for all instances" (the instance can't
  hold its own). Nothing here builds it; the registry's `managed` and the "set by plan" badge leave a place for it.
- **App profile overhaul**: the `$configurations` arrays are the largest file content in each profile (Nextcloud's
  runs to about 60 entries). Moving them to grouped declarations is mechanical once `group` is explicit and the
  registry reads them.

## Decisions I made, which you can overrule

- **Two instance layers, named by who set them.** The admin's pin (`override`) and the instance's own
  (`configurations`) are not merged, because for a personalized setting the pin must beat the customer's value, as
  it does now. What changes is that both are visible and editable in the UI, a pin applies to persistent
  configurations too, and `override` no longer holds bookkeeping.
- **Plugin compatibility is additive.** Nothing a plugin may call or declare is removed or renamed; the old names
  keep working and are deprecated.
- **System keys stay where they are**, the release's name included. They are declared and shown read only, and
  the textarea can no longer touch them. Moving them to columns (as `db_password` was) or under a `system` key is
  not needed to make them safe, and each key has many readers (`ClearSso::KEYS` alone is used by three actions).
  The release's name was the tempting one to move, out of `override` into `release.*`, but a name that comes out
  different makes Helm lose the release, only Nextcloud's full name is pinned by a test (`NextcloudChartTest`), core reads them directly with
  `setting('override.chart.<chart>.name')` as well as through `getOverride()`, and a plugin may do either. Reserving
  `override.chart` gets the same clarity with none of that risk.
- **No new free-form keys.** The page writes a pin or a value only for a declared configuration (the profile's, an
  extension's or the plan's `additionalConfigs`). An admin who needs one more adds it to the plan, which is where it
  belongs and where it is visible to every instance. Pins that exist already on undeclared names (ERPNext's
  `username`) keep working through `getOverride()` and are listed read-only until declared.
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

3. **`personalized` stays.** Plugins use it (the ERPNext one), and it is worth having for the built-in apps. Slice 5
   builds the customer's page for it, and the plan overhaul adds plan-level control.

Resolved by reading the ERPNext plugin: it keeps four keys of its own (see "Plugins"), uses `personalized` for
`timezone` and `currency`, and reads one undeclared pin (`username`). Nothing in it needs the textarea, once
`username` is declared.

Open: none.
