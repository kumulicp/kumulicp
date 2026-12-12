# Plan: Single-organization install mode

Status: proposal. Nothing in this document is implemented yet.

## Goal

At install time an operator chooses **Single organization** or **Multi-tenant**.
In single mode KumuliCP behaves like a self-hosted app launcher for one
organization:

- Every app is available and every plan limit is unlimited, with no plan
  setup required.
- Organization plans, subscriptions, billing and self-registration are gone
  from the UI and the routes.
- Admin and organization views sit in one navigation instead of two separate
  worlds.
- Discover is the single catalog of apps. An app that is not ready to install
  shows what is missing and links straight to the admin page that fixes it.

Multi-tenant installs keep working exactly as today.

## What already exists

| Piece | Where | What it gives us |
|---|---|---|
| Installer creates one org | `app/Http/Controllers/Setup.php` | A `superaccount` org with an "unlimited" `Plan` (`max: null` everywhere) and an admin user. Single mode extends this. |
| The superaccount is already the system org | `Organization::where('type','superaccount')` is used about 20 times | Background actions, version tests, notifications and Stripe all resolve to it. Single mode can reuse it as *the* org. |
| Feature flags | `config/toggle.php` (env defaults), `toggles` table (saved state, edited under Settings → Features), `EnsureFeatureEnabled` (`toggle:` route middleware), `MenuService`, shared as `$page.props.flags` | A working pattern for "hide the menu item and 404 the routes". |
| Billing can be off | `BillingService::__call` returns false for `isBillable` when no driver is set; `has-billing-account` gate exists | Payment screens already hide when `BILLING_DRIVER` is empty. |
| Admin and org menus are separate | `HandleInertiaRequests::menu()` picks `admin` or `organization` by URL prefix | The seam to merge them. Menu items already support a `badge` (a shared prop name, used by the Updates page for its pending count). |
| Discover flow | `Account\Discover`, `Pages/Organization/Discover/*` | Already has a deny-message banner with a button (`missing_parent_app`, `plan_limit_reached`). We extend it. |
| Admin app, version and plan pages | `Admin\Applications*`, `routes/web.php` `admin/apps/{app:slug}/...` | Deep-link targets for every "fix it" action. |

### Why Discover is empty for the superaccount today

`Setup::build()` saves the plan with `app_plans = {}`.
`BasePlanService::enabledApps()` only returns apps that have an `app_plans[slug].plans` entry, and the `view-app`,
`activate-app` and `select-app-plan` gates all check the same thing. So the first admin
sees no apps until someone builds a plan by hand.

`isMaxApps()` defaults `app_plans[slug].max` to **1** when the key is missing, and `(int) null` is `0`
when it is present but null. Either way "unlimited" is not expressible today and needs a code change, not just data.

## Design decisions

### 1. Where the mode lives

- A `ServerSetting` called `tenancy_mode` (`single` or `multi`) is written by the installer.
  The setup screen gets an "Installation type" choice.
- `TENANCY_MODE` in `.env` can pre-seed it for headless installs. The value is read once
  by the installer and then stored in the DB, so the DB is the source of truth afterwards.
- A small `Tenancy` service and facade (`Tenancy::isSingle()`, `isMulti()`, `organization()`) follows the existing
  `Settings` facade pattern. The mode is also shared to Vue as `$page.props.tenancy.single`.
- The mode is fixed after install. The only way to change it is the `kumulicp:tenancy` artisan command,
  which refuses to switch to single unless exactly one non-test organization exists, it is the superaccount, and no shared
  apps are running. It asks for confirmation (`--force` skips it), clears the per-organization caches built for the old mode
  (`Tenancy::switchTo`) and tells queue workers to restart. There is no admin UI for it.
  Existing multi-tenant installs are **not** auto-converted.

### 2. "Unlimited plan" is computed, not stored

Two options:

| | Computed (recommended) | Stored |
|---|---|---|
| Idea | A `SingleTenantBasePlanService extends BasePlanService` answers "yes, enabled, unlimited" | Keep `Plan.app_plans` in sync with every `Application` and `AppPlan` |
| Drift risk | None | Needs sync hooks on app create/enable, plan create/archive, mode switch |
| Blast radius | One class plus a handful of gate lines | Many write paths |
| Apps with no plan | Handled by readiness (see 4) | Looks "disabled", can't show a warning |

