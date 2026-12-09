# Plan: app plan settings, the same way as an app's

Status: proposed, for review. Nothing here is built. It is "the next session" that
`docs/instance-settings-plan.md` ("What the next session inherits") leaves room for: the app plan's pages, and
above all its configuration page, on the parts the instance settings work built, so that a setting looks, edits,
validates and saves the same way wherever it is shown, and for every app, whatever it is deployed by.

It is written against `main` plus the pending branches it depends on (see "What this builds on").

## Why

An admin now sees an app's configuration in two places that disagree:

- **The app's edit page** (Organizations → an app → Edit) has the Configuration section from slice 3:
  `InstanceSettings` → `SettingsGroup` → `SettingField`, a source chip on each row, Override and Reset, search, a
  "differs from the plan" filter and one save bar. Values are validated by `InstanceSettingsForm::rulesFor()` and
  cast by `InstanceSettingsForm::cast()`.
- **The plan's configuration page** (Apps → an app → Plans → a plan → Helm chart values) is
  `PlanConfigurations.vue`, 767 lines that render each type by hand (the reset icon is copied five times), group
  only the `<prefix>-<n>-<field>` arrays (`arrayConfigs.ts`), and print `Persistent: true` as raw text under each
  name. Values are validated by the profile's `validations` plus a separate type→rule map for the plan's own
  settings, and cast by `ApplicationService::processConfigurations()`. The bulk editor (`BulkEdit.php`,
  `BulkEditConfigurations.vue`) has a third copy of both.

Problems found reading it (each checked in the code):

- **The same setting looks different on the two pages.** The instance page groups by the name's first part plus two
  kinds ("Set at activation", "Customers can change"); the plan page has no groups except the arrays. Labels are
  `Str::headline()` on one and `headline()` in TypeScript on the other. A `key_value` editor (the generic `env`,
  CiviCRM's map) is rows on the instance page and YAML on the plan page. A `json` setting is a textarea on one and a
  one-line input on the other.
- **The two writers cast differently.** `processConfigurations()` decodes JSON with `json_decode($v)` (objects),
  `InstanceSettingsForm::cast()` with `json_decode($v, true)` (arrays). A password is encrypted on one only if it
  doesn't already decrypt, and kept when blank on both, by two pieces of code.
- **"Plan" and "default" can't be told apart once a plan is saved.** `processConfigurations()` writes the profile's
  default for every name the request leaves out, so after the first save every value is "the plan's", even the
  ones nobody changed. The instance page's `plan` and `default` chips depend on this, and so does any future
  "differs from default" filter.
- **The plan's own settings (`additionalConfigs`) are a second, looser definition shape.** Free name, a type from a
  short list, `persistent`, and for cloned arrays `options`. A `personalized` set there is ignored (pinned by a
  slice 0 test). A name is not checked against the reserved `override.chart` and `override.pvc`, nor against the
  profile's own names.
- **A feature's `admin_settings()` has two readers that read it differently.** `PlanFeatures.vue` treats it as a
  list (`setting.name`), the instance page's `FeaturesSettings.vue` (#347/#348) as a map (`Object.entries(schema)`).
  Every built-in feature returns `[]`, so neither has been exercised; a plugin's feature would break one of them.
- **Nothing on the plan page says what a change reaches.** A plan change reaches every app on the plan that has no
  pin and no value of its own. The page doesn't say how many apps that is, nor which ones keep their own, nor (for
  a persistent setting) that only new apps get it.
- **The apps describe their settings with different care**, and that is what the page shows:

  | Source of the app | Where its settings come from | `label` | `group` | `description` |
  |---|---|---|---|---|
  | built in (Nextcloud 58, CiviCRM 45, WordPress 26) | the profile's `$configurations` | none | none | none |
  | `generic` | `GenericAppProfile::$configurations`, plus `persistence-<n>-*` arrays on the plan | none | none | none |
  | `helmforge` (catalog) | `ChartConventionDetector::configurations()`, stored in `applications.catalog` | none | none | none |
  | plugin (ERPNext) | its profile, `addConfiguration()` | unknown | unknown | unknown |
  | any, per plan | the plan's `additionalConfigs` | none | none | none |

  But they share names: `replicaCount`, `resources-{requests,limits}-{cpu,memory}`, `ingress-*`, `hpa-*`,
  `oidc-*`, `cronjob-*`, `image-*`, `redis`, `mariadb` recur across all of them, and the detector deliberately uses
  "the same names the hand-written profiles use". So most of what makes the page consistent across apps can be
  said once, for the shared names, instead of in every profile.

