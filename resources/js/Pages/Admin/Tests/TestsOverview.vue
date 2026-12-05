<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import { Link, usePoll } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'

defineProps({
  stats: Object,
  runs: Array,
  untested_versions: Array
})

// Runs move on by themselves while a test org is built, so keep the numbers fresh
usePoll(5000, { only: ['stats', 'runs'] })

const stepColors = { pending: 'textSecondary', provisioning: 'info', awaiting_confirmation: 'warning', clearing: 'info', passed: 'success', failed: 'danger' }
const gateColors = { untested: 'textSecondary', stale: 'warning' }
const gateColor = (gate) => gateColors[gate] || 'textSecondary'
const stepColor = (status) => stepColors[status] || 'textSecondary'
</script>
<template>
  <Head>
    <title>{{ $t('admin.versionTests.tests') }} - Control Panel</title>
  </Head>

  <va-card class="mb-4">
    <settings-header :title="$t('admin.versionTests.tests')" icon="science" />
    <va-card-content>
      <div id="stats" class="stat-tiles mb-2">
        <div id="statRunning" class="stat-tile stat-tile--info">
          <span class="stat-tile__value">{{ stats.running }}</span>
          <span class="stat-tile__label">{{ $t('admin.versionTests.overview.running') }}</span>
        </div>
        <div id="statUntested" class="stat-tile">
          <span class="stat-tile__value">{{ stats.untested }}</span>
          <span class="stat-tile__label">{{ $t('admin.versionTests.overview.untested') }}</span>
        </div>
        <div id="statAwaiting" class="stat-tile" :class="{ 'stat-tile--warning': stats.awaiting > 0 }">
          <span class="stat-tile__value">{{ stats.awaiting }}</span>
          <span class="stat-tile__label">{{ $t('admin.versionTests.overview.awaiting') }}</span>
        </div>
        <div id="statPassed" class="stat-tile stat-tile--success">
          <span class="stat-tile__value">{{ stats.passed }}</span>
          <span class="stat-tile__label">{{ $t('admin.versionTests.overview.passed', { days: stats.days }) }}</span>
        </div>
        <div id="statFailed" class="stat-tile" :class="{ 'stat-tile--danger': stats.failed > 0 }">
          <span class="stat-tile__value">{{ stats.failed }}</span>
          <span class="stat-tile__label">{{ $t('admin.versionTests.overview.failed', { days: stats.days }) }}</span>
        </div>
        <div id="statBypassed" class="stat-tile">
          <span class="stat-tile__value">{{ stats.bypassed }}</span>
          <span class="stat-tile__label">{{ $t('admin.versionTests.overview.bypassed', { days: stats.days }) }}</span>
        </div>
      </div>

      <settings-section icon="play_circle" :title="$t('admin.versionTests.overview.inProgress')" stacked>
        <div v-if="runs.length === 0" id="noRuns" class="data-table-empty">
          <va-icon name="science" size="2rem" />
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
              <tr v-for="run in runs" :key="run.id" :id="'run' + run.id">
                <td>
                  <div class="data-table__stack">
                    <Link :href="run.url" class="data-table__name">{{ run.app }} {{ run.version }}</Link>
                    <span class="data-table__sub">{{ $t('admin.versionTests.runNumber', { id: run.id }) }}</span>
                  </div>
                </td>
                <td>{{ run.started_by }}</td>
                <td class="data-table__muted data-table__nowrap">{{ run.created_at }}</td>
                <td>
                  <div class="data-table__stack">
                    <span>{{ $t('admin.versionTests.overview.progressOf', { passed: run.progress.passed, total: run.progress.total }) }}</span>
                    <span v-if="run.progress.pending > 0" class="data-table__sub">{{ $t('admin.versionTests.overview.pending', { count: run.progress.pending }) }}</span>
                  </div>
                </td>
                <td>
                  <div v-if="run.current_step" class="data-table__stack">
                    <span><va-chip size="small" :color="stepColor(run.current_step.status)">{{ $t('admin.versionTests.stepStatus.' + run.current_step.status) }}</va-chip></span>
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

      <settings-section icon="pending_actions" :title="$t('admin.versionTests.overview.waitingTitle')" stacked>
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
              <tr v-for="version in untested_versions" :key="version.id" :id="'untested' + version.id">
                <td><Link :href="version.url" class="data-table__name">{{ version.app }} {{ version.version }}</Link></td>
                <td><va-chip size="small" :color="gateColor(version.gate)">{{ $t('admin.versions.testGate.' + version.gate) }}</va-chip></td>
                <td class="data-table__muted data-table__nowrap">{{ version.created_at }}</td>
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