`SubscriptionService::base()` and `add('base', ...)` return the single-tenant subclass when
`Tenancy::isSingle()` and the org is the superaccount. The `Plan` row stays, because `Gate::active` needs `$organization->plan`.

The subclass overrides:

- `enabledApps()`: every `Application` (not filtered by `app_plans`).
- `appEnabled()`, `appPlanEnabled()`: true.
- `appPlansList()` and `appPlans()`: all non-archived, non-hidden `AppPlan` rows for the app.
- `isMaxApps()`, `isMaxAppsBroken()`: false.
- `isMax()`: false for every entity, including app-level `AppInstancePlanService::isMax`, which falls back to `Subscription::base()->isMax()`.
- `allAvailable()`: just the one plan.

Gate and call-site fixes outside the subclass:

- `select-app-plan` reads `$base_plan->app_plans` directly. Switch it to `appPlansList()` / `appPlanEnabled()`.
- `ApplicationService::availablePlans()` goes through the base plan, so it needs no change.
- Anything else that touches `Plan->app_plans` directly (`updateAppInstancesFromBase`, admin plan pages) is
  multi-only and is not reachable in single mode (see 3).

### 3. Hide, don't delete

Add a `tenancy:multi` route middleware (sibling of `toggle:`) that 404s in single mode. Menus and Vue check `tenancy.single`.

| Surface | Single-mode behavior |
|---|---|
| Org menu: Plans, Organization (the `status == 'new'` onboarding items) | Gone |
| Org menu: **Subscription** group (`/subscription/*`, payment method, billing managers, invoices) | Hidden, routes 404 |
| Org menu: Sub-organizations | Hidden, `toggle:sub-organizations` forced off |
| `has-billing-account` gate | Always deny, `Billing` forced to "no driver", Stripe check skipped in `Setup::settings()` |
| `Account\Applications` deactivate: `Billing::periodEnds()` | Already falls back to `now()` with no billing |
| Admin menu: Services → Plans, Services → Shared apps | Hidden, routes 404 |
| Admin menu: Organizations | Gone. The organization hub (details, apps list, logs, tasks, domains) only repeats pages that already exist, so `/admin/organizations` and `/admin/organizations/{id}` redirect to the admin Overview and the hub's logs, tasks, domains and apps-list pages 404. What stays is the per-app admin pages under `/admin/organizations/{id}/apps/{app}`, reached from the Manage link on Apps. |
| Admin settings: Invoice, Registration (captcha) | Hidden |
| Public registration: `Auth::routes()` register, `public/org/{slug}/register`, "Sign up" link on login | Disabled. New people arrive via Users → Add, SSO or LDAP. |
| Org review step in Discover (suborg dropdown) | Never shown |
| Dashboard trial banner, plan limit alerts | Never shown |
| Onboarding stepper in `AppLayout.vue` (choose plan → activate an app → add users; step 0 links to `/subscription/options`) | Hidden. The Getting started checklist replaces it (see 6). |
| Notifications: new org, billing managers, invoices, trial expiry (`NotifyCpAdminOfNewOrganization`, `NotifyBillingManagers`, `InvoiceOrganization`) | Early return |
| Delete, deactivate or schedule deletion of the only org | Blocked everywhere (`Admin\Organizations@remove/deactivate/schedule_deletion/notify_deletion`, `DeleteOrganization`, `unsubscribe` gate). The scheduled-deletion UI and the admin "Change plan" modal on the org page are hidden. |
| Per-user "basic vs standard" user types | Already absent: the installer's plan has no `basic.name`, so everyone is `standard`. |
| Additional storage (`add-additional-storage`, `add-additional-app-storage`) | **Kept.** It is also how an admin raises a user's quota (for example in Nextcloud), so hiding it would remove real functionality, not just an upsell. |
| App plan pages (`/admin/apps/{app}/plans/{plan}`) | What organizations pay for (payment, trial and expiry, displayed features, prices and product IDs, users per price) is on a **Subscription** tab, which a single-organization install doesn't have (`AppPlan::tabs()`, and its routes 404). The limits are hidden too (max users, max additional storage, max domains) and always saved as unlimited. A new plan starts with 10 GB of base storage. Admin access, self-registration and domains are always on and hidden, and every feature of the app is set to optional so it is offered when the app is activated in Discover; the Features tab (and its bulk edit tab) is gone. `SingleModePlan::enforce()` does this wherever a plan is created or saved, and `upgrade` and `tenancy single` bring the plans that already exist along. The one organization's own plan is always the default organization plan too: the installer sets it, and `upgrade` and `tenancy single` make it so (`SingleModePlan::makeOrganizationPlanDefault()`). The feature prices on the Features tab and the bulk edit pages are hidden in single mode rather than moved. |

