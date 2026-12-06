# Test Reduction Plan

Goal: cut the suite from ~1,780 tests to roughly **700–900** without losing real coverage. Keep the tests that guard behavior and contracts. Drop the ones that pin down wording, internals, or a single past bug in a way another test already covers.

## Where we are

| Area | `it()/test()` definitions | Notes |
|---|---|---|
| Feature | ~1,950 | Most of the weight. 77 files in `Feature/Applications` alone |
| Unit | ~430 | Kubernetes, Security parsers, VersionUpdates, Rancher |
| Browser | ~53 | Small already |
| API | ~10 | |

(The raw `it(` count includes some nested or helper matches. The ~1,780 that actually run is the number we're working from.)

What the sampling shows:

- **One test per bug fix.** Files like `SelfRegistrationTest` (59), `AppInstanceAvailabilityTest` (46), `VersionImagesTest` (36) and `PlansTest` (37) read like a changelog. Each review finding added a test ("... (finding 7)"), and many of those tests set up the same scenario to check a slightly different detail.
- **Splitting edge cases.** "does X", "does not do X when Y", "does not do X when Z" and "does X whatever W" are separate tests that could be one test with a dataset or one test with several assertions.
- **Datasets that double the runs.** 64 tests use `account_manager_drivers`. 31 of them call `skipUnlessDriver('ldap')`, so half of their runs are reported skips that do nothing. `plan_types`, `priced_plans`, `registrar_drivers` and `sso_drivers` also multiply runs.
- **About 138 "renders/shows the page" tests**, often next to an action test on the same page that already proves the page renders.
- **About 88 validation tests**, frequently one per field or rule.
- **Tests of plumbing:** "is scheduled once a day", "is wired into the package", migration and backfill tests for migrations that have already run in production, and copy or notification-text assertions.

## The rules

Every test must earn its place under these rules. Where two tests both pass the rules, keep the one that covers more.

### R1. Test behavior through the narrowest public seam, once
A behavior is tested at **one** level: Unit for pure logic, Feature for an HTTP flow or service orchestration, Browser for the UI wiring only. If a Feature test already drives a code path end to end, drop the Unit test that checks the same outcome, unless the unit has many branches (see R4).

### R2. One test per scenario, not per assertion
When several tests share the same arrange and act steps and differ only in what they assert, merge them into one test with several assertions. Name the merged test after the scenario ("creates the user from a verified link"), not after each detail.

### R3. Variations become datasets, or go
Tests that differ only in input ("missing or malformed", "expired or unknown", each currency, each status) become **one test with a dataset**. Then trim the dataset to its **equivalence classes**: one valid case, one case per *distinct* failure branch, and boundaries only where an off-by-one is plausible. Don't enumerate cases that run the same code path.

### R4. Unit tests are for logic with real branching
Keep Unit tests for parsers, calculators, state machines, diffing and drift detection, and version comparison: anything with combinatorial inputs. One test per branch. Remove Unit tests for getters, simple accessors, constructors, or code that just delegates.

### R5. Bug-fix tests merge into the scenario they belong to
A regression test stays **only if** no remaining test would fail when the bug comes back. Usually the fix can be one more assertion in an existing scenario test. Remove "(finding N)" and similar provenance from test names: that belongs in git history.

### R6. Validation: one dataset per form request
Each FormRequest or validated endpoint gets **one happy-path test** plus **one rejection test with a dataset** that has one row per rule *we wrote* (custom rules, conditional `required_if`, cross-field checks). Don't test framework rules row by row (`required`, `string`, `max:255`, `numeric`) unless the rule is conditional or business-critical, like a money amount.

### R7. Page renders are covered by the action test
Don't write a standalone "renders the page" test when another test on that page does a GET and asserts props. Keep one render test per page **only** when it asserts Inertia props that drive real behavior: computed lists, permissions flags, defaults. Never assert breadcrumbs, labels or copy unless they're computed with logic.

### R8. Authorization: only where a Gate or policy decides
This follows the existing skill rule: one admin-guard test for all admin routes, and gate or policy tests only for the conditions inside the gate. Don't add per-route 403 tests.

### R9. Driver and type datasets only where behavior differs
- Use `->with('account_manager_drivers')` only when the test passes on **both** drivers and the drivers take different code paths. A test that starts with `skipUnlessDriver('ldap', $driver)` drops the dataset and is marked LDAP-only (for example, a `requiresLdap()` helper or a group in the LDAP suite), so it doesn't produce 31 skips.
- `plan_types`, `priced_plans`, `registrar_drivers`, `sso_drivers` and `server_manager_drivers` are for **contract tests** (one shared test file per driver interface). Feature tests elsewhere use the default or fake driver.

### R10. Don't test the framework, config, or plumbing
Remove tests whose only assertions are that:
- a command is in the schedule, a listener is registered, a binding resolves, or something "is wired". One smoke test that boots the scheduler and container covers all of these.
- a migration that has already shipped transforms data. Keep a migration test only while that migration hasn't been deployed. After the release, delete it. (`tests/Feature/Migrations/*` and the backfill tests are candidates now.)
- Laravel, Eloquent or package features behave as documented: casts, `hashed`, relationships with no custom logic, notification channels.

### R11. Notifications and mail: recipients and key data, not copy
For each notification, one test asserts *who* gets it and *when*, plus the one or two data points that matter (a link, an amount). Don't assert phrasing, subject lines or rendered markdown.

### R12. Browser tests are happy-path journeys only
This is already the skill rule. Each user journey gets one chained test. No validation tests, no permission tests and no edge cases in Browser tests.

### R13. A test that can't fail usefully goes
Delete tests with a mocked-away subject, tests that only assert a mock was called with what the test just set up, and tests that duplicate a test in another file. Search for the same scenario across `Feature/Applications`, `Feature/Admin` and `Feature/Tenancy` in particular.

### What we keep no matter what
- Money: billing, pricing, proration, and Stripe webhook handling.
- Security: token hashing, tenant isolation (`Tenancy/MultiTenantSurfacesTest`), auth, rate limits, captcha, and the Security parsers.
- Data-destroying paths: deletes, moves, volume migrations, pruning.
- State machines (`Services/Task*`, `StepRunner`): one test per transition, in a dataset.
- Driver contract tests (R9).

## Process

Work through the suite one directory per PR so each diff is reviewable.

1. **Get a baseline.** Run the full suite with coverage (`--coverage-clover` or `--coverage --min=...`) and save line and branch coverage for each `app/` directory. Record the test count and wall time.
2. **Triage each file.** For each file, tag every test **keep / merge→X / dataset / delete(Rn)** with the rule number. Order by size: `Feature/Applications` → `Organization` → `Subscription` → `Services` → `Admin` → `Tenancy` → `Unit` → everything else.
3. **Rewrite.** Do the merges and dataset conversions first, then the deletions.
4. **Check the change.** Rerun coverage for the affected `app/` directories. **Line coverage may not drop more than ~1 point for any directory**, and any line that loses its only covering test needs a reason. As an optional stronger check on money and security code, run a mutation test (`pest --mutate`) on those classes before and after.
5. **Record the rules.** Put R1–R13 in `.claude/skills/test-development/SKILL.md` so new tests follow them and the suite doesn't grow back.

### Suggested order and targets

| PR | Scope | Now (approx.) | Target |
|---|---|---|---|
| 1 | Driver datasets (R9) and shipped-migration tests (R10) across the suite | ~100 runs | –60 |
| 2 | `Feature/Applications` (77 files) | ~700 | ~300 |
| 3 | `Feature/Organization` + `Subscription` + `AccountManager` | ~250 | ~110 |
| 4 | `Feature/Services` + `Tenancy` + `Admin` | ~250 | ~120 |
| 5 | `Feature/Tickets`, `Email`, `Domains`, `Billing`, `Catalog`, remaining | ~200 | ~100 |
| 6 | `Unit/*` (R1/R4 overlap with Feature) | ~430 | ~200 |
| 7 | Update the skill rules and add a CI check that fails if coverage drops | n/a | n/a |

### Example: `SelfRegistrationTest` (59 → ~15)
- "closed on every step / no apps / single-org mode / only counts opted-in" → one test with a dataset of closed states, plus one test for the open state.
- The 7 tests on token storage and hashing → 2 tests: the stored value is a hash, and the emailed link opens the registration it was made for. The backfill test goes (R10).
- The 6 rate-limit and enumeration tests → 1 dataset ("same response whether or not the address has an account") + 1 limit test with case-folding and non-counting rows.
- The 4 captcha tests → 1 dataset test (none configured / success / missing / failed).
- The 3 CSP tests → 1 test.
- The 4 account-creation failure tests → 1 test ("rolls back and leaves the link usable").
- The 3 prune tests + "is scheduled" → 1 prune test with a dataset; the schedule test goes (R10).

## Progress

### PR 1: driver datasets and shipped migrations (done)
- **R9:** 29 LDAP-only tests in `Feature/AccountManager` no longer take `account_manager_drivers` and call `setupAccountManagerDriver('ldap')` themselves. This removes 38 runs that only ever skipped. Coverage is unchanged. The skill and the `tests/Pest.php` notes now describe this pattern.
- **R10:** Removed 13 tests that check data migrations already in 0.6.1: `tests/Feature/Migrations/*` (8), `Catalog/ApplicationSourceMigrationTest` (1), and the backfill tests in `ApplicationSourceTest`, `VersionImagesTest` (2) and `SelfRegistrationTest`. The `volumes:migrate` command test stays, because operators can still run that command.
- Net: 51 fewer runs.

Note: the counts in "Where we are" only include Pest `it()/test()`. Some older files use PHPUnit-style `function test_*` methods, and those count too.
