# Plan: predefined values for app plan settings (`{url}`, `{domain}`, ...)

Status: proposed, for review. Nothing here is built.

## The problem

A plan's configuration is one value for every app that is activated on it. Some settings can't be one value, because
the right one depends on the app being activated. The first case: `wordpress.siteUrl` should be that WordPress's own
address, which the plan can't know. Today the admin can only type a fixed string, so the setting either goes unused or
every instance gets the same wrong value.

The proposal: next to a string setting on the plan's configuration page, a small button inserts a **predefined value**
(`{url}`, `{domain}`, ...) into the field. The plan stores the text as typed (`https://{domain}/wp`). The real values are
substituted from the app instance when the setting is read for an instance.

## What the code does today (why this is a small, central change)

- The plan's values live in `AppPlan::settings['configurations'][<name>]`, edited on
  `resources/js/Pages/Admin/Applications/Plans/PlanConfigurations.vue` through `components/Settings/SettingInput.vue`.
- Every reader of a setting goes through **`SettingValue::for($instance, $name)`**
  (`app/Support/InstanceSettings/SettingValue.php`), reached by `AppInstanceService::configuration()`. It picks the
  winning layer: admin pin (`override.*`), the instance's own copy (`configurations.*`, only for persistent or
  personalized settings), the plan's value, the profile default. That is the one place a value is decided.
- A **persistent** setting is copied from the plan to the instance when it is activated
  (`ApplicationService::persistentConfigurations()`, called from `ApplicationService::activate()`), so the copy is made
  *before* the activation's `$domain` is associated (`ApplicationService::activate()` sets `primary_domain` after it)
  and a customer can change the domain later (`AppInstanceService` around line 186, `WordpressRancherJobs::updateDomain`).
- The plan editor's live example (`PlanValuesPreview`) renders charts for a borrowed real instance or an
  `ExampleAppInstance`, so it will show filled-in values for free once substitution lives in `SettingValue`.