App-level plans (`AppPlan`, "pick Small or Large when installing") are **kept**. Only the *organization* plan goes away.
In single mode they are relabeled **Profiles** in the copy (decided).

### 4. App readiness (powers the Discover warnings)

New `ApplicationReadiness` service (`Application::readiness()`) returns an ordered checklist. Each item has
`key`, `ok`, `severity`, `message` and `action: {label, url}`. The URLs are existing admin routes.

| Check | Fails when | Link target |
|---|---|---|
| `version` | No `AppVersion` exists, or none is `active` (usually untested, see `AppVersion::canBeEnabled()` and the tests flow) | `/admin/apps/{slug}/versions?add=1` (the versions list, with the add version form open) when there is none, otherwise the newest version's page (`/admin/apps/{slug}/versions/{name}`) to test and enable it |
| `plan` | No non-archived `AppPlan` | `/admin/apps/{slug}/plans?add=1` (the plans list, with the add plan form open), plus a **"Create default plan"** button that runs the same logic as `Admin\Applications::store()` |
| `plan_configured` | The plan has never been edited: `updated_at` equals `created_at`. A plan almost always needs a change or two to work on a given server, and a freshly created one has identical timestamps (decided). This replaces separate features/servers checks. | `/admin/apps/{slug}/plans/{id}/edit`. Shared-app plans (`AppPlan::usesSharedApp()`) are skipped: they are configured on the shared app, which single mode hides. |
| `servers` | No default web server, and no plan names one of its own | `/admin/server/servers` |
| existing | `missing_parent_app`, primary domain | Existing behavior, still decided per organization in the `activate-app` gate |

**The saved status is the result of these checks, in every mode.** Nobody turns an app on or off by hand any more: the
enable and disable buttons and routes are gone. The `applications.enabled` column is now a cache of "is this app ready",
kept up to date by a `ReadinessObserver` on versions, plans and servers (a server change re-checks every app), plus an
hourly `SyncApplicationReadiness` that catches anything that changed without a model event. The admin app pages show
**Ready** or **Not ready** and list what is missing. This is why there is no "turned off" check in the table above: it
would depend on its own result. The `activate-app` gate still checks readiness live rather than trusting the cached value.
One consequence: an admin can no longer hide a ready app from new installs by switching it off. Archiving its plans or
deactivating its version does that.

New versions default to **don't send** for announcements (`AppVersion::$attributes`), and the announcement section is hidden on
the version edit page in single mode. Saving a version there leaves any stored announcement setting as it was.

`plan_configured` is only a **warning**: it never blocks installing. A plan can be saved without changing anything and still
be right. Saving the plan from its edit page is enough to clear it.
Caveat: any write to the plan row bumps `updated_at`, including programmatic ones (for example `AppPlanService` setting `is_default`).
Phase 4 must check which of those can touch a brand-new plan, and compare against the timestamp of the first user save if they do.
`AppPlan::publicSettings()` now pads missing components in memory without saving, so merely viewing a plan does not bump it.
The update-drift `DefinitionObserver` (`definition_changes`) skips edits nothing uses, so it can't stand in for this check.
The edit link can use `AppPlan::tabs()` to open the first tab that has something to configure.

**Where it shows**

