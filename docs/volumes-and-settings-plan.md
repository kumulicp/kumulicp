# Plan: volumes, kept simple

Status: proposed. This replaces the first version of the plan. Slice 0 (the tests that pin what each
chart gives its volumes) is merged and is the safety net for everything here; nothing else is built on
`main`.

## What changed from the first plan, and why

The first plan kept every instance working while its settings were being moved, so it grew a layer to read
the old places (`LegacyVolumeKeys`), a map from each volume to each chart's Helm keys (`VolumeSpec::map`,
`blob`, `only_set`, `blank_claim`, `access_mode_as`), claim modes, a claim/discovered split and a
`workloads.<workload>.volumes.<volume>` nesting. All of that exists to avoid one thing: migrating the data.

This plan migrates the data once, up front, and then there is nothing to bridge:

- A profile declares its volumes in a `$volumes` array next to `$configurations`.
- The same volume name is used by the plan's settings, the instance's settings, the form and the chart.
- A chart spells its own Helm keys from the volume. No map, no blob, no legacy reader.

## The shape

### In the profile

```php
// NextcloudProfile, beside $configurations
protected $volumes = [
    'data' => [
        'label' => 'admin.volumes.data',
        'size' => 'quota',                  // follows the subscription's storage quota
        'claim' => true,                    // can be given a claim that exists; no other volume can
        'enabled' => false,                 // the defaults of the fields a plan or an instance can change
        'storage_class' => '',
        'access_mode' => 'ReadWriteOnce',
    ],
    'redis-master' => ['label' => 'admin.volumes.redis_master', 'optional' => true, 'size' => 8, 'enabled' => false, 'storage_class' => ''],
    'redis-replica' => ['label' => 'admin.volumes.redis_replica', 'optional' => true, 'size' => 8, 'enabled' => false, 'storage_class' => ''],
    'mariadb' => ['label' => 'admin.volumes.mariadb', 'optional' => true, 'size' => 8, 'enabled' => false, 'storage_class' => '', 'access_mode' => 'ReadWriteOnce'],
];
```

- `size` is `'quota'` for the volume that holds the customer's files, or a number of Gi for a volume with
  a size of its own.
- `optional` means the app can do without it: it is off until `enabled` is true.
- `claim => true` is only on the volume that holds the customer's files, which is the only one worth
  restoring under a name of its own. Redis's and MariaDB's are StatefulSets that make their own, so the move
  form offers them a new volume only.
- `AppProfile` has a default `$volumes` with one `data` volume sized by the quota, so every app has one,
  plugins included.

### In the settings

The same name and the same fields, in the plan's settings and in the instance's:

```
plan.settings.volumes.<name>.{enabled, size, storage_class, access_mode}
instance.settings.volumes.<name>.{enabled, size, storage_class, access_mode, claim}
```

A field resolves the way `configuration()` does: **the instance's, else the plan's, else the profile's.**
`claim` is the instance's alone: a claim is a fact about one instance's volume, never a default.
For a `quota` volume, the instance's `size` is the largest size it has been given: it only grows.

### In the chart

```php
$volumes = Volumes::for($this->app_instance);
$data = $volumes->get('data');
$redis_master = $volumes->get('redis-master');

'persistence' => [
    'enabled' => $data->enabled(),
    'size' => $data->size().'Gi',
    'storageClass' => $data->storageClass(),
    'accessMode' => $data->accessMode(),
    'existingClaim' => $data->claim(),
],
'redis' => ['master' => ['persistence' => [
    'enabled' => $redis_master->enabled(),
    'size' => $redis_master->size().'Gi',
    'storageClass' => $redis_master->storageClass(),
]]],
```

`Volumes::for($instance)` finds the profile through `Application::profileFor($instance)`, so an app on an
added catalog chart gets that chart's volumes. `size()` is the number of Gi the volume is made with: for a
`quota` volume it asks the subscription and keeps any growth. A chart given its release's storage (a shared
app's) passes it in.

