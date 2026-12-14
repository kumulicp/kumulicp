# Plan: draft plan settings, a version selector, history with revert, and a chart-setting picker

Status: proposed, for review. Nothing here is built, and nothing is committed or pushed.

## Why

A plan's settings are one live copy, and they are read for whatever version is active. Moving an app from chart
1.0.0 to 2.0.0 therefore goes like this today:

1. 2.0.0 is added as a version that is not enabled yet.
2. The plan editor only knows 1.0.0's settings, because the plan follows the active version. The new 2.0.0 paths
   can't be seen or set.
3. 2.0.0 is tested against the plans as they stand. `VersionFingerprint` hashes each plan's live `settings`,
   `features` and server ids, and `AppVersion::testGate()` reports `stale` when they change after a test.
4. 2.0.0 is enabled, the new paths show up, and setting any of them makes the tests stale, so they run again.

Editing the live plan early isn't an answer: customers keep activating and updating on it, and a value for a path the
active chart doesn't have goes out to 1.0.0 too (Helm ignores it, unless the chart's schema forbids extra keys).

So: the changes for the next version are made on a **draft** of the plan that nothing live reads, tested as a
unit with 2.0.0, and published when 2.0.0 is enabled. Every change to the live plan is kept in a **history** that can
be reverted. A **version selector** in the plan editor switches between the live settings and the draft, and the
add-a-setting box becomes a **picker** of the settings the selected version's chart has.

## What the code does today

- `app_plans.settings` (JSON: `configurations`, `additionalConfigs`, customer-editable flags, features, domain
  options, ...), `app_plans.features` (JSON) and `web_server_id`/`database_server_id`/`sso_server_id` are the plan's
  settings. Prices are in `plan_prices`. About 110 places read `$plan->settings` or `$plan->setting()` directly, so
  anything that must stay untouched by a draft is best left in the same place, and the draft stored elsewhere.
- `PlanSettingsForm` (`rules`, `additional`, `values`, `apply`) is the one reader/writer for the plan's
  configurations; the plan page and the bulk editor both go through it.