## What this builds on

| PR | What it gives this plan |
|---|---|
| `docs/instance-settings-plan.md` (#319) | The model (pin, instance, plan, default), the registry, and the "inherits" list this plan works through |
| #340, #341 (slice 2) | A pin is read for every configuration, and the fingerprints count only what is read. The plan page can say what a plan change reaches without exceptions |
| #347, #348 (merged), #349 (slices 4a–4c) | The feature override, `FeatureChanges::apply()`, and the instance's `FeaturesSettings`. The plan's features page counts and lists the overrides |
| #353 | `PlanEdit`, `PlanFeatures` and `PlanLayout` on `settings-section` and the entity header. This plan restyles nothing that #353 already moved; it changes what is inside the sections |
| #361 | The final shape of `SettingField`, `SettingsGroup` and `InstanceSettings` (narrower column, centred). The components this plan generalizes are the ones on that branch, not on `main` |
| #358, #359, #363 (merged) | The layout components (sections, data tables, status chips) and the tightened configuration section |

All of these should be merged before slice 3 starts. Slices 0 to 2 are backend and can start once #340/#341 are in.

## The model

Nothing new: the plan is the third of the four layers in `SettingValue`, and its page edits that layer the way the
instance page edits the pin.

| Page | The layer it edits | What a row shows | Reset |
|---|---|---|---|
| App (instance) | the pin, `override.<name>` | the value, its source, the layer under it | removes the pin |
| Plan | the plan's, `plan.settings.configurations.<name>` | the value, `set on this plan` or `default`, the profile's default under it, **how many apps on the plan don't follow it** | puts the profile's default back |
| Customer | the instance's own, for `personalized` | as today (`CustomerSettingsFields`) | removes the value |

One definition, one input per type, one cast, one set of rules, three pages that differ only in which layer they
write and what they say about the layers above and below it.

## The pieces

### 1. One definition shape, and the standard settings

**`ConfigurationDefinition::normalize(string $name, array $raw, string $origin): array`.** Every source of a
setting goes through it: a profile's `$configurations`, `addConfiguration()`, the detector's output, a plan's
`additionalConfigs`, and a feature's `admin_settings()` (list or map, both accepted). It returns the shape from
"What the next session inherits":

`name`, `type`, `default`, `label`, `description`, `group`, `options`, `editor`, `validations`, `persistent`,
`personalized`, `aspect`, `secret`, `origin` (`profile`, `extension`, `catalog`, `plan`, `feature`).

It fills what a definition leaves out, in this order: what the definition says; else **`StandardSettings`**; else
a guess (`Str::headline()` for the label, the name's first part for the group). Nothing that is declared is
overridden, so a plugin that declares its own label keeps it.

**`StandardSettings`** is one table (in `config/settings.php` or a class) of the names that recur, keyed by exact
name or by prefix, with a label, a description, a group and, where it is true for every chart, an `editor`:

| Group (in page order) | Names |
|---|---|
| General | anything without a group |
| Scaling | `replicaCount`, `hpa-*`, `updateStrategy` |
| Resources | `resources-requests-*`, `resources-limits-*` |
| Ingress | `ingress-*` |
| Sign-in | `oidc-*`, `ldap-*` |
| Mail | `*-mail-smtp-*` |
| Scheduled jobs | `cronjob-*` |
| Health checks | `*Probe-*`, `startupProbe-*`, `probe-*` |
| Storage | `persistence-*` (what the volume stack left: the generic chart's list) |
| Image | `image-*` |
| Services (set at activation) | `redis`, `mariadb`, `metrics-*` |
| Advanced | any `yaml` or `json` that isn't in another group |
| Added for this plan | the plan's `additionalConfigs` |

The app-specific prefixes (`nextcloud-*`, `civicrm-*`, `wordpress-*`, `preview-*`) fall to the guess, which gives
them a group of their own named after the prefix, as now. A profile may still declare `group` to move one.

This is what makes the page consistent for an app that is added later: a HelmForge chart, a generic app or a
plugin that uses the shared names gets the same groups, labels and descriptions as Nextcloud with no work, and
one that doesn't gets the same layout with guessed labels.

**Persistent and personalized stop being groups.** On the instance page today they are the "install" and
"customer" groups (`InstanceSettingsForm::groupOf()`). Under this plan a row stays in its topic group and carries
a chip (`Set at activation`, `Customers can change`), and the toolbar gains filters for them. Otherwise the same
`mariadb` would be under "Services" on one page and "Set at activation" on the other. This changes the instance
page slightly; see "Decisions".

### 2. One form for the plan, sharing the instance form's rules

**`PlanSettingsForm`** is to the plan what `InstanceSettingsForm` is to the instance:

- `groups(AppPlan $plan)`: the fields, grouped by the definition's `group`, each with `value`, `source`
  (`plan` when the plan holds a value that differs from the default, `default` otherwise; see "The plan's stored
  values"), `default`, `persistent`, `personalized`, `origin`, and `following`/`own`: how many apps on the plan
  resolve this setting from the plan, and how many hold a pin or a value of their own (one grouped query over
  `app_instances.settings` for the plan, not one per setting).
- `rules(AppPlan $plan, array $names)`: the same `rulesFor()` the instance form uses, moved to
  `ConfigurationDefinition::rules()`. The type→rule map in `Configurations@update` and `BulkEdit@update` goes.
- `apply(AppPlan $plan, array $values, array $resets, array $added, array $removed)`: writes only what it is
  given, under a row lock on the plan (two admins, or the bulk editor and the page, can't erase each other's
  change), casting with `ConfigurationDefinition::cast()` (the instance form's `cast()`, moved). A blank password
  keeps what is stored. A reset puts the default back.
- `instances(AppPlan $plan, string $name)`: the apps on the plan that don't follow it for one setting, with
  their value and why (pinned, set at activation, set by the customer), for the row's "N apps keep their own" link.

The bulk editor's controller calls the same `rules()` and `apply()` once per plan, so its three copies of the
casting go.

**The plan's own settings** (`additionalConfigs`) are stored as they are, through `normalize()` with `origin:
plan`. The form refuses a name that the profile declares, a name under `chart.` or `pvc.`, a name that isn't
`/^[A-Za-z][A-Za-z0-9_.-]*$/`, and a `personalized` (until slice 5 makes it a plan choice). A plan's setting can
now carry a `label`, `description` and, for `enum`, `options`.

### 3. The page

`PlanConfigurations.vue` is rebuilt on the instance page's parts:

- **`SettingsEditor`** (`InstanceSettings.vue` from #361, renamed, its pin-specific parts moved to the instance
  wrapper): the legend, the search, the filters, the groups and the save bar. It takes `groups`, the url and a
  `mode` (`instance`, `plan`). The plan's filters are "All", "Changed from default", "Not followed by every app".
- **`SettingInput`**: the input for one definition, by `type` and `editor`, extracted from `SettingField`. The
  only place a type is turned into an input, used by the instance page, the plan page, the customer page
  (`CustomerSettingsFields`), the features on both pages, and the "add a setting" form.
- **`SettingField`** keeps the row (name, value, source chip, hint, action) and takes its words from the mode:
  on the plan page the action is **Change** (start editing at the current value) and **Reset to default**; the hint
  is "Default: …" and, when apps don't follow the plan, "**3 apps keep their own**" (opens the list); a persistent
  setting being edited says "Reaches apps activated from now on. The 12 apps on this plan keep the value they were
  activated with."
- **`SettingsGroup`** learns repeatable groups: `persistence-<n>-*` and any other `<prefix>-<n>-<field>` set
  becomes one card per item with Add and Remove, from what `arrayConfigs.ts` does now. On the instance page they
  are read-only items (an instance can't add a volume this way; the volume stack's routes do that).
- **The values preview** stays, as a slot of `SettingsEditor` that only the plan page fills, with its debounce and
  the example instance as built.
- **Add a setting** is a modal with `SettingInput`s for the definition (name, label, type, options, persistent),
  and puts the new row in "Added for this plan" with a Remove action.
- **Volumes** stay where they are, as the section above, on `VolumeCard`. No change.

What the page looks like for each kind of app follows from the definitions, not from the page: a HelmForge chart
shows Scaling, Resources and Ingress; a generic app adds Image, Storage (repeatable), Health checks and an `env`
as rows; Nextcloud shows all of those plus its own groups. Same order, same words, same controls.

### 4. Features

`PlanFeatures.vue` (already in sections from #353) moves its inputs onto `SettingInput` and the normalized
`admin_settings()`:

- One section per feature: the status (`disabled`, `enabled`, `optional`), the feature's settings, the prices (for
  plans organizations subscribe to, as now).
- **How many apps override it**, and the list, from `features.<name>.override`, with a link to each app's edit page
  (the "For the plan overhaul" note in the instance plan).
- The instance page's `FeaturesSettings.vue` (from #347/#348, still `va-card`/`va-list`) moves onto
  `settings-section` and `SettingInput` at the same time, so the two features pages match.
- A feature's settings shape is decided here: a **map keyed by name**, as `FeaturesSettings` reads it. A list is
  accepted by `normalize()` and keyed by its `name`, so a plugin written either way works.

### 5. Plan-level control (later, each its own decision)

From "What the next session inherits", built only once 1–4 are in:

- **"Customers can change this"**, per configuration, on the plan. Defaults to the definition's `personalized`. The
  registry and `SettingValue` read the plan's choice before the definition's, and `CustomerSettings` already
  renders whatever is personalized. A switch on the row, in the plan mode only.
- **"Fixed for every app on this plan"** (`managed`): the instance can't hold its own value, and a pin is refused.
  The instance row shows "Set by the plan" and no Override. Before building it, `settings:audit` says how many
  apps would lose a pin.
- **Shared-app plans** keep their own tabs and no configuration page (`AppPlan::tabs()`). A child's page says which
  values come from its hub, as the instance plan already says.

### 6. The other plan tabs

- **Secrets** (`PlanSecrets.vue`, still `va-h3` and rows): onto `settings-section`, a data table of names with
  Reveal and Remove, and "Add a secret" in a modal. Its behaviour doesn't change.
- **Bulk edit**: the configurations step shows one `SettingsGroup` per group with a column per plan (the value per
  plan, `SettingInput` when editing, a "same in every plan" marker), using `PlanSettingsForm` per plan. The
  features step uses the features' `SettingInput`s.
- **Settings** (`PlanEdit.vue`: prices, limits, domains, servers): not instance settings and not touched beyond
  #353. Its limits work is `docs/plan-types-and-limits.md`'s.

### 7. The profiles

Once `normalize()` and `StandardSettings` are in, the profiles add `label`, `description` and `group` only where
the standard table and the guess are wrong, and descriptions for the app-specific settings an admin can't guess
(`nextcloud-*`, `civicrm-*`, `preview-*`). The detector adds a `group` to what it emits (it knows which concern
each setting came from). `docs/` gets a short "Declaring an app's settings" page for plugin authors: the shape,
the standard names, and that a declared label wins.

## The plan's stored values

`processConfigurations()` fills every default in, so a saved plan holds every value. Two ways to go:

- **(a) Keep storing every value; compare to tell "plan" from "default".** No data changes and no chart changes.
  A row is `default` when the stored value equals the profile's default. A later change to a profile's default
  doesn't reach a saved plan (as now). Reset writes the default.
- **(b) Store only what differs; absent means the default.** Cleaner, and a profile's new default would reach every
  plan that hadn't changed it. But it changes what renders on a control panel upgrade whenever a default changes,
  which today is a deliberate, reviewed plan edit. It needs a migration (drop the values equal to the default) and
  the `backup:charts` proof.

**Recommended: (a)** for this work. (b) is a separate decision about how profile defaults are rolled out, and
nothing here depends on it. `PlanSettingsForm` keeps the comparison in one place, so (b) stays a small change.

## Build order

0. **Pin the behaviour and read production.** Tests for the plan page as it is: what a save stores for each type
   (JSON as objects, a password kept when blank and not encrypted twice, a missing name filled with the default),
   the plan's own settings' validation, the bulk editor's save, `PlanValuesPreview` unchanged. Extend
   `settings:audit` with `--plans`: per plan, names stored that nothing declares, plan settings that shadow a
   profile name or sit under `chart.`/`pvc.`, `personalized`/`aspect` in `additionalConfigs`, JSON stored as
   objects, how many values equal the default, and per setting how many apps don't follow the plan. **Run it on a
   copy of production before slice 2.**
1. **One definition.** `ConfigurationDefinition::normalize()`, `StandardSettings`, and `rules()`/`cast()` moved
   out of `InstanceSettingsForm`. `InstanceSettings`, `InstanceSettingsForm`, `CustomerSettings` and
   `ApplicationService::configurations()` read through it. Visible change: labels and groups on the instance page
   come from the table. No stored data changes.
2. **`PlanSettingsForm`.** `Configurations@update`, `BulkEdit@update` and the values preview call it;
   `processConfigurations()` and the type→rule maps go. One cast, and the page and the bulk editor agree: a setting
   a plan adds is stored as its type keeps it (an `int` as a number), the types `yaml` and `json` are kept (the page
   dropped them, and the bulk editor also dropped `enum`), and the request's definition wins in both. A name the
   request leaves out keeps what the plan holds, and the default only when it holds none, so a password the request
   omits is no longer replaced. A plan cannot add a setting under a profile's name, a reserved one or one that is
   not a name (one it already has is left alone). JSON is decoded to arrays: a plan's settings are read back as
   arrays whichever it was stored as, so what is read and fingerprinted does not move, and only the stored text of
   an empty object changes (`{}` to `[]`). What is stored for the settings a plan adds is as it was, `value` and
   `additional` included, since it is fingerprinted (`additionalConfigs` is a plan input of the release and settings
   aspects): taking them out is a decision for the migration that re-stamps. The row lock. The counts and the
   instance list.

   *Built* in three stacked branches: slice 0 (the tests that pin how the plan's pages save, and `settings:audit
   --plans`), slice 1 (`ConfigurationDefinition`, `StandardSettings`, the strings in both languages) and slice 2
   (`PlanSettingsForm`). The one definition is read by the instance page, the customer's page and the plan's
   configurations; the instance page keeps its install-time and customer cards until slice 3 turns them into chips.
3. **The components and the configuration page.** `SettingInput` out of `SettingField`; `SettingsEditor` out of
   `InstanceSettings` with the two modes; repeatable groups; the persistent/personalized chips and filters on
   both pages; `PlanConfigurations.vue` rebuilt; the add-a-setting modal. `arrayConfigs.ts` keeps its naming
   helpers and loses `buildRows()`. The element ids the browser tests use stay (`#submit`, and the bulk editor's
   `#new-config-name`); the page's own scroll-to-error moves from `config-<name>` to `setting-<name>`.
   *Built* (first part) in `claude/plan-settings-3-page`: `SettingInput` (one input per type, used by the instance
   page's Override and by the plan's rows), and the plan's configurations page grouped under the instance page's
   headings, with each setting's label, description, a "set at activation" chip, search and an activation-only
   filter, and "N apps keep their own" opening the list of those apps (`GET .../configurations/{name}/instances`).
   Settings a plan adds get a label and group like the profile's. Not yet built from this slice: `SettingsEditor`
   with two modes, the instance page's cards for install-time and customer settings as chips (they stay as they are),
   and the add-a-setting modal (the inline form stays).
4. **Features on both pages.** `PlanFeatures.vue` and `FeaturesSettings.vue` on `SettingInput` and sections, the
   settings map, the override count and list.
   *Built* in `claude/plan-settings-4-features`: `FeatureSettings::schema()` turns a feature's `admin_settings()`
   (a map or a list, with the type as an input's or as a configuration's) into one shape that both pages read, so the
   plan's page and the app's override show a feature's settings with the same `SettingInput`. The plan's features
   page says how many apps on the plan override each feature, and lists them (`GET .../features/{name}/instances`,
   in the same `KeepersModal` the configurations page uses). The bulk editor still reads `admin_settings()` as it was.
5. **The other tabs.** Secrets restyled; bulk edit on the plan form and the shared components.
   *Built* in `claude/plan-settings-5-tabs`: the Secrets tab on the same section and row layout as the other tabs, and
   the bulk editor's configurations in the plan page's groups with `SettingInput` in each cell, as its features now
   do (a feature's settings show in the bulk editor whichever way the feature declares them; they were skipped for
   the usual map form). The bulk editor was already on `PlanSettingsForm` from slice 2.
6. **Plan-level control.** "Customers can change this", then (after the audit) "fixed for every app".
   *Built* in `claude/plan-settings-6-control` (the first of the two): "Customers can change this" on each of the
   profile's settings on the plan page. The plan stores only the choices that differ from the profile's
   (`settings.customerEditable.<name>`); `ConfigurationDefinition::personalized()` is the one place that reads it,
   for `SettingValue`, the registry, the customer's page and the audit. The activation form still offers the profile's
   own flag. "Fixed for every app" is not built: it waits on open question 1.
7. **Profiles.** Labels, descriptions and groups where the table is wrong; the detector's groups; the page for
   plugin authors.
   *Built* in `claude/plan-settings-7-profiles`: the standard table covers what the built-in apps and plugins share
   (the scheduled job, the health checks, sign-in, mail and PHP settings, with an app's own name in front read as the
   shared setting), and the app-specific names an admin cannot guess (`preview-*`, `imaginary-*`, `metrics-*`) have a
   label and description in both languages. They are in the same table rather than on each profile, since a profile's
   static `$configurations` cannot be translated. The detector says the group of what it builds. The page for plugin
   authors is `docs/declaring-app-settings.md`.

0 and 1 are safe alone. 2 is the only one that can change what is stored (how JSON is decoded), with the proof. 3 needs
#361 merged. 4 needs #347/#349 merged. 6 is decisions as much as code.

## Decisions I made, which you can overrule

- **Topic groups on both pages**, with persistent and personalized as chips and filters, not groups. The instance
  page's "Set at activation" and "Customers can change" cards go.
- **A shared table of standard names** rather than asking every profile to declare labels and groups. Profiles,
  plugins and the detector can still declare their own, and a declaration wins.
- **Store every plan value, as now** (option (a) above).
- **One component per concern, two modes**, rather than a plan copy of the instance components. The plan page's
  only extra parts are the values preview, the repeatable Add/Remove and the add-a-setting modal.
- **A feature's settings are a map by name.** Lists still work.
- **The plan's own settings can't take a profile's name or a reserved name.** The audit lists any that do today,
  and they are left as they are until someone decides.

## Out of scope

The organization plans (`Admin/Plans`, packaged and pay per app) beyond what #353 did; prices and limits
(`docs/plan-types-and-limits.md`); option (b) for defaults; the server and version settings pages (which can use
`SettingInput` later); new configurations for any app.

## Open questions

1. Should "fixed for every app on this plan" be built at all, or is a pin per app enough?
2. For a persistent setting, should the plan page offer "apply to the apps on this plan too" (pin it on each), or
   only list them? This plan only lists them.
3. Are there plugins besides ERPNext whose `admin_settings()` or `$configurations` should be read before slice 1?