Each chart writes the four or five keys itself. They differ between charts (`accessMode` or `accessModes`,
a list or a string, a claim that is `null` or `''`), and that is clearer in the chart than in a table
somewhere else. Where several charts really are the same shape, a small `persistence($volume)` helper on
`HelmChart` can return it; that is a convenience, not a framework.

The one place a path map stays is `HelmForgeChart`, which has no hand-written chart and writes to the keys
the catalog detected. That is where it already is.

### What is read where, and nowhere else

| What | Where |
|---|---|
| Which volumes an app has, their defaults, whether they take a claim | the profile's `$volumes` |
| What a plan gives a volume | `plan.settings.volumes.<name>` |
| What an instance has chosen for a volume | `instance.settings.volumes.<name>` |
| Reading and writing those | `Volumes` and `Volume`, and nothing else spells the paths |

## What goes away

- `persistence-*` entries in `$configurations` (Nextcloud, WordPress, CiviCRM), and the `redis` and
  `mariadb` blobs' persistence keys.
- `AppProfile::storageHandover()`, its five overrides and `StorageHandover`.
- `override.pvc.*`, `existing_claim` and `chart_storage` in instance settings.
- The claim a job finds on the cluster is no longer written to the settings (see "Decisions").
- Dead configuration found while reading: `persistence-existingClaim` (declared by Nextcloud, WordPress and
  CiviCRM, read by no chart), `persistence-numberOfReplicas` (declared by Nextcloud and CiviCRM, read by
  nothing) and CiviCRM's `redis` (its chart never reads it).
- Not built, from the first plan: the `workloads` level, claim modes, `LegacyVolumeKeys`, `VolumeSpec::map`,
  the blob reader, `only_set`, `Volume::on()` and the catalog detector recording several volumes.

## The migration

One data migration, and a backup of every chart's values to prove it changed nothing.

### What moves

Plan settings (`app_plans.settings`) and instance settings (`app_instances.settings`) both hold
`configurations.*`; the same keys move in both.

| From | To |
|---|---|
| `configurations.persistence-enabled` | `volumes.data.enabled` |
| `configurations.persistence-storageClass` | `volumes.data.storage_class` |
| `configurations.persistence-accessMode` (Nextcloud) or `persistence-accessModes` (WordPress, CiviCRM; a list or a string) | `volumes.data.access_mode` (the first mode) |
| `configurations.redis` `master.persistence.{enabled,size,storageClass}` | `volumes.redis-master.{enabled,size,storage_class}`, and out of the blob |
| `configurations.redis` `replica.persistence.*` | `volumes.redis-replica.*`, and out of the blob |
| `configurations.mariadb` `primary.persistence.*` (Nextcloud's has `accessMode`, and an `existingClaim` that is listed and dropped) | `volumes.mariadb.*`, and out of the blob |
| instance `existing_claim` (Nextcloud) | `volumes.data.claim` |
| instance `override.pvc.name` (WordPress, catalog) | `volumes.data.claim` |
| instance `override.pvc.name` (CiviCRM) | `volumes.data.claim` only when `override.pvc.override` is true; otherwise it was a name a job found, and is dropped |
| instance `chart_storage` | `volumes.data.size` |

Rules that keep it honest:

- **Only what differs is written.** Activation copied every persistent default into each instance's
  `configurations`, so most instance keys equal the plan's or the profile's. A value that equals what the
  instance would get anyway is not written, so it keeps following the plan.
- **Which chart's rules apply** is decided by the chart the instance runs (`profileFor()`, then its chart
  class), not by its application: an app with an added catalog chart has two layouts.
- **Sizes are whole Gi.** `8Gi` becomes 8. A size that is not (`500Mi`, `1.5Gi`) is rounded up and listed
  in the dry run.