- `AppPlan::versionGroup()` / `activeVersion()`: a plan picks a version group (else the app's default group), and the
  group carries the chart (`AppChart`) and its versions. A version holds only `chart_version`.
- `VersionTestRunner::start()` tests a version on the plans from `testPlansQuery()` with fresh installs and, when
  there is a baseline, upgrade steps. Steps install on the live plan (`step->plan`). `VersionFingerprint::for()` is
  the staleness check.
- `DefinitionObserver` watches `AppPlan`; a change to the live plan marks the instances on it as needing an update
  (`docs/updates.md`). A draft in its own table never reaches it, which is what we want.
- `ChartPackage` reads a chart's `values.yaml` and `values.schema.json`; `ChartRepositoryResolver` finds its
  repository; `ChartCatalogSync` already downloads every HelmForge chart daily.

## Design

### 1. Revisions: one table for history and drafts

New table **`app_plan_revisions`**:

| column | meaning |
|---|---|
| `app_plan_id` | the plan |
| `kind` | `live` (a point in history) or `draft` |
| `number` | live revisions only: 1, 2, 3... per plan |
| `snapshot` | JSON: `settings`, `features`, `web_server_id`, `database_server_id`, `sso_server_id` |
| `changed` | JSON: the keys that differ from the previous revision, for the list view |
| `source` | `edit`, `bulk_edit`, `publish`, `revert`, `system`, `import` |
| `base_revision_id` | a draft: the live revision it was cut from |
| `target_version_id` | a draft: the version it is for (required; a draft always belongs to a version) |
| `user_id`, `note`, `created_at` | who, why, when |
| `draft_for_plan_id` | a draft: same as `app_plan_id`, unique, so a plan has at most one draft |

- **Live revisions are append-only.** A draft is one mutable row per plan.
- **What a draft holds:** everything in the snapshot, so "all plan related settings", not only the configurations.
  Left out, decided: name, description, order, `hidden`, `archive` (cosmetic, outside every fingerprint per
  `docs/updates.md`) and prices (`plan_prices`, which billing providers read; a version change never needs them).
- **Recording history:** an `AppPlan` observer (next to `DefinitionObserver`) writes a `live` revision whenever
  `settings`, `features` or a server id changes, with the user from the auth context and the source from a small
  context the writers set (`PlanSettingsForm::apply`, `BulkEdit::updateConfigurations`, the other plan controllers).
  Doing it in the observer means no writer can forget, including the 110 odd ones that go through `updateSetting`.
  The first save of a plan with no history records its current state as revision 1 so there is something to revert to.
- **Secrets:** passwords and `PlanSecretsService` values are stored encrypted. The snapshot copies the stored value
  as is, and the history view shows only that it changed, never the value.
- **Retention:** keep every revision for a year, then thin out to the last 100 per plan. A job, not a limit on
  writing.

### 2. Draft lifecycle

- **Create** for a target version: "Create draft for 2.0.0" copies the live plan (`base_revision_id` = the current
  live revision). It is offered on the plan page, in the bulk editor, and as a prompt when a version is added to the
  plan's group.
- **Edit:** the plan's Configurations tab (and the other settings tabs) edit the draft when it is selected. The draft
  has no effect on any instance or on customers: nothing live reads it.
- **Target:** one draft per plan, and it always has a target version. If 2.0.0 is abandoned for 2.0.1, the draft is
  re-pointed (with a note in its history), not recreated. There are no untargeted drafts: a change to the plan for the
  version it already runs is a normal live edit, and is in the history.
- **Out of date:** if the live plan changes while a draft exists (a 1.0.0 hotfix, a changed server), the draft's base
  is behind. The editor shows "the live plan changed: N settings" and offers a per-setting **rebase** (take live /
  keep draft; a setting changed only on one side is taken automatically). Publishing is blocked until the draft is
  rebased, so a publish can never overwrite a live change nobody looked at.
- **Publish** writes the draft over the live plan in one transaction, as a `publish` revision, and removes the draft.
  It happens in two ways:
  - **With the version.** Enabling the target version publishes the drafts that target it, in the same transaction
    that enables the version. The version's enable screen lists them ("2 plan drafts will be published"). A draft
    that is behind its base blocks the enable, with a link to rebase.
  - **By hand,** only for a draft whose target is already the active version (it was enabled while the draft was
    left behind, or enabled without it). Never for a target that isn't enabled, so a live plan never gets settings
    for a chart that isn't running.
- **Discard** deletes the draft; the live plan is untouched.
- Publishing is an ordinary write to the live plan, so `DefinitionObserver` marks the instances as out of date, as for
  any plan edit today. Upgrading them is still the existing, separate mass-upgrade action.

### 3. Tests and bypasses against the draft

This is the part that has to be right, because it is the point of the work.

- **The fingerprint** (`VersionFingerprint`): for a candidate version, each plan's payload is the draft's snapshot if
  the plan has a draft targeting that version, otherwise the live plan's. The draft's content therefore decides
  whether a test is `stale`. After publish, the live plan equals the draft, so the same payload hashes the same and
  the passed test stays valid at enable time. Editing the draft after a test makes it stale, as intended, and the
  edit-before-test order means that happens once.
- **The runner** (`VersionTestRunner`): steps record the draft they ran against (`plan_revision_id` on the step), so a
  run can be traced to the exact content tested. A fresh-install step installs with the draft's settings.
- **How a test install reads the draft** is the one hard problem. Instances read their plan through `plan_id`, and
  the readers are all over the code, so the draft can't simply be "a flag" the readers consult. Recommended: at step
  start, materialise the draft as a throwaway **test plan** (a hidden `AppPlan` row cloned from the draft's snapshot,
  the way a shared app's hidden plan already exists), install on it, and delete it with the test org when the step
  ends. No reader changes; customers never see it (`hidden`). Caveats to settle in a spike: it needs the prices and
  version-group membership of the real plan copied or ignored, it must not trip the billing or `DefinitionObserver`
  paths, and an **upgrade step** has to install the baseline on the *live* plan (what customers have) and then move the
  instance to the draft's test plan for the upgrade, since the upgrade is the thing being proved.
- **Bypass** works as it does now, on the same fingerprint: it applies to the version as tested with those drafts.

### 4. Version selector in the plan editor

- A **"Settings for"** select at the top of the plan's Configurations tab (and the other tabs that carry plan
  settings), and in the bulk editor: *Live: 1.0.0 (active)* and *Draft for 2.0.0 (not enabled)*. The choices are the
  plan's group's active version and its draft's target.
- It is remembered in the URL (`?for=draft`), so a link opens the right one. A coloured banner says which is being
  edited, and the draft view has *Compare with live*, *Rebase*, *Discard* and *Publish* (when allowed).
- The selector decides three things: where `PlanSettingsForm` reads and writes, which chart the picker and the values
  preview use, and what the review panel compares.
- **`PlanSettingsForm` writes through a small `PlanSettingsStore`** with two implementations, the live plan and the
  draft, so the validation and casting are unchanged and not copied. This touches `apply()`, `values()`, `declared()`
  and the readers behind them; `keeping()` / `instances()` still describe the live plan's instances (the apps that
  keep a value of their own are about the live plan whichever copy is being edited).
