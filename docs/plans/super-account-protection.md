# Plan: Protect the super account

Status: proposed. Nothing here is built. It comes from reading the code, so items marked "confirm" need a quick check before work starts.

Goal: the super account (`Organization` with `type = 'superaccount'`, made by the installer) is what background actions, notifications, billing and the admin app domain look up with `where('type', 'superaccount')->first()`. If it is deleted, deactivated, retyped or duplicated, those lookups return nothing or the wrong organization, and the install loses its administrators. So:

- it can't be deleted,
- it can't change to another type (and nothing else can become one),
- there is only ever one,
- and the ways it can be switched off are closed too.

## What exists today

- `delete-organization` gate (`AuthServiceProvider.php:74`) refuses the super account only in **single** mode (`Tenancy::isSingleOrganization`). In multi mode it can be deleted once deactivated.
- Nothing else checks. The gate guards only `Admin\Organizations@destroy`.
- `Admin\Organizations@schedule_deletion` has **no gate**. It deactivates the organization and sets a date, and the nightly `ScheduledOrganizationDeletionCheck` then runs `DeleteOrganization` with no check of its own.
- Deactivation is unguarded on every path: `Admin\Organizations@deactivate`, `schedule_deletion`, `StripeWebhookController:95` and `ExpiredSubscriptionsCheck`. A deactivated super account stops its apps and locks out its admins.
- `type` is a plain column. No form can set `superaccount` today (the registration and suborganization validators leave it out), but nothing in the model stops it. `Plans` allows `org_type = superaccount`, which is fine.
- Nothing stops a second `superaccount` row. The lookups use `->first()`, so a second one would be picked up or ignored by chance.

## Changes

One rule, written once and enforced at the model so no entry point can forget it, with the entry points also refusing early so people get a clear message.

1. **`Organization::isSuperaccount()`** (`type === 'superaccount'`). Use it in `TenancyService::isSingleOrganization` too.
2. **Model guards** in `Organization::booted()`:
   - `deleting`: refuse for the super account.
   - `updating`: refuse a change to `type` when the original or the new value is `superaccount`.
   - `creating`: refuse a `superaccount` when one already exists. This is the "only 1" rule.
   - Refusals throw a `DomainException` with a plain message.
   - The installer's rollback in `Setup.php:167` deletes a super account it just made. Give that path an explicit escape (for example `Organization::withoutSuperaccountGuards(fn () => ...)`) so a failed install can still clean up.
3. **Gate and controllers.**
   - Make `delete-organization` deny the super account in both modes, with a message.
   - Add the same check to `schedule_deletion`, which has no gate today.
   - Add a `deactivate-organization` gate and use it in `Admin\Organizations@deactivate`.
   - Hide the delete, schedule-deletion and deactivate buttons on the admin organization page for the super account (the page already gets props from `show()`).
4. **Background paths.** `DeleteOrganization::run` and `DeactivateOrganization::run` return early without acting for the super account. The nightly sweep skips it and clears a stale `deletion_scheduled_at`. `ExpiredSubscriptionsCheck` and the Stripe webhook skip it too, so a lapsed or cancelled subscription never switches off the account running the control panel.
5. **Database backstop for "only 1"** (optional). A nullable generated column that is `1` when `type = 'superaccount'` and `NULL` otherwise, with a unique index, stops a second row even from raw SQL or a race between two installs. Check the database drivers in use first; if it is awkward, the model guard is enough.

## Also worth covering

- **Keep an administrator in the super account** (confirm). `delete-user` already blocks deleting yourself, so one admin always survives deletion. Check that nobody can demote the last control-panel admin through the access-type change, and if they can, block it.
- **Plan in use.** Confirm a plan can't be deleted while the super account is on it, and that archiving it leaves the account working.
- **Switching tenancy mode.** `whySingleIsNotPossible` already requires the one organization to be the super account. Keep that as is; it fits the new rule.
- **`Organization::first()` lookups.** Once there is exactly one, replace the 20-odd `Organization::where('type', 'superaccount')->first()` calls with `Tenancy::organization()`. Not needed for the protection, so a separate cleanup.

## Tests

Pest feature tests alongside `tests/Feature/Admin/Organizations/ScheduleDeletionTest.php`:

- delete, schedule deletion and deactivate on the super account are refused in both single and multi mode, and the page doesn't show the buttons;
- the sweep, `DeleteOrganization` and `DeactivateOrganization` leave it alone, and the sweep clears a stale scheduled date;
- changing `type` to or from `superaccount` throws, and other type changes still work;
- creating a second super account throws; creating other organizations is unaffected;
- the installer rollback still deletes the half-made account;
- a lapsed subscription and the Stripe cancel webhook leave it active.

## Order

1 and 2 first (the model rule and its tests), then 3 and 4 (so refusals read well and nothing is silently skipped), then 5 and the "also worth covering" items.