- **Only one access mode is kept.** A WordPress list with several is cut to the first and listed.
- **Only `data` takes a claim.** A claim in a blob (Nextcloud's `mariadb` has an `existingClaim` key), in a
  plan or an instance, is listed and dropped. A plan never holds a claim.
- The migration **copies, it does not delete**. The old keys stay until a later migration removes them, so
  rolling the code back finds its settings as they were.
- Plugins' apps get the same treatment for `chart_storage` (it becomes `volumes.data.size`), since
  `appStorage()` is rewritten on the same store.

### Proof it changed nothing

Two checks, one by a machine and one by a person, both from the same files.

**A backup of every chart's values, taken before** (`backup:charts`, below), and again after. Each is a zip
of YAML files on the server's `backups` disk; the command prints where.

```
php artisan backup:charts                      # on the release BEFORE: the "before" archive
php artisan volumes:migrate --dry-run          # what would move, and every instance listed above
php artisan volumes:migrate
php artisan volumes:verify <before archive>    # renders every instance again and compares, file by file
php artisan backup:charts                      # on the release AFTER: the "after" archive
```

- **`volumes:verify` reads the before archive**, renders each instance's chart again the same way, and lists
  every file that differs. A difference is a stop. There is no separate snapshot command: the backup is the
  snapshot, so a person and the command look at the same thing.
- **The visual audit**: an admin takes the before archive from the server and compares its files with the app's
  Helm values page (`Admin\Organizations\Applications@helmValues`); after the release they compare the page
  with the same files. The page and the archive show the same render, so they should be identical.

#### Runbook

1. On the release **before**, run `php artisan backup:charts`. Keep the archive (and its name). It is the only
   record of what the apps were given, so do it before anything else, on the data the migration will run on.
2. Beforehand, on a copy of production with the new code, run `php artisan volumes:migrate --dry-run` and read
   what it prints: a claim that may have been found and not chosen (WordPress and catalog charts), a size that is
   not whole Gi, several access modes, a claim that can't be kept.
3. Release. `php artisan migrate` copies the settings (`2026_11_29_000000_copy_volume_settings`, which is
   `volumes:migrate`) and stamps the releases that were up to date, before anything renders a release. Run the
   migrations before the queue workers are restarted, as with any release. The command can be run again; it
   never writes over a value that is there, and what it printed is in the log.
4. `php artisan volumes:verify <archive> --ignore=...`, with the patterns below, and look at every difference
   that is left.
5. `php artisan backup:charts` again, and compare an app's file with its Helm values page.

These differences are meant, and are what `--ignore` is for:

| Difference | Pattern |
|---|---|
| Nextcloud's Redis volumes say their size (8Gi, the subchart's own default) where the configuration said nothing | `redis.*.persistence.size` |
| A claim kept in a MariaDB configuration is cleared: only the volume that holds the files takes a claim | `mariadb.primary.persistence.existingClaim` |
| CiviCRM told to use a claim with no name gets `''` where it got `null` | `persistence.existingClaim` (only for that case) |
| A WordPress list of several access modes is cut to the first | `persistence.accessModes` (only where the migration said so) |
| A generic instance's own item size is where its volume starts, and grows with the quota from there (it used to stay that size): only an instance whose quota is now larger than that size shows it | `persistence.persistentVolumeClaims.*.storage` (only those instances) |

`volumes:verify` does not count `null` and an empty text as different for a key that is on both sides: a class
or a claim that is either is not set, and Helm gives the release none. A key that is there on one side only is
still a difference. (A site's plan can store `persistence-storageClass` as `null` where the chart now says `''`;
Nextcloud's `persistence.existingClaim` is `''` where an instance had no claim setting and `null` where it had
the setting empty, and is `null` now.)

Anything else is a stop: a claim or a size that moved, a class that changed, or an app that is no longer rendered.

Both check the whole chain and not the migration's own idea of it. The Slice 0 tests do the same for the
shapes a test can build.

## Chart values backup (its own PR, to `main`, first)

`backup:charts` is built and merged **before** any of the volume work, so a "before" archive can be taken
from the release that is running now. It is a command and nothing more: no admin page, no schedule.

**The command**

- For every app instance that has a chart (not deactivated, and with a web server), render each chart and
  write it as YAML, masked through the existing `Redactor`. Each chart gives one file, `<chart>.yaml`: what
  `valuesWithAdditionalConfigs()` returns, which is what a release deploys (the chart's own values, and also the
  changes extensions make, the plan's extra configurations, the kumulicp labels and the version's image
  overrides).