- `Discover::index`: every app card gets a state badge (*Installed ×N*, *Ready*, *Needs setup · 2 issues*, *Disabled*).
  Admins see everything. Non-admins see only ready apps.
- `Discover::show`: a warning panel with the checklist and one button per failing item. Non-admins get
  "This app isn't available yet. Ask an administrator." The activate button is disabled until ready.
- `Gate::activate-app` gets a new deny code `app_not_ready` (blocking checks only; `plan_configured` just warns), and `Discover::plans/review/activate` re-check it
  server-side, so the UI is not the only guard.
- The same checklist feeds the admin app page header, so the fix flow and the status stay in one place.

### 5. One navigation instead of two

`HandleInertiaRequests::menu()` stops switching on `/admin` in single mode and builds one menu for admins:

```
Dashboard
Apps            (installed instances)
Discover        (catalog + readiness)  ← new top-level item; today it is only reachable from a button on the Apps page
Users
Groups
Settings        (organization, domains, email)
── Administration ─────────────  (admins only; section header)
Servers · Updates (with its pending badge) · Backups (only when `app-backups` is on) · Tasks · Logs · Security · Packages · System settings
```

- Non-admins never see the Administration section (gate stays `can:admin`). Built as `MenuService::unified()`.
- The menu is the same on every page, so `/admin/...` pages sit in the same sidebar and the longest-matching-url highlighting
  already covers them. `MenuAccordion` draws an item with `type: header` as a section heading (hidden when the sidebar is minimized).
- The menu is cached per admin or member (`unified_menu:{locale}:{admin|member}`), on top of the per-organization key `FastCache` already uses.
- Admin items that would read like an organization item are renamed: the admin Dashboard is **Overview** and the admin Apps is **App catalog**.
- Discover is a top-level item (single mode only; a multi-tenant install keeps reaching it from the Apps page).
- The Apps list gets an admin-only **Manage** link to the admin page of that instance (`/admin/organizations/{id}/apps/{app}`),
  and the admin app pages get a **View in Discover** link. Discover already linked to the admin app page.
- There is no Organization item and no organization page. `/admin/organizations` and `/admin/organizations/{id}` redirect to the
  Overview. The organization's name, address and contact are under Settings → Organization, its domains under Settings → Domains,
  and tasks and logs are the server-wide Tasks and Logs. The per-app admin pages (view, edit, helm values) stay where the Manage link
  already points, with their breadcrumb going back to Apps. The one-off backup and restore page of the organization is still routed
  (`/admin/organizations/{id}/backups`, behind `app-backups`) but nothing links to it yet. Open item: give it a home.

### 6. Installer

- `Setup::settings()`: skip the Stripe check in single mode. Add "Installation type" and an **Organization name** field
  (today it hardcodes `__('setup.first_org')`).
- `Setup::build()`: in single mode, save `tenancy_mode`, use the entered org name, create the same `superaccount`
  + unlimited `Plan` (with the domains and email options on; `SingleTenantBasePlanService` reports both as on whatever is stored) + admin user as today, and mark the org `active` with `step = 4` (already done) so nobody lands on the "new org" welcome flow.
- A **Getting started** card on the organization dashboard, for the admin only, until everything required is done
  (`App\Support\GettingStarted`): a server added, an app ready, a domain set (the system base domain counts), an app installed,
  and single sign-on as an optional suggestion. Each step links to where it is done. It replaces the multi-tenant `Welcome` page.
  Nobody is redirected to it: the dashboard is where an admin lands anyway.

### 7. More ways to make it feel single-tenant

- **Branding**: the navbar shows the organization's name instead of "Welcome to Control Panel". A logo is not done: there is
  no setting to hold one yet. The theme colors already exist in `Settings`.
- **Dashboard**: the admin **Overview** stays its own page, with the organization count and plan-subscriber widgets
  removed (they are meaningless with one organization), so what is left is the daily signals: failed tasks, security
  findings, apps with updates available. Folding them into the organization dashboard is a possible follow-up.
