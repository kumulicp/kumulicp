<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { Link, usePoll } from '@inertiajs/vue3'

defineProps({
  stats: Object,
  runs: Array,
  untested_versions: Array
})

// Runs move on by themselves while a test org is built, so keep the numbers fresh
usePoll(5000, { only: ['stats', 'runs'] })

const stepColors = { pending: 'secondary', provisioning: 'info', awaiting_confirmation: 'warning', clearing: 'info', passed: 'success', failed: 'danger' }
const gateColors = { untested: 'secondary', stale: 'warning' }
const gateColor = (gate) => gateColors[gate] || 'secondary'
const stepColor = (status) => stepColors[status] || 'secondary'
</script>
<template>
  <Head>
    <title>{{ $t('admin.versionTests.tests') }} - Control Panel</title>
  </Head>

  <va-card class="mb-4">
    <settings-header :title="$t('admin.versionTests.tests')" icon="fact_check" />

    <va-card-content>
      <div id="stats" class="tests-stats">
        <div id="statRunning" class="tests-stat tests-stat--info">
          <div class="tests-stat__value">{{ stats.running }}</div>
          <div class="tests-stat__label">{{ $t('admin.versionTests.overview.running') }}</div>
        </div>
        <div id="statUntested" class="tests-stat">
          <div class="tests-stat__value">{{ stats.untested }}</div>
          <div class="tests-stat__label">{{ $t('admin.versionTests.overview.untested') }}</div>
        </div>
        <div id="statAwaiting" class="tests-stat" :class="{ 'tests-stat--warning': stats.awaiting > 0 }">
          <div class="tests-stat__value">{{ stats.awaiting }}</div>
          <div class="tests-stat__label">{{ $t('admin.versionTests.overview.awaiting') }}</div>
        </div>
        <div id="statPassed" class="tests-stat tests-stat--success">
          <div class="tests-stat__value">{{ stats.passed }}</div>
          <div class="tests-stat__label">{{ $t('admin.versionTests.overview.passed', { days: stats.days }) }}</div>
        </div>
        <div id="statFailed" class="tests-stat" :class="{ 'tests-stat--danger': stats.failed > 0 }">
          <div class="tests-stat__value">{{ stats.failed }}</div>
          <div class="tests-stat__label">{{ $t('admin.versionTests.overview.failed', { days: stats.days }) }}</div>
        </div>
        <div id="statBypassed" class="tests-stat">
          <div class="tests-stat__value">{{ stats.bypassed }}</div>
          <div class="tests-stat__label">{{ $t('admin.versionTests.overview.bypassed', { days: stats.days }) }}</div>
        </div>
      </div>

      <settings-section stacked icon="play_circle" :title="$t('admin.versionTests.overview.inProgress')">
        <div v-if="runs.length === 0" id="noRuns" class="data-table-empty">
          <va-icon name="play_circle" size="2rem" />
          <div>{{ $t('admin.versionTests.overview.none') }}</div>
        </div>
        <va-scroll-container v-else class="data-table-box" horizontal>
          <table id="runs" class="data-table data-table--hoverable">
            <thead>
              <tr>
                <th>{{ $t('admin.versionTests.run') }}</th>
                <th>{{ $t('admin.versionTests.startedBy') }}</th>
                <th>{{ $t('admin.versionTests.started') }}</th>
                <th>{{ $t('admin.versionTests.overview.progress') }}</th>
                <th>{{ $t('admin.versionTests.overview.now') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="run in runs" :id="'run' + run.id" :key="run.id">
                <td>
                  <div class="data-table__stack">
                    <Link :href="run.url" class="data-table__name">{{ run.app }} {{ run.version }}</Link>
                    <span class="data-table__sub">{{ $t('admin.versionTests.runNumber', { id: run.id }) }}</span>
                  </div>
                </td>
                <td class="data-table__muted">{{ run.started_by }}</td>
                <td class="data-table__muted">{{ run.created_at }}</td>
                <td>
                  <div class="data-table__stack">
                    <span>{{ $t('admin.versionTests.overview.progressOf', { passed: run.progress.passed, total: run.progress.total }) }}</span>
                    <span v-if="run.progress.pending > 0" class="data-table__sub">{{ $t('admin.versionTests.overview.pending', { count: run.progress.pending }) }}</span>
                  </div>
                </td>
                <td>
                  <div v-if="run.current_step" class="data-table__stack">
                    <span>
                      <va-chip size="small" :color="stepColor(run.current_step.status)">{{ $t('admin.versionTests.stepStatus.' + run.current_step.status) }}</va-chip>
                    </span>
                    <span class="data-table__sub">
                      {{ run.current_step.plan }}: {{ $t('admin.versionTests.types.' + run.current_step.type, { from: run.current_step.from_version }) }}
                    </span>
                  </div>
                  <span v-else class="data-table__muted">{{ $t('admin.versionTests.overview.waitingForYou') }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>

      <settings-section stacked icon="hourglass_empty" :title="$t('admin.versionTests.overview.waitingTitle')">
        <div v-if="untested_versions.length === 0" id="noUntested" class="data-table-empty">
          <va-icon name="task_alt" size="2rem" color="success" />
          <div>{{ $t('admin.versionTests.overview.noneWaiting') }}</div>
        </div>
        <va-scroll-container v-else class="data-table-box" horizontal>
          <table id="untested" class="data-table data-table--hoverable">
            <thead>
              <tr>
                <th>{{ $t('admin.versionTests.overview.version') }}</th>
                <th>{{ $t('admin.versionTests.overview.state') }}</th>
                <th>{{ $t('admin.versionTests.overview.added') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="version in untested_versions" :id="'untested' + version.id" :key="version.id">
                <td><Link :href="version.url" class="data-table__name">{{ version.app }} {{ version.version }}</Link></td>
                <td><va-chip size="small" :color="gateColor(version.gate)">{{ $t('admin.versions.testGate.' + version.gate) }}</va-chip></td>
                <td class="data-table__muted">{{ version.created_at }}</td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>
    </va-card-content>
  </va-card>
</template>

<script>
export default {
  layout: (h, page) => h(AppLayout, [page])
}
</script>

<style lang="scss">
  // The counts above the tables: a number with what it counts, coloured when it asks something of you
  .tests-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(10.5rem, 1fr));
    gap: 1rem;
    margin-bottom: 0.5rem;
  }

  .tests-stat {
    padding: 1rem 1.25rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;

    &__value {
      font-size: 1.75rem;
      font-weight: 700;
      line-height: 1.2;
      font-variant-numeric: tabular-nums;
      color: var(--va-text-primary);
    }

    &__label {
      margin-top: 0.125rem;
      font-size: 0.875rem;
      color: var(--va-text-secondary);
    }

    &--info &__value { color: var(--va-info); }
    &--success &__value { color: var(--va-success); }
    &--warning &__value { color: var(--va-warning); }
    &--danger &__value { color: var(--va-danger); }
  }
</style>