- Write one zip to the private `backups` disk (`config('filesystems.app_backup')`), in `chart-values/`,
  named `chart-values-<date and time>.zip`, laid out `<organization slug>/<app instance name>/<file>`, and print
  its path. A `manifest.json` has when it was taken, the core version, and for each file the instance, app,
  version, chart and its sha256, plus any instance that could not be rendered and why (`SafeErrorMessage`). One
  that fails does not stop the others.
- Older archives are left where they are; they are small, and removing them is by hand.

**The values page shows that render**

Until now the page showed `values()`, which leaves out what is added for the release. It will show
`valuesWithAdditionalConfigs()`, the same render the archive holds, and only that: a second render would
add nothing a person needs, since it contains the first. The page and the command use one method on
`AppInstanceService` that returns each chart's name and its values, masked.

**Things it has to get right**

- **It must not change anything.** Charts write small bookkeeping settings when they are built
  (`override.chart.values.fullNameOverride`, the storage ratchet). `PlanValuesPreview` renders inside a
  transaction that is always rolled back for that reason; the shared method does the same, for each instance.
  The page does not today, so opening it can write; using the shared method fixes that as well.
- **Secrets stay masked**, by the same `Redactor` the page uses, so the files are safe to keep and to hand
  around. A test builds an instance with known passwords and checks none is in the archive. The cost is that a
  changed password is not seen by the audit; for volumes that does not matter.
- **The name.** `backup:charts` sits beside Spatie's `backup:run`, `backup:clean` and `backup:list`, which are
  scheduled in `routes/console.php` and back up the app itself. The command's description should say this one
  is a record of rendered values, not something to restore from.

**Tests**: the command (one archive, the layout, the labels and the plan's extra configurations in the file,
the manifest, a chart that fails and the others still written), that nothing in the database changed, that no
secret is in the archive, and the page (the labels and the plan's extra configurations shown, masked, and
nothing written by opening it).

## Build order

0. **`backup:charts`, and the values page showing what a release is given**, a separate PR to `main`, merged and
   released first, and run by hand on the release that is live before the migration release goes out.
1. **The store.** `AppProfile::$volumes` and its default, `Volumes`, `Volume` (`enabled()`, `size()`,
   `storageClass()`, `accessMode()`, `claim()`), `assign()` / `restore()` over `SettingsSnapshot`, and
   `VolumeRules`. No chart uses it yet.
2. **The migration and `volumes:migrate`, `volumes:verify`.** With tests for every row above, and for the chart a
   catalog app runs.
3. **The charts switch.** Nextcloud, WordPress, CiviCRM, the catalog chart and the job charts read
   `$volume->…()`; `appStorage()` is rewritten on the store; the profiles declare `$volumes` and lose their
   `persistence-*` configurations. **Slices 2 and 3 ship in one release**, since the code stops reading the
   old places in the same release that fills the new ones.
4. **Replace `StorageHandover`.** The move, `AwaitVolume`, `SwitchServer` and the form use `Volumes`
   (`VolumeHandover`): the one volume that takes a claim is given it, and an app with none, or several (the
   generic app with more than one item), can only start with a new volume. The old class and `storageHandover()` go.
5. **The forms.** A Volumes card on the plan page and a Volumes panel on the instance page, both built
   from the profile's `$volumes`, in place of `persistence-*` configurations and the JSON textarea for
   volumes.
6. **The generic chart.** Its volumes are a list the plan defines (`persistence-N-name`, `mountPath`, ...),
   which does not fit a profile's fixed `$volumes`. It keeps its array configurations for the list, reads each
   volume's claim, class, mode and size from `volumes.<item name>`, and has its own migration.
7. **The fingerprint.** `ReleaseAspect` includes the plan's and the instance's `volumes` (left out when there
   are none, and without the size of a volume that follows the quota, which the release writes back), so a
   changed claim, class or mode shows the app as out of date. `volumes:migrate` stamps each release that was up
   to date with the new fingerprint.