- The instance's own address is already worked out in one place: `AppInstance::address()` (scheme + `domain()`),
  `domain()` (primary domain, parent's domain, or the base domain). The Wordpress profile already passes it around as
  `APP_URL`.

## Design

### 1. A registry of predefined values: `PredefinedValues`

New class `app/Support/InstanceSettings/PredefinedValues.php`, next to `ConfigurationDefinition` and `StandardSettings`.
One static map, token => resolver `fn (AppInstance): ?string`, plus a label and description per token (translated, in
`admin.predefined_values.<token>.{label,description}` in `resources/lang/en` and `es`, like `StandardSettings`).

API:

```php
PredefinedValues::all(): array                          // for the picker: [{token, label, description, example}]
PredefinedValues::resolve(mixed $value, AppInstance $i) // replaces known tokens in a string; anything else passes through
PredefinedValues::tokensIn(string $value): array        // for validation
```

Rules for substitution:

- **Only known tokens are replaced.** `{foo}` or a JSON/YAML brace is left alone, so the feature can't corrupt a
  JSON/yaml/textarea value that happens to contain braces. A typo like `{dmain}` is caught by validation (below) instead
  of silently shipping.
- A token is written `{name}`. To write a literal one, double the braces: `{{url}}` => `{url}`. (Helm's `{{ }}` doesn't
  appear in these values; if a setting ever needs both, the escape covers it.)
- Resolved lazily and per call, never cached on the plan, so a changed domain is picked up.
- A resolver returns `null` when it has nothing (no SSO server, no parent). Then the token resolves to an empty string
  and the instance's page shows a warning chip; see "Open questions" for whether it should fail activation instead.
- Secrets are excluded on purpose: no database password, API password or SSO secret. A plan value is stored in plain
  text and shown in the preview.

### 2. Where substitution happens: `SettingValue`

`SettingValue::for()` computes the winning layer. After that, if the winning value is a string, run it through
`PredefinedValues::resolve()`. Keep the layers' *raw* contents untouched (`layers` still holds `{url}`), and add a
`raw` property alongside `value`, so the instance settings page can show "resolves to `https://x.example.org`" next to
"stored as `{url}`".

Consequences:

- It works for non-persistent, persistent and personalized settings alike, with no change to `activate()`.
- Persistent settings keep copying the *raw* string at activation, and resolve on read. Persistent still means "fixed
  at activation": the plan's later edits don't reach the instance. The token stays live, which is what a site URL
  wants: it follows a domain change instead of freezing the old one. (If someone wants a frozen snapshot, see open
  question 2.)
- `PlanValuesPreview`, `AppProfile` consumers, `HelmChart`, Rancher jobs and `AspectInputs` all already read through
  `configuration()`, so none of them need to know. The audit/diff code that compares an instance with its plan
  (`SettingsAudit`, `PlanSettingsAudit`, `IgnoredOverrides`) must compare **raw** values, or an instance would look
  like it differs from its plan whenever a token resolves. That is the main place to be careful.

Reads that bypass `SettingValue` need a quick audit: `ApplicationService::configurations()` (builds the plan page and
the customer's personalized page), `AppInstanceService::personalized_settings()`, and `AppPlanService::configuration()`.
The customer's page should show the *resolved* value for an instance and the *raw* one only on the plan page.

### 3. The UI: a token button beside string fields

In `SettingInput.vue`, for `string` and `textarea` types (and not `password`, `enum`, `int`, `bool`), add an
`#append` slot to the `va-input` / `va-textarea` with a small icon button (`{ }` icon). It opens a `va-dropdown` /
menu listing the available tokens, each with its label, a one-line description, and an example. Choosing one inserts
the token at the caret (falling back to appending when the field isn't focused) and emits `update:modelValue`.

- New component `components/Settings/PredefinedValuePicker.vue`, so the bulk editor
  (`BulkEdit/BulkEditConfigurations.vue`) and the "Add new configuration" box get it too, as they use `SettingInput`.
- Opt-in by a prop, `predefined` (default off), turned on by the **plan** pages only. The instance's pin editor
  (`SettingField.vue`) gets it too once Slice 3 lands, since a pin is also a template; until then it stays off
  so a pin keeps meaning "this literal value".
- The list of tokens comes from the page's props (`predefinedValues`), sent by `Configurations::edit()` and the bulk
  editor controller, so the front end never hard-codes it.
- A definition can opt out with `'predefined' => false` (a setting where `{...}` is meaningful as-is), and can narrow
  the list with `'predefined' => ['url', 'domain']`. `ConfigurationDefinition::normalize()` fills the default (`true`
  for string and textarea types).
- Below the field, when the stored text contains tokens, show a muted line with the resolved example from the borrowed
  preview instance ("e.g. `https://acme-wp.example.org/wp`"), reusing `PlanValuesPreview`'s instance choice, so the
  admin sees what an instance will get.
- Strings: all new text goes through `__()` / `$t()` and both language files, per the localization skill.

### 4. Validation

`PlanSettingsForm::rules()` (plan save) adds a rule for string-valued settings: every `{token}` must be a known one,
unless doubled. The error names the unknown token ("`{dmain}` isn't a predefined value. Did you mean `{domain}`?").
`ConfigurationDefinition::rules()` still validates the stored string as before, so a rule like `url` or `max:255`
would run against the *raw* text and reject `{url}`. To avoid that, validate resolved text for the type rules by
substituting each token with a representative example from the registry before running the profile's rules. (`{url}`
-> `https://example.org`, `{domain}` -> `example.org`.)

## The values to offer

Resolved from the `AppInstance` (and what hangs off it) when read. Ordered by how likely a plan needs them. The first
group is what the request asked for; the rest were found by reading what the profiles and jobs already compute.

**Address (the request)**

| Token | Resolves to | Source |
| --- | --- | --- |
| `{url}` | `https://acme-wp.example.org`, scheme and host, no trailing slash | `AppInstance::address()` |
| `{domain}` | `acme-wp.example.org` | `AppInstance::domain()` (primary domain, the parent's for a shared child, else the base domain) |
| `{scheme}` | `https` / `http` | the scheme `address()` picks |
| `{subdomain}` | `acme-wp`, the first label of the domain | derived from `domain()` |
| `{base_domain}` | the control panel's base domain, `example.org` | `Settings::get('base_domain')` |
| `{admin_url}` | the app's admin page, `{url}` + the version's `admin_path` | `AppInstance::admin_address()` |

**Which instance**

| Token | Resolves to | Source |
| --- | --- | --- |
| `{instance_name}` | `wordpress-ab12c`, the unique release name | `AppInstance::name` |
| `{instance_label}` | what the customer called it | `AppInstance::label` |
| `{instance_id}` | the numeric id | `AppInstance::id` |
| `{app_slug}` / `{app_name}` | `wordpress` / `WordPress` | `Application` |
| `{plan_name}` | the plan's name | `AppPlan` |
| `{version}` | the app version, for `image` or path settings | `AppVersion` |

**Who owns it**

| Token | Resolves to | Source |
| --- | --- | --- |
| `{organization_name}` | e.g. `Acme Church` | `Organization::name` |
| `{organization_slug}` | `acme`, safe for hostnames, bucket and database names | `Organization::slug` |
| `{organization_id}` | numeric id | |
| `{admin_email}` | the organization's primary contact's email: the natural default for a site admin email setting | `Organization::primary_contact` |
| `{locale}` | the organization's `default_locale` | `Organization::default_locale` |

**Mail** (the Wordpress jobs already derive these by hand)

| Token | Resolves to | Source |
| --- | --- | --- |
| `{mail_from}` | the control panel's from address | `config('mail.from.address')` |
| `{mail_domain}` | the domain part of it (`NO_REPLY_DOMAIN` today) | derived |

**Connected services** (empty string when the instance doesn't have one)

| Token | Resolves to | Source |
| --- | --- | --- |
| `{sso_url}` | the SSO server's address | `AppInstance::sso_server` (used for the `OIDC_ENDPOINT_*` URLs) |
| `{sso_slug}` | the app's slug on the SSO server | `settings['sso.slug']` |
| `{db_name}` / `{db_user}` | the app's database name / user, never the password | `AppInstance::databasename` and its user |
| `{parent_url}` / `{parent_domain}` | the hub's address, for a shared child | `AppInstance::parent` |
| `{control_panel_url}` | this control panel's URL (`CP_URL` today) | `config('app.url')` |

Suggested first slice: `{url}`, `{domain}`, `{scheme}`, `{subdomain}`, `{instance_name}`, `{organization_slug}`,
`{organization_name}`, `{admin_email}`. The rest are one registry line each, so they can follow without any new
mechanism. `{db_*}` and `{sso_*}` depend on resources that don't exist yet at the moment of some reads; see open
question 3.

Deliberately **not** offered: passwords, API tokens, the SSO client secret, the database password (plain-text plan
storage, and the plan preview). A secret that must differ per instance is a different feature (generated secrets).

## Slices

1. **Registry and resolution** (backend only). `PredefinedValues` with the first-slice tokens, `SettingValue`
   substitution with `raw` kept, tests: each token against a seeded instance (own domain, base domain, shared child
   whose domain comes from the parent), unknown braces untouched, `{{url}}` escape, null resolvers.
2. **Audit and compare paths** use raw values (`SettingsAudit`, `PlanSettingsAudit`, `IgnoredOverrides`, customer's
   personalized page). Tests that an instance on `{url}` shows as in sync with its plan.
3. **Validation**: unknown token rule in `PlanSettingsForm::rules()`, type rules run on example-substituted text.
4. **UI**: `PredefinedValuePicker.vue`, wired into `SettingInput`, plan configuration page, "Add new configuration"
   box, bulk editor; props from the controllers; `ConfigurationDefinition::normalize()` gets the `predefined` key;
   the resolved-example line under the field. Vue + lang strings in en and es.
5. **Instance page**: show "stored as / resolves to" on the instance settings page, and offer the picker on pins.
6. **Docs**: add a "Predefined values" section to `docs/declaring-app-settings.md` (token list, the opt-out key,
   escaping), and use `{url}` in `WordpressProfile`'s site URL setting as the first real user.
7. **More tokens** as profiles ask for them.

## Tests

- Unit: `PredefinedValues::resolve()` (known, unknown, escaped, nested braces, null results, non-strings).
- Feature: `SettingValue` for a plan-layer value, a persistent instance copy and a pin, with a primary domain changed
  after activation (the token follows it).
- Feature: plan save rejects `{dmain}`, accepts `{url}` for a setting with a `url` rule.
- Feature: `Configurations::preview` returns resolved values for the borrowed instance.
- Browser/Vue: picker inserts at the caret and emits the model update (Playwright check of the plan page).

## Open questions

1. **Syntax.** `{url}` (as asked) is short but shares braces with JSON and Helm. The strict whitelist makes that
   safe; `${url}` or `{{url}}` would be more distinctive but noisier to type. Recommendation: `{url}`.
2. **Live or frozen for persistent settings.** The plan above resolves on every read, so a persistent
   `{url}` follows a domain change. If a setting must stay at what it was at activation, add a definition key
   (`'resolve' => 'activation'`) that resolves and stores once, after the domain is attached. Recommendation: live by
   default; add the key only if a real setting needs it.
3. **An empty result.** A token with nothing to give (no SSO server) resolves to an empty string. Should it block
   activation with a clear error instead? Recommendation: empty string plus a warning on the instance page; make it an
   error only for the address tokens, which an instance always has.
4. **Which types.** `string` and `textarea` only at first. A `yaml`/`key_value` setting (e.g. trusted domains) would
   want tokens inside its string values: resolve string leaves recursively. Recommendation: later, once a profile needs it.
5. **The `domain()` of an instance that has no domain yet** (an example instance, or a shared app added before it is
   activated) falls back to the base-domain form, so the plan's preview looks right; confirm that's the wanted answer for
   the real instance too.