- **Review panel** (draft only): compares the draft's target chart with the live version's chart and lists *New in
  2.0.0*, *Gone in 2.0.0* (settings the plan sets whose path the chart dropped; `ValuesContract::removedKeys()` does
  this half today) and *Changed* (a default or allowed values moved). The same comparison runs for live: it flags a
  setting the plan added whose path the active chart no longer has.

### 5. History view and revert

- A **History** tab on the plan: a list of live revisions (number, when, who, source, "3 settings changed"), each
  expandable to a diff of old → new per setting, with secrets masked. Drafts show as a pinned row at the top.
- **Compare**: any revision against the current live plan, or two revisions.
- **Restore as draft**: loads a revision into the plan's draft (replacing it, with confirmation), so an old
  state can be reviewed and tested before it goes live. The safe default.
- **Revert live**: writes the revision's snapshot to the live plan as a new `revert` revision (history is never
  rewritten). The dialog states how many instances are on the plan and how many keep their own value for a changed
  setting (`PlanSettingsForm::keeping`), since the revert reaches the rest. If the revision has settings the active
  chart doesn't have, the dialog lists them.
- Revert and publish use the same write path and the same drift marking as any edit.

### 6. Chart-setting picker

Replaces the "Add new configuration" name box and type select, on the plan page and the bulk editor, for whichever
copy is selected.

- **Catalog** `ChartSettingsCatalog::for(AppVersion $version)` flattens the chart's `values.yaml` defaults and
  `values.schema.json` into `{name, path, type, default, description, options, in_use}`:
  - Walk `values.yaml`, merge the schema at each path (`description`, then `title`; `type`; `enum`; `default`). A
    schema-only path is listed too. Maps recurse; arrays are skipped (lists of objects are the existing
    `<prefix>-<n>-<field>` array configs).
  - `name` is the dotted path with dots turned into dashes (what `HelmChart::valuesWithAdditionalConfigs()` undoes
    with `str_replace('-', '.')`). A key that itself contains `-` or `.` is skipped, as the name can't round-trip it.
  - Types: string → `string`; integer/number → `int`; boolean → `bool`; enum → `enum` with `options`; a multi-line
    default → `textarea`; anything else → `string`. No schema: types from the default, no descriptions.
- **The chart is the selected version's**: `$plan->activeVersion()` for live, the draft's `target_version_id` for
  the draft. Not the app's latest version: an app can have several charts and the latest version may be on a
  different one. In the bulk editor, the selected plans' versions, listing only settings common to all.
- **Endpoint** loaded when the panel opens: `GET .../configurations/chart-settings?for=live|draft` (plan page) and
  the bulk equivalent. It returns the list minus names already on the plan, or `{status: "unavailable"}`, and the
  box falls back to the old free-text name.
- **Component** `ChartSettingPicker.vue`, shared by both pages: a searchable `va-select` with `allow-create` (so a
  typed custom name still works), filtering on name, path **and description**; under it the description, `Default:`
  and `Allowed values:`; choosing sets the name and type (the type select stays editable). Capped at about 200 shown
  matches. `addNewConfig()` copies `options`, the default as the starting value, and the description into the row.