8. **Fixes from the review** (below, "Review"), before the stack is merged: R1 to R4.
9. **Claims that exist are grown** (R4): a release resizes a claim it was given when the volume should be bigger.
10. **Cleanup** (built, `2026_11_30_000000_remove_old_volume_settings`; released after the volumes release has run
    and been checked). It copies once more, deletes the old keys (a configuration the profile still lists is the
    app's and is kept, such as the generic app's `persistence-enabled`), re-stamps the releases that were up to
    date, and `ReleaseAspect` stops excluding `override.pvc`;
    and the generic plans' per-item configurations that are no longer read (R9).

**Where it is.** 0 is merged (#298). 1 to 7 are built and open as a stack, each PR based on the one before:
#299 (store), #300 (migration), #301 to #303 (charts), #304 (verify), #305 and #306 (forms), #307 (handover),
#308 (generic), #309 (fingerprint). They ship as one release. 8 to 10 are not built.

## Review

A review of the plan and of the stack (#299 to #309), once it was built, and what to change. **R1 to R4 should be
done before the stack is merged**; the rest can follow.

### Must fix

**R1. Copy the settings when the code is deployed, not by hand after it.** *Done: the copy is a migration.* Today the runbook has a window: from
the release until someone runs `volumes:migrate`, every chart renders without its claim, class and mode, and an
automatic rollout or any release in that window gives an app a new, empty volume. Instead, the copy runs in a
database migration (it is already idempotent, writes with the query builder and never overwrites), with the
re-stamp in the same migration, so `php artisan migrate` at deploy does both before anything renders.
`volumes:migrate --dry-run` stays, to be run on a copy of production with the new code beforehand, and the
command can still be run again. (The earlier note that a re-stamp in a database migration runs too early is only
true when the copy is not in the same migration.)

**R2. Saving a plan's configurations deletes its old volume keys.** *Done: both the plan's page and the bulk edit keep them.* `Configurations@update` replaces the plan's
`configurations` with what the form sent, which is only the configurations the profile still lists, so the
`persistence-*` keys are dropped the first time a plan is saved after the release. Before the copy has run that
loses them; after it, it takes away the rollback the migration promises ("it never deletes"). Until the cleanup
release, `update` keeps the stored keys the profile no longer lists (merge, not replace). R1 removes the first
case, not the second.

**R3. Opening the app edit page writes the instance's settings.** *Done: `size()` writes nothing; the charts call `grow()`.* `VolumesForm::fields()` calls `Volume::size()`,
which, for a volume that follows the quota, writes the larger size back (the ratchet) and saves the instance.
A page view must not change anything. Split `size()` (what the size is: the largest of what was given and the
quota, written nowhere) from a `grow()` that only the charts call when they render a release.

**R4. A claim that exists is never grown.** *Done: `ClaimGrowth`, before each release, on both drivers.* A chart given `existingClaim` makes no claim of its own, so the size
it is given is not used by anything: after a move to an existing claim, or a claim changed on the edit page, the
quota grows, `volumes.data.size` grows and the page says so, and the claim stays the size it was. The customer
pays for storage the app does not have. After a release, for each enabled volume with a claim: read the claim's
`status.capacity.storage`; when the volume should be bigger, patch `spec.resources.requests.storage` (never
smaller). This needs the class to allow expansion (`allowVolumeExpansion: true`), and some drivers grow the
filesystem only when the pod restarts; when it can't, say so on the app (not fail the release). The edit page
shows the claim's real size beside the size it should be.

### Should fix

**R5. "In use" is "enabled".** *Done: `made_at`, from the first release started with the volume on.* A volume that is turned off and on again is offered its settings again, though
its old claim can still be there with the old class (a StatefulSet's claims are kept when it is deleted, by
default) and would be used as it is. Record when a release first made the volume (`volumes.<name>.made_at`,
written when a release with it on succeeds) and lock on that, or ask the cluster whether the claim exists.

**R6. Changing the claim isn't checked.** *Done.* The edit page's *Change claim* saves any name. Check that the claim is
there and `Bound` in the app's namespace before saving, else the next release leaves the pod `Pending`; and say
that the app restarts on the new claim at its next release, which, now that the volumes are in the fingerprint,
may be an automatic one, as the app's update policy says.

**R7. The fingerprint counts an empty field.** *Done.* A volume whose claim was cleared (`claim: null`, as a move to a
new volume leaves it) has a different fingerprint from one that never had a claim. Leave out null fields.

**R8. `AppPlan::updateSetting()` writes a dotted name as one key** *(done: it writes a path)* (`'volumes.data.size'` is a key of its own, not
a path), and `Arr::get` finds that key first, so it would shadow what `PlanVolumes` writes as a path and never be
cleared. Nothing in `app/` writes a plan's volumes that way today; it is a trap. It should use `Arr::set`, as
`AppInstance::updateSetting()` does (check its other callers first).

**R9. The generic app's plan has no Volumes card** *(done: its items are the plan's volumes, and the plan can fix an item's size there; the item configurations that are no longer read are hidden)*, since its volumes are made per instance from the plan's
items. Make the plan's volumes from the plan's items (the migrator already resolves them: share it). Also, a
generic plan's extra items (`persistence-1-*` and on, in `additionalConfigs`) still have `size`, `accessMode`,
`storageClass` and `existingClaim` configurations, which are no longer read and show on the configurations
page; hide them now and delete them in the cleanup.

**R10. A generic instance's own item size now grows with the quota.** *Done: kept as it is, and listed in the runbook's meant differences.* Before, a size set on an instance stayed
that size. It never shrinks, so nothing breaks, but `volumes:verify` will show the size for an instance whose
quota is larger than the size it had. Add it to the runbook's meant differences, or keep an instance's own size
as a fixed one.

### Simpler

**R11.** *Done: `Volumes::forPlan()`.* `PlanVolumes::fields()` works out a volume's plan value and default itself, the way `Volume` does; make
`Volume` work from a plan alone (no instance) and use it, so there is one place that decides what a volume is.

**R12.** *Done.* `volumes:migrate` still counts and prints `skipped`, which is always 0 now that the generic app is
migrated.

**R13.** *Done, ahead of the cleanup: an app with no `data` volume is given the quota and keeps nothing.* `HelmChart::appStorage()` keeps the `chart_storage` ratchet for an app with no `data` volume. Every
profile has one by default; only a profile that removes it (the generic app, a catalog chart with no volume) can
get there, and neither calls it. Remove it in the cleanup.

### How it is merged

**R14.** Eleven PRs that only work together. Merge them, in order, into one branch (`volumes/release`) and
let CI run the whole suite there: many tests could not be run while building this (the update drift and rollout
tests, `ChartIdentityTest`, `NextcloudEnvVarsTest` need LDAP), and one move test ("stops the app, waits for its
volume, installs it on the new server") fails before and after. Then merge that one branch to `main`.

### A second pass: proposed, not built

These are recommendations for before the stack is released. Nothing here is in a PR. (The branch
`volumes/deploy-checks` has a first try at R15 to R19, with no PR; it can be used or deleted.)

**R15. The copy migration should ask for the archive, not take one.** `backup:charts` can't move into the
migration: a migration runs the new code, which would render every app with no claim, class or mode (nothing is
copied yet), and `volumes:verify` against that would pass. The archive has to be taken by the release before.
What the migration can do is stop, changing nothing, when there are apps and no archive, with a message that
says to run `backup:charts` on the release before (and an environment switch to go without one). Its weak spot:
it can't tell an archive taken by the old code from one taken by the new code before `migrate` ran; the
manifest's core version helps only if releases change it.

**R16. Log whether the apps render as they did.** After the copy, run `volumes:verify` against the newest
archive and write the result to the log. Not a gate: the meant differences (the runbook's table) differ by site,
and a migration that fails halfway through a deploy holds up the ones behind it. The sign-off stays the manual
`volumes:verify --ignore=...` and a second `backup:charts`.

**R17. The cleanup should not delete without a second archive.** Refuse unless the copy ran without a failure
and there are two archives (one from before the release, one from after it). The deletion can't be undone; the
archives are the only record of what the old keys held.

**R18. `volumes:migrate` should carry on past an app it can't read.** Today it runs every plan and instance in
one loop, so an app whose application or profile is gone throws and the command stops, and, as a migration, so
does the deploy. `plan_id` is nullable, and the "fix phpstan" commit on `main` made `$instance->plan->settings`
non-nullsafe, so one instance with no plan does the same. Each plan and instance should be tried on its own, the
failures said at the end, and the exit code non-zero. The copy migration logs it and goes on; the cleanup
refuses to run after it.

**R19. Shared children and externally managed apps have no volumes to show.** *Done: `VolumesForm::available()`.* The edit page's Volumes card is
given to every app. A shared app's child is deployed by the release of the app it lives in, and an externally
managed app is not deployed at all, so there is nothing to set, and the endpoints should refuse too.

**R20. Things only a real cluster can show.** Nothing in the claim work has run against one:
- That the service account the releases use (`kumulicp-deployer`) may `get` and `patch` PersistentVolumeClaims in
  an organization's namespace. If it may not, `ClaimGrowth` records a problem on every release and the claim is
  never grown.
- That patching a bound claim's `requests.storage` grows it while the app runs, on the StorageClass the servers
  use (Longhorn through Rancher), and whether the filesystem needs a restart.
- That the Rancher driver's `api()` reaches the cluster the way the Kubernetes driver's does.
- That *Change claim*'s lookup (`ClaimGrowth::find()`) answers within a web request on a slow cluster.

**R21. Smaller.**
- `made_at` is written when a release is accepted, not when it succeeds, so a release that fails still locks
  the volume. That errs toward locking. Writing it on success needs the completion step of each release path.
- `claim_problem` is stored as text in the language of the process that wrote it.
- Only English and Spanish strings were added.
- An archive can't be checked against the instances that were deactivated or have no web server when it was
  taken (they aren't in it).

**State of CI.** The whole suite is green on #314, #316, #317 and #318 (including the tests that need LDAP, which
could not be run while building them), as is phpstan. The stack was merged in pieces, so the suite has not run on
all of it at once as R14 suggested; it has now run on the tip of each stack of PRs.

## Decisions I made, which you can overrule

- **A flat `volumes.<name>`**, not `workloads.<workload>.volumes.<name>`. Per-workload resources or replicas
  are not planned; if they are, they get their own key then.
- **No `discovered` claim.** A job that needs the claim uses the chosen one, else asks the cluster, and does
  not write what it finds. That removes a write from a release and the fingerprint exception for it, and means
  a name found on the cluster can never be given back to the chart as a claim that exists. It costs a cluster
  call per job. (The lookup still takes the first claim the release has, whichever workload it is for; a
  proper fix needs each chart's own claim name.)
- **One access mode, a string**, in the settings; the chart makes a list where its chart takes one.
- **Only the `data` volume takes a claim.** Redis's and MariaDB's are StatefulSets, and restoring a claim
  for them does not matter, so none is offered or kept.
- **A plan never holds a claim.** A claim is one instance's volume.
- **Catalog charts have one volume** (`data`), from what the detector found for the primary. Several
  detected volumes would each need a path in `HelmForgeChart`; not planned unless a catalog chart needs it.
- **No fallback to the old keys.** The migration and `volumes:verify` are run against a copy of production
  data before the release, which is acceptable here.
- **The generic chart goes last**, because its volume list is plan data.

## The quirks Slice 0 pins, and what each does here

Each stays, or changes on purpose in the slice that changes it, naming the test.

- Nextcloud gives the chart `existingClaim => null`, WordPress and CiviCRM `''`. Kept, as a line in each chart.
- CiviCRM stores one access mode as a string and its chart wraps it in a list; WordPress stores a list.
  Becomes one string in the settings, wrapped by each chart that needs a list.
- The catalog chart is given only what it has a key for, and never an access mode. Kept, in `HelmForgeChart`.
- A claim a job found is no longer given to the next release (changed on purpose, with the `discovered` decision).

## Out of scope

Resources, ingress, image and replicas are the same shape (a profile array, plan and instance settings by
the same name, a chart that spells its keys) and can follow once this works. A volume backup driver,
volume expansion beyond the quota's growth, moving an instance to a plan on another chart (a separate plan),
and an organization-facing settings page.

## Open questions

None at the moment.
