# Volume sizing by what is used, not by what the plan allows

Status: phases 1 to 4 are built and open as a stack (below). Phase 0, which needs a real cluster, is not done. Builds on the volumes stack (#314 to #318), #330, and the instance-settings slices, all merged.

## As built

| Phase | PR | What |
|---|---|---|
| 1. Measure | kumulicp/kumulicp#382 | `CheckVolumeUsage` (every 15 minutes), `VolumeUsage`, `VolumeClaims`; `used_gi` and `measured_at` on the volume and the admin card; RBAC sample |
| 2. Grow by usage | kumulicp/kumulicp#383 | `VolumeSizing`, `config/volumes.php`, `AppStorageService::guaranteedStorage()`, `ClaimGrowth::resize()`; the job grows a claim that is filling up |
| 3. Decouple from the ceiling | kumulicp/kumulicp#384 | `Volume::sizing()`, `Volume::sizedByUsage()`; a new volume is made with what the app is guaranteed; no `expand_storage` for such an app; fallback for a volume that can't be measured. Also: the admin card's notices (`usage_problem`, `pending_size`), the `sizing` choice on the set-up and plan modals, and `VolumeSizes` (below) |
| 4a. Alerts and the server page | `volume-sizing/4-alerts` | `growth_problem` (`at_ceiling`, `refused`) on the card, the `VolumeGrowthStuck` notification to the control panel admins, the sizing of an in-use volume, `volume_sizing` select and the volumes that need attention on the server page |
| 4b. Retire `expand_storage` | `volume-sizing/5-retire-expand-storage` | The flag and its replica count are gone; the stored quota is refreshed before a release and an upgrade; a migration removes the flag |

Where the code differs from what is written below:

- **Initial size** is `min(quota, max(guaranteed, volumes.initial_gi))`, with `initial_gi` 10 Gi, so a small plan is not made with a claim too small to start on.
- **The switch** is `volume_sizing` on the server (a select on its edit page, kept with its settings), `volumes.<name>.sizing` on a plan or an instance (a select on the plan's volume modal, on the set-up modal, and, for a volume that is in use, a "Change sizing" action), or `VOLUMES_SIZING`. The default is `quota`. It is per server, not per storage class.
- **An unmeasurable storage class** is handled per volume, not per class: a volume sized by usage that has run for `volumes.unmeasured_after_minutes` (2 h) with no reading is given the ceiling, and says so. The server page lists it, with the other volumes that need attention.
- **The job grows any volume that follows the quota** that it can measure, whatever its sizing: a volume sized by the quota whose claim is behind the ceiling is also grown while it is low on space. Sizing by usage is what makes a new volume start small.
- **A stale quota.** What a release sizes a volume by is the stored `storage_quota`, which only an upgrade used to refresh. A release (and an upgrade) now refreshes it first, and `VolumeSizes` notes a release as out of date (`UpdateDrift::invalidate()`) when a volume sized by the quota is behind the subscription. It is looked at when apps are scanned for drift, when an organization's users are created, deleted or have their permissions changed, and when its subscription is updated. The size is not part of the release fingerprint, so a grow by the job is not drift.
- **Old volumes** (`made_at` set, no size of their own) stay sized by the quota, even on a server moved to `usage`: asking for less than the claim has fails its release.
- **The size is written before the claim is patched**, and put back if the cluster refuses, so that a release in between is never asked to make a claim smaller.
- **Notifications:** the control panel admins are notified once when a volume that is low on space is as big as the subscription allows, or the cluster would not grow its claim. The organization is not notified at 90% of the ceiling (not built).
- **`expand_storage`** is retired: nothing sets it, `HelmChart::replicaCount()` does not read it, and a migration removes it (the apps it had stopped are out of date for a release, which starts them). An upgrade task that still finds it set starts the app. A storage class that can only expand while the volume is not in use is handled by an admin's "Resize offline" (`ApplicationVolumeResize`, kumulicp/kumulicp#404): offered on the card when a grow was refused, it stops the app (`stopped_for_resize`), asks for the claim's size and waits for the cluster, and starts the app again, whichever step fails. A class that does not allow expansion at all still shows the refused grow.
- **Not built:** the `templated` StatefulSet case (none of the volumes that follow the quota are), and the organization's notice.
- **Phase 0 is still to do** before a server is moved: that the deployer may read `nodes/proxy` and patch claims, and that Longhorn grows a bound claim while it is in use.

## The problem

A volume that follows the quota (`'size' => 'quota'` in a profile, which is `data` for most apps) is sized to the
full storage the subscription allows:

- `Volume::size()` is `max(1, own size, quota)`.
- The quota is `AppStorageService::totalAppStorage()`: base storage, plus additional storage, plus per-user
  storage, plus (with #330) the storage of the children that live in the volume.
- `Volume::grow()` writes that size back to `volumes.<name>.size` whenever a chart renders a release, so it only
  ever goes up.
- When the quota rises, `ApplicationUpgrade` sets `expand_storage`. `HelmChart::replicaCount()` then returns
  **0 replicas** until `complete()` clears the flag five minutes later. **Every quota increase takes the app offline
  for about five minutes,** even when the volume is nearly empty.

The result: an app on a 1 TB plan gets a 1 TB claim from its first install, even with 50 GB stored. That claim can
never be made smaller.

What that costs:

- **Cloud block storage** bills the size asked for, not the size used.
- **Longhorn** schedules against the sizes asked for, up to its over-provisioning percentage (100% by default).
  Empty 1 TB claims use up a node's capacity to schedule other claims, even though the space is thin-provisioned.
- **Downtime** on every plan upgrade.

## The idea

Track four numbers separately for each volume that follows the quota:

| Number | What it means | Where it comes from |
|---|---|---|
| **Guaranteed** | The base storage of the app's own plan. It is always provisioned, up front. | `Subscription::app_instance($app)->setting('base.storage')`, new `AppStorageService::guaranteedStorage()` |
| **Ceiling** (the quota) | Guaranteed, plus everything additional: additional storage, per-user storage, and the storage of the children in the volume (#330). The claim may grow to this and never past it. | `storage_quota` / `calculateTotalAppStorage()`, unchanged |
| **Provisioned size** | What the claim asks Kubernetes for | `volumes.<name>.size`: the existing "only grows" field, now written by the sizing job and not by every render |
| **Used** | What the filesystem holds now | Measured: `volumes.<name>.used_gi`, `volumes.<name>.measured_at` |

So the guaranteed amount is reserved. Everything above it is grown into as it is used.

**The rule.** Kubernetes can't shrink a claim, so a claim is never asked to get smaller.

```
floor            = min(guaranteed, ceiling)                       # provisioned at install and whenever base rises
headroom         = max(min_free_gi, headroom_ratio × provisioned)
grow when        provisioned − used < headroom                     # usage has eaten into the headroom
grow to          min(ceiling, round_up(used + 2 × headroom, step_gi))
target           = max(provisioned, floor, grow-to)                # never smaller than now
```

Defaults go in a new `config/volumes.php`, and Phase 1 data tunes them:

- `min_free_gi = 5`
- `headroom_ratio = 0.15`
- `step_gi = 5`

Examples:

- **Base 50 GB, 1 TB ceiling (extra users and an additional-storage pack), 50 GB used.** The claim is about 70 Gi:
  the 50 Gi floor, then grown once usage ate into the headroom. It reaches 1 TB only when the data does.
- **Base 50 GB, 10 GB used.** The claim is 50 Gi. The guaranteed amount is always there.
- **Plan upgraded from base 50 to base 200.** The floor rises, so the next check (or the upgrade itself) grows the
  claim to 200 Gi online, with no downtime.
- **Additional storage bought (+500 GB).** Only the ceiling rises. Nothing is provisioned until usage needs it.
- **Children (a shared app's child, an addon).** They have no volume of their own (#330). Their storage raises the
  parent's ceiling, never its floor. Their data is already in the parent's measured usage.

Volumes with a fixed size (from the profile, the plan or the instance) are not affected. That includes the
generic app's items whose size the plan fixes (#317), and the secondary volumes (`mariadb`, `redis-*`).

## Apps that don't enforce a quota themselves (the risk, in detail)

### What actually changes

Today the claim is the whole quota. That does two jobs:

1. **The app never runs out of disk before it runs out of quota.** There is always room for the full entitlement.
2. **For apps with no quota of their own, the claim *is* the quota.** Customers can store exactly what they pay
   for, and the disk filling up is how the limit is enforced.

Under this plan, job 2 is unchanged. The claim can grow to the ceiling and no further, so at the ceiling the disk
filling up is still the limit, as today.

Job 1 is what changes, and **it changes for every app, not only the ones without in-app quotas.** Nextcloud's user
and group-folder quotas stop one user going past their share. They don't stop the volume filling up when it is
smaller than the sum of those quotas. So the real question is not "which apps enforce a quota" but **"can an app
write more than its free headroom before the claim is grown?"**

### How big the window is

- **Below the guaranteed amount there is no window.** The base storage is always provisioned in full, so an app
  that stays within its base never sees this. Most small plans live entirely here.
- **Above the guaranteed amount**, an app runs out of disk only if, within one check interval plus the time a
  resize takes, it writes more than the headroom: `max(5 Gi, 15% of the claim)`.

| Claim | Headroom | Must write, in about 15 minutes, to fill it |
|---|---|---|
| 60 Gi | 9 Gi | more than 9 Gi |
| 200 Gi | 30 Gi | more than 30 Gi |
| 600 Gi | 90 Gi | more than 90 Gi |

The resize itself is quick when Longhorn grows a bound claim online. Phase 0 confirms that.

### What running out looks like, per app

The database is not on the `data` volume. It is on a database server, or on the separate, fixed-size `mariadb`
volume, so a full `data` volume doesn't corrupt the database. The data volume itself:

| App | Has its own quota? | When `data` is full |
|---|---|---|
| Nextcloud | Yes (users, group folders) | Uploads fail with "insufficient storage". Previews and app data can't be written. Logs on the same volume stop. |
| WordPress | No | Media uploads fail. Plugin, theme and core updates fail partway, and can leave a plugin half-installed. |
| CiviCRM | No | File uploads, attachments and generated documents (PDF, exports) fail. |
| Generic / catalog apps | Unknown | Depends on the app. Assume it may crash or stop writing. |

All of these recover once the claim is grown. Nothing is lost that was already on disk. The worst case is a
WordPress update that was stopped halfway.

### Options

- **A. Usage sizing for every app, with the safeguards below. Recommended.**
- **B. Usage sizing only for Nextcloud; the rest stay on today's `quota` sizing.** Safe, but WordPress and CiviCRM
  sites are where the over-provisioning is worst (large plans, small sites), so most of the savings are lost.
- **C. Like A, with a per-profile or per-plan opt-out** (`volumes.<name>.sizing = quota`). An admin can put a plan,
  or an app they don't trust, back on today's behaviour without a code change. This costs little to build, so it is
  part of the recommendation.

The safeguards for A and C:

1. **Check every 15 minutes, not every hour.** One `stats/summary` call per node covers every claim on it, so this
   is cheap.
2. **Headroom grows with the claim** (`15%`, with at least `5 Gi`), so larger, busier volumes keep more free space.
3. **Grow when the release renders, too.** The release already knows the floor and the last measured usage, so it
   never renders a claim that is already short.
4. **Stuck grows alert people.** If a grow fails (the class doesn't allow expansion, or the patch is refused) while
   free space is below the headroom, alert the admins at once and keep retrying every check. The Volumes card shows
   it via `claim_problem`.
5. **Fall back per server.** A server whose usage can't be read, or whose claims can't be grown online, stays on
   `quota` sizing. The reason is logged and shown on the server page.

## How usage is measured

Recommended: **kubelet volume stats through the API server.** Call
`GET /api/v1/nodes/{node}/proxy/stats/summary` once per node. It returns `pods[].volume[]` with `pvcRef`,
`usedBytes` and `capacityBytes` for every claim that is mounted.

Why this source:

- One call per node covers every organization on it.
- No exec into app pods.
- No monitoring stack needed.

It needs `get` on `nodes/proxy`. That is cluster-scoped, so add it to `docs/k8s-rbac-sample.yaml`.

Rejected:

- **`df` through `pods/exec`**: `KubernetesApiClient` has no exec or websocket support, and it needs one exec per
  app.
- **Prometheus `kubelet_volume_stats_*`**: no Prometheus is deployed.
- **The apps' own numbers**: they leave out previews, app data and logs, and most apps don't report any.

A claim that isn't mounted (for example, the app is stopped) has no stats. Nothing is written or grown for it.

**Which storage classes report usage.** The kubelet reports a claim's usage only if the volume's plugin gives it:

- **CSI drivers, including Longhorn:** only when the driver offers the `GET_VOLUME_STATS` capability. Longhorn's
  driver does, for ReadWriteOnce filesystem volumes. Confirm on the versions in use in Phase 0, along with
  ReadWriteMany (share-manager) volumes.
- **`hostPath` claims (what `local-path-provisioner` makes by default): no stats.**
- **NFS:** reports the whole export's usage, not the claim's subdirectory.
- **Block-mode volumes:** report no filesystem usage.

What is measured is filesystem usage (`statfs` on the mount). That is what matters for running out of space. It is
not Longhorn's `actualSize`, which counts blocks still held by deleted files.

So the sizing mode is decided **per storage class**, not only per server. A claim that is mounted but reports no
stats marks its class as unmeasured. Every volume on an unmeasured class stays on `quota` sizing, and the admin card
and server page say why.

## How a claim is grown

Patch the claim's `spec.resources.requests.storage` while it is in use. `ClaimGrowth` (#318, R4) already does this
for claims the instance was *given* (`existingClaim`). Make it the one place that resizes claims:

1. **Find the claim of every enabled volume, not only one with `claim()`.** For a claim the chart made, add
   `HelmChart::claimNameFor(Volume $volume): ?string`, since each chart knows its naming (for example
   `<release>-nextcloud`). If a chart returns `null`, list the claims in the namespace by the release's
   `app.kubernetes.io/instance` label, and use the result only if exactly one matches.
2. **Write the new size to `volumes.<name>.size` before patching**, through `SettingsSnapshot::apply`, under the lock
   #328 adds. The next Helm render then asks for the same size and doesn't fight the patch.
3. **Record what happened, and never fail a release.** As `ClaimGrowth` does today: record `claim_capacity` and
   `claim_problem`.
4. **Leave StatefulSet `volumeClaimTemplates` alone.** Helm can't change them, and a render with a larger size fails
   the upgrade. For a volume whose claim comes from such a template, patch the claim but render the size it was
   *made* with. The chart marks this per volume (`templated: true` beside `[$name, $takes_access_mode]` in
   `withVolumes()`).

`expand_storage` (scale to 0 for five minutes) is no longer used to grow. A storage class that can only expand while
offline gets an explicit, admin-confirmed "Resize offline" action on the Volumes card. It is never a side effect of
a plan change.

## Who sees what

**Decision: the provisioned size is shown to admins only.**

- **Customers** see what they see today: used against their quota (`BasePlanService::storageStats()` and the plan
  pages). They are never shown the provisioned size, and their quota means what it always has.
- **Admins** see used, provisioned, guaranteed and ceiling for each volume on the Volumes card
  (`Admin/Organizations/Apps/AppEdit.vue`). It also shows `measured_at`, `claim_problem` and the sizing mode.
- **Notifications**:
  - Admins, when a grow fails while free space is below the headroom.
  - The organization, when used ≥ 90% of the **ceiling**. That is the real limit, so the notice works the way
    `NextcloudStorageChecks` does for group folders.

## Claims that already exist

**Decision: leave them as they are.** Claims that already ask for the full quota stay that size. Nothing copies or
shrinks them.

For them this plan mostly does nothing: their provisioned size is already at or above the ceiling. They still gain:

- no downtime on later quota rises, since `expand_storage` is gone
- usage on the admin card

## Code changes

| File | Change |
|---|---|
| `config/volumes.php` (new) | The defaults above, the check interval, and the default sizing mode |
| `AppStorageService` | New `guaranteedStorage(): int`: `base.storage` of the app's own subscription, and 0 for an app that `livesInParentVolume()` (#330). `calculateTotalAppStorage()` stays the ceiling. |
| `app/Support/Volumes/VolumeSizing.php` (new) | Pure policy: `target(int $used, int $provisioned, int $floor, int $ceiling): ?int`. `null` means no change. No I/O, fully unit-tested. |
| `Volumes` | Add `guaranteed()` beside `quota()`. Add `sizing()`: `usage` or `quota`, from the volume's `sizing` field, else the plan's, else the server's, else the config default. |
| `Volume::size()` | For a volume that follows the quota, on `usage` sizing: `max(1, own size, floor)`, so the ceiling is no longer the size. `releaseStorage()` (shared releases) and `quota` sizing are unchanged. |
| `Volume::grow()` | On `usage` sizing: raise the size to the floor, and to the target from the last measured usage. It never shrinks. |
| `Volumes::FIELDS` / `VolumeRules` / `PlanVolumes` | Add `sizing` (`usage`/`quota`) as an optional field on a plan's and an instance's volume (option C) |
| `app/Integrations/ServerManagers/Kubernetes/API/VolumeUsage.php` (new) | Reads `stats/summary` per node and returns `[namespace/claim => [used, capacity]]`. Needs a raw `GET` path helper on `KubernetesApiClient`. |
| `app/Console/Calls/CheckVolumeUsage.php` (new) | For each active server on `usage` sizing: collect usage, write `used_gi`/`measured_at`, and for each volume that follows the quota call `VolumeSizing::target()` → `ClaimGrowth::resize()`. Scheduled in `routes/console.php` as `->everyFifteenMinutes()->withoutOverlapping(10)->onOneServer()`. |
| `ClaimGrowth` | Generalize as above. Add `used_gi` and `measured_at` to `OBSERVED`. |
| `HelmChart::withVolumes()` / chart subclasses | Use `templated` to keep a StatefulSet template at its made size |
| `ApplicationUpgrade::run()` / `complete()` | On a quota change, update `storage_quota` (the ceiling) and grow straight to the new floor if base rose. Never set or poll `expand_storage`. |
| `HelmChart::replicaCount()` | Remove the `expand_storage` branch once nothing sets the flag |
| `ReleaseAspect::volumes()` | Already leaves out the size of a volume that follows the quota. Keep it that way, so a grow isn't update drift. `sizing` is included, since it changes what is rendered. |
| `VolumesForm::fields()` + `AppEdit.vue` | The admin-only numbers above, and the `sizing` override |
| `InstanceSettings` (#329) | `used_gi` and `measured_at` are observed (`SYSTEM`) fields under `volumes`. `sizing` is an admin field. Mark `expand_storage` as `legacy`. |
| Notifications | The two above |
| `docs/k8s-rbac-sample.yaml` | `nodes/proxy: get`, `persistentvolumeclaims: get, list, patch` |

## How this lines up with the pending PRs

- **Volumes stack (#314 to #318): merge first.** This plan reuses:
  - `ClaimGrowth`
  - the `claim_capacity` / `claim_problem` / `made_at` observed fields
  - `Volumes::forPlan()`, for the plan's `sizing` override on the plan Volumes card
  - the R13 removal of the `chart_storage` ratchet

  R20 in #318 (the checks that still need a real cluster: may the deployer `patch` claims, and does Longhorn grow a
  bound claim while it is in use) is this plan's Phase 0. Do it once for both.
- **#330 (a hub's children in its quota): merge first.** It edits the same lines of `ApplicationUpgrade` and
  `AppStorageService`, and gives the split this plan needs: `ownStorage()` and `childrenStorage()` add up to the
  ceiling, and `livesInParentVolume()` gives the children a guaranteed amount of 0. Its migration removes the
  children's `expand_storage`, which this plan retires anyway.
- **Cleanup migration `2026_11_30_000000_remove_old_volume_settings` (in the stack):**
  - Ship Phase 3 after it has run and `volumes:verify` is signed off.
  - Phase 3 changes the rendered size for **new** installs only. Existing claims keep `volumes.data.size`, so a
    `volumes:verify` against an older archive still matches.
  - Still add the new-install difference to the runbook's table of intended differences.
- **Instance settings (#319 to #321, #327 to #329):**
  - Register the new fields in `InstanceSettings` (#329).
  - Write through the locked `updateSetting()` (#328), because the sizing job and a release render both write
    `volumes.data.size`.
  - After Phase 4, use `settings:audit` (#321) to confirm no instance still holds `expand_storage`.
  - The instance-settings plan lists `storage_quota`/`expand_storage` as "overlaps `volumes.data.size`, left for a
    volumes follow-up". This is that follow-up.
- **Not related:** #325 and #326.

## Phases

0. **Prove it on a real cluster (gate).**
   - `stats/summary` through the node proxy works with the deployer's credentials, on the Kubernetes and the
     Rancher drivers.
   - Patching a bound Longhorn claim grows it while it is in use, and the filesystem resizes without a restart.
   - Measure how long that takes.
   - Record the results here.
1. **Measure only.** `VolumeUsage` and `CheckVolumeUsage` write `used_gi`, and the admin card shows it. No behaviour
   changes. Run it for about a week, and use the data to set `headroom_ratio`, `min_free_gi` and the interval. In
   particular, look at the largest 15-minute growth seen on any volume.
2. **Grow by usage, and by the floor.** `VolumeSizing` and the generalized `ClaimGrowth` run from the job. Nothing
   starts smaller yet, so this only adds safety: it replaces `expand_storage` growth with online growth.
3. **Decouple from the ceiling.** `Volume::size()`/`grow()` on `usage` sizing, and new installs start at the
   guaranteed amount. Turn it on for one server, then for all of them. Keep the per-plan and per-volume `sizing`
   override available.
4. **Cleanup.** Remove the `expand_storage` branch, mark the key as legacy, update the docs and the RBAC sample.

## Tests

- **`VolumeSizingTest`** (unit):
  - starts at the floor
  - floor above the ceiling → the ceiling
  - base rise → the new floor
  - headroom not eaten → `null`
  - headroom eaten → `used + 2 × headroom`, rounded to the step
  - capped at the ceiling
  - never below provisioned
  - ceiling below provisioned (downgrade) → `null`
- **`AppStorageServiceTest`**:
  - `guaranteedStorage()` is base only
  - additional, per-user and children storage raise only the ceiling
  - a child's guaranteed amount is 0
- **`VolumeUsageTest`**: parse a recorded `stats/summary` fixture. Claims with no stats are left out.
- **`ClaimGrowthTest`** (extends the one from #314):
  - chart-made claim names are found
  - the size is written before the patch
  - a templated volume renders its made size
  - a refused patch records `claim_problem` and notifies the admins
- **`VolumesTest`**:
  - on `usage` sizing, a new instance with base 50 and ceiling 1000 renders 50
  - an existing instance with `size = 1000` still renders 1000
  - a `sizing = quota` override renders the ceiling
- **`ApplicationUpgradeTest`**:
  - a quota rise changes `storage_quota` and never sets `expand_storage`
  - the replica count is unchanged
  - a base rise grows to the new floor
- **`VolumesFingerprintTest`**: a grow by the job doesn't change the release fingerprint, and a change of `sizing`
  does.
- **Storage stats**: the customer-facing numbers are unchanged.

## Decisions

1. **The guaranteed amount is the base storage of the app's own plan**, provisioned up front. Additional storage,
   per-user storage and children's storage raise only the ceiling, and are grown into by usage.
2. **Apps without their own quota:** see the section above. Recommended: usage sizing for every app, with the
   safeguards, plus a per-plan or per-volume `quota` override (options A and C). *Waiting for confirmation.*
3. **The provisioned size is shown to admins only.**
4. **Claims that already exist are left as they are.**