- **Profiles**: an app plan is called a **profile** in a single-organization install, since nobody subscribes to it. The
  words live in `resources/lang/{locale}/single.php` (PHP strings) and `resources/js/i18n/single/{locale}.json` (Vue strings),
  laid over the normal strings (`SingleOrganizationTerms`, `useSingleOrganizationTerms`). It covers the strings the
  app-plan, Discover and readiness pages use. Strings about organization plans are left alone, since those pages are hidden.
  A test checks that every override exists and keeps its placeholders.
- **Backups**: the per-org backup screens under Admin → Organizations become the main "Backups" page. They sit behind the `app-backups` toggle (off by default), so the item only shows when that is on.
- **Support**: left as it is. The help-desk modal emails the address in the `support_email` setting, so a single-organization
  install can point it at whoever should get the tickets.
- **Version-test organizations** stay hidden (`Organization::notTest()`), so test runs never show up as tenants.
- **README and docs**: the README has an "Installation mode" section. There is no changelog file to add an entry to.

## Phased delivery

Each phase ships independently and keeps multi-tenant behavior unchanged.

1. **Foundation.** `Tenancy` service, `tenancy_mode` setting, Inertia prop, installer choice, Pest helpers. *(done, #185)*
2. **Unlimited plan.** `SingleTenantBasePlanService`, gate fixes, unlimited semantics. Discover now lists apps for the superaccount. *(done, #185)*
3. **Hide multi-tenant surfaces.** `tenancy:multi` middleware, menu items, registration, billing, org delete guards. *(in progress)* Notification no-ops were left out on purpose: with no billing driver the billing notifications and the invoice job already do nothing, and a single-organization install creates no new organizations. Revisit if one turns out to fire.
4. **Readiness and Discover.** `ApplicationReadiness`, Discover badges, warning panel with deep links, "Create default plan", server-side guards, admin-only install. *(in progress)* Readiness only applies in single mode; multi-tenant Discover still follows the organization's plan. The top-level Discover menu item stays in phase 5.
5. **Unified navigation.** Single admin+org menu, section header, menu cache key, Manage and View-in-Discover links, `/admin/organizations` redirect. *(in progress)*
6. **Dashboard, Getting started, polish.** Overview trimmed, Getting started card, organization name in the navbar, profile wording. *(in progress)*
7. **Docs and upgrade.** README section, `artisan kumulicp:tenancy` command (the only way to change the mode) with its safety check. *(done)*

## Testing

Pest feature tests (the repo has `tests/Feature/{Admin,Subscription,Applications,Organization,Billing}`):

- Setup in both modes (`SetupRedirectTest` pattern): single mode skips Stripe, stores `tenancy_mode`, creates one active org.
- Plan service: single-mode base plan reports every app enabled and `isMaxApps()` false. Multi-mode results are unchanged (regression).
- Gates: `view-app`, `activate-app`, `select-app-plan` allow in single mode regardless of `app_plans`, and still deny correctly in multi mode.
- Route guards: `/subscription/*`, `/register`, `/admin/service/plans` return 404 in single mode and 200 in multi.
- Menu: admin and non-admin menus in both modes, and the cache doesn't leak across admins.
- Readiness: one test per failing check, asserting the deep-link URL is a registered route.
- Discover: admin vs non-admin visibility, activation refused server-side when not ready.
- Org delete guard: cannot remove, deactivate or unsubscribe the only org.

## Decisions

1. **Who installs apps:** admins only. In single mode `activate-app` (and deactivate) require the `admin` gate. Regular users only see apps they have access to.
2. **Mode switching:** fixed at install. Changeable only through the `kumulicp:tenancy` artisan command.
3. **Naming:** app-level "Plans" are called "Profiles" in single mode.
4. **Shared apps:** hidden in single mode.
5. **Readiness of a plan:** a plan whose `updated_at` equals `created_at` has never been edited, so Discover warns about it (see `plan_configured`).

## Risks

- Anything reading `Plan->app_plans` or `->settings` directly bypasses the computed subclass. A grep audit is needed in phase 2.
- `FastCache` is keyed by org slug only, so any new cached value that varies by admin status or mode needs that in its key (menu, readiness).
- Version-test and background actions look up the `superaccount` by type. Single mode must keep creating it with that type.