- **Saving an `enum`** plan-added setting: check that `type: enum` + `options` survive `PlanSettingsForm::additional()`
  and validate; add it if they don't.

### 7. Load on the chart repositories (HelmForge)

A cold lookup is two requests (`index.yaml` and the `.tgz`, since `HttpChartRepository::package()` reloads the
index). Small next to what `catalog:sync` and the compatibility checker already do, if it is cached:

- Catalog first: have `ChartCatalogSync`, which already downloads each new chart version, store the flattened
  settings list with the chart's `catalog` so the picker usually needs no network call. Live download is the
  fallback, for a chart not in the catalog (a non-HelmForge or private one).
- Cache per `chart_name` + `chart_version` for a day (a version never changes), a `Cache::lock` around the fetch so
  simultaneous cold opens make one download, and a failure cached for a minute so a slow or down repository isn't
  retried on every open.
- `config/cache.php` defaults to the `file` driver; with several app servers each downloads once. Acceptable.

## Tests

- **Revisions:** an edit through each writer records a revision with user and source; a no-op save records none;
  secrets are never in the diff output; revert and restore-as-draft produce the right snapshot; retention keeps the
  rules.
- **Draft:** a draft isn't read by any live path (a plan with a draft behaves as without it: instances, values
  builder, `DefinitionObserver` untouched); rebase merges one-sided changes and stops on conflicts; publish is
  blocked behind a base; publish with enable is one transaction (fails together).
- **Fingerprint and tests:** a draft changes the candidate version's fingerprint and not the active one's; editing the
  draft makes a passed test `stale`; after publish the fingerprint still matches; the test install receives the
  draft's values, never the live ones; the upgrade step installs on live and upgrades onto the draft.
- **Catalog:** schema + values merge, enum, types, arrays skipped, `-`/`.` keys skipped, schema-only path, no-schema
  fallback, and every listed name round-trips through `str_replace('-', '.')`.
- **Endpoint and caching:** the list for the selected copy's chart, names already on the plan hidden, `unavailable`
  for no chart or a failed fetch, the cache and lock called once.
- **Browser:** pick a setting and see its description; type a custom name; switch the selector and see the banner;
  create, edit and discard a draft; history diff and revert; update `BulkEditTest` "adds a new config row", which
  fills `#new-config-name input`.

## Build order

Each step ships on its own.

1. **Catalog and picker** on live (the plan's active version): catalog, endpoint, `ChartSettingPicker`, both pages,
   i18n. Gives the original ask with no data model change.
2. **Revisions and history:** table, observer, History tab with diffs, Compare, Revert live. Useful by itself.
3. **Drafts:** `PlanSettingsStore`, create/edit/discard/rebase, the version selector, the draft banner, picker and
   preview following the selector, bulk editor.
4. **Review panel:** new / gone / changed against the target chart.
5. **Spike, then tests against the draft:** the test-plan approach (including the upgrade step), the fingerprint,
   publish-with-enable. This is the riskiest step; do the spike before step 3 is relied on.
6. **Catalog-backed settings** in `ChartCatalogSync` and the lock, to take the load off the repositories.

## Decisions

- Prices and plan identity (name, description, order, hidden, archive) are not in the draft.
- Every draft belongs to a version; there are no staged edits without one.
- Publishing a draft and reverting live use the same permission as editing a plan.

## Open questions

- **Test plan versus an overlay.** A throwaway hidden plan is the recommendation for how a test reads the draft. An
  overlay that makes `AppPlan` read the draft for specific instances would avoid cloning but touches the 110 readers.
  The spike in step 5 decides.
- **Which statuses a candidate version has.** The selector offers the group's versions that aren't enabled; confirm
  against how `Versions` creates and statuses a new version before building it.
- **Retention.** A year, then the last 100 per plan, or keep everything.
- **Prefill the chart default** as the value of a setting added from the picker (proposed), or leave it empty.
- **Settings Kumulicp sets itself** (image, ingress host, ...) appear in the chart's defaults: hide them (most are in
  the profile's list, so `in_use` covers them) or show them with a warning that Kumulicp overrides them.
