<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import { Link } from '@inertiajs/vue3'
import SettingsSection from '@/components/SettingsSection.vue'

</script>
<template>
  <Head>
    <title>{{ $t('admin.dashboard.dashboard') }} - Control Panel</title>
  </Head>

  <div class="admin-dashboard">
    <div class="stat-tiles">
      <div v-if="organizations" class="stat-tile">
        <span class="stat-tile__value">{{ organizations.total }}</span>
        <span class="stat-tile__label">{{ $t('admin.dashboard.organizations') }}</span>
        <span class="stat-tile__sub">{{ organizations.active }} {{ $t('admin.dashboard.active') }} &middot; {{ organizations.new_last_30_days }} {{ $t('admin.dashboard.new_last_30_days') }}</span>
      </div>
      <div class="stat-tile">
        <span class="stat-tile__value">{{ applications.total }}</span>
        <span class="stat-tile__label">{{ $t('admin.dashboard.apps_catalog') }}</span>
        <span class="stat-tile__sub">{{ applications.enabled }} {{ $t('admin.dashboard.apps_enabled') }}</span>
      </div>
      <div class="stat-tile" :class="{ 'stat-tile--danger': stats.failed_jobs > 0 }">
        <span class="stat-tile__value">{{ stats.failed_jobs }}</span>
        <span class="stat-tile__label">{{ $t('admin.dashboard.failed_jobs') }}</span>
      </div>
      <div class="stat-tile" :class="{ 'stat-tile--warning': stats.error_logs_last_day > 0 }">
        <span class="stat-tile__value">{{ stats.error_logs_last_day }}</span>
        <span class="stat-tile__label">{{ $t('admin.dashboard.error_logs_24h') }}</span>
      </div>
    </div>

    <va-card>
      <va-card-content>
        <settings-section icon="warning" :title="$t('admin.dashboard.warnings')" stacked>
          <va-alert v-if="warnings.length === 0" color="success" icon="check_circle" class="w-full">
            {{ $t('admin.dashboard.no_warnings') }}
          </va-alert>
          <div v-else class="admin-dashboard__alerts">
            <va-alert
              v-for="(warning, idx) in warnings"
              :key="idx"
              :color="warning.level"
              icon="warning"
              class="w-full"
            >
              <Link v-if="warning.url" :href="warning.url" class="admin-dashboard__warning-link">{{ warning.message }}</Link>
              <span v-else>{{ warning.message }}</span>
            </va-alert>
          </div>
        </settings-section>
      </va-card-content>
    </va-card>

    <div class="admin-dashboard__grid">
      <va-card id="pendingUpdates">
        <va-card-content>
          <settings-section icon="system_update_alt" :title="$t('admin.dashboard.pending_updates')" stacked>
            <template v-if="pending_updates.instances > 0 || pending_updates.subscriptions.organizations > 0" #actions>
              <Link href="/admin/server/updates">
                <va-button id="viewUpdates" size="small" preset="secondary" border-color="primary">{{ $t('admin.dashboard.view_updates') }}</va-button>
              </Link>
            </template>
            <p v-if="pending_updates.instances === 0 && pending_updates.subscriptions.organizations === 0" class="data-table__muted m-0">{{ $t('admin.dashboard.no_pending_updates') }}</p>
            <div v-else class="admin-dashboard__updates">
              <p v-if="pending_updates.subscriptions.organizations > 0" id="pendingSubscriptions" class="m-0">
                <strong>{{ $t('admin.updates.subscriptionsTitle') }}:</strong>
                {{ $t('admin.updates.organizations', { count: pending_updates.subscriptions.organizations }) }}
              </p>
              <p v-if="pending_updates.instances > 0" class="m-0">
                <strong>{{ $t('admin.updates.appInstances', { count: pending_updates.instances }) }}</strong>
                <span class="data-table__muted"> · {{ $t('admin.updates.organizations', { count: pending_updates.organizations }) }}</span>
              </p>
              <div v-if="pending_updates.aspects.length" class="data-table__chips">
                <va-chip
                  v-for="aspect in pending_updates.aspects"
                  :key="aspect.key"
                  size="small"
                  color="warning"
                >{{ aspect.label }} · {{ aspect.instances }}</va-chip>
              </div>
            </div>
          </settings-section>
        </va-card-content>
      </va-card>

      <va-card id="appUpdates">
        <va-card-content>
          <settings-section icon="new_releases" :title="$t('admin.dashboard.app_updates')" stacked>
            <p v-if="app_updates.length === 0" class="data-table__muted m-0">{{ $t('admin.dashboard.no_app_updates') }}</p>
            <va-scroll-container v-else class="data-table-box" horizontal>
              <table class="data-table data-table--hoverable">
                <thead>
                  <tr>
                    <th>{{ $t('admin.dashboard.application') }}</th>
                    <th>{{ $t('admin.apps.version') }}</th>
                    <th>{{ $t('admin.apps.updatesAvailable') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="update in app_updates" :key="update.id">
                    <td><Link :href="'/admin/apps/'+update.slug+'/versions'" class="data-table__name">{{ update.name }}</Link></td>
                    <td class="data-table__muted">{{ update.version }}</td>
                    <td>
                      <div class="data-table__chips">
                        <va-chip v-if="update.image" size="small" color="success">{{ $t('admin.versions.imageBadge', { latest: update.image }) }}</va-chip>
                        <va-chip v-for="image in update.images" :key="image.key" size="small" color="success">{{ $t('admin.versions.otherImageBadge', { image: image.label, latest: image.latest }) }}</va-chip>
                        <va-chip v-if="update.chart" size="small" color="success">{{ $t('admin.versions.chartBadge', { latest: update.chart }) }}</va-chip>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </va-scroll-container>
          </settings-section>
        </va-card-content>
      </va-card>

      <va-card v-if="plans">
        <va-card-content>
          <settings-section icon="sell" :title="$t('admin.dashboard.plan_usage')" stacked>
            <va-scroll-container class="data-table-box" horizontal>
              <table class="data-table data-table--hoverable">
                <thead>
                  <tr>
                    <th>{{ $t('admin.dashboard.plan') }}</th>
                    <th>{{ $t('admin.dashboard.status') }}</th>
                    <th class="data-table__number">{{ $t('admin.dashboard.subscribers') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="plan in plans" :key="plan.id">
                    <td>
                      <Link :href="'/admin/service/plans/'+plan.id" class="data-table__name">{{ plan.name }}</Link>
                      <span v-if="plan.is_default" class="data-table__muted"> ({{ $t('admin.dashboard.default') }})</span>
                      <span v-if="plan.archive" class="data-table__muted"> ({{ $t('admin.dashboard.archived') }})</span>
                    </td>
                    <td>{{ plan.status }}</td>
                    <td class="data-table__number">{{ plan.subscribers }}</td>
                  </tr>
                </tbody>
              </table>
            </va-scroll-container>
          </settings-section>
        </va-card-content>
      </va-card>

      <va-card :class="{ 'admin-dashboard__wide': !plans }">
        <va-card-content>
          <settings-section icon="apps" :title="$t('admin.dashboard.app_usage')" stacked>
            <va-scroll-container class="data-table-box" horizontal>
              <table class="data-table data-table--hoverable">
                <thead>
                  <tr>
                    <th>{{ $t('admin.dashboard.application') }}</th>
                    <th class="data-table__number">{{ $t('admin.dashboard.active_instances') }}</th>
                    <th class="data-table__number">{{ $t('admin.dashboard.total_instances') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="app in app_usage" :key="app.id">
                    <td><Link :href="'/admin/apps/'+app.id" class="data-table__name">{{ app.name }}</Link></td>
                    <td class="data-table__number">{{ app.active }}</td>
                    <td class="data-table__number">{{ app.total }}</td>
                  </tr>
                </tbody>
              </table>
            </va-scroll-container>
          </settings-section>
        </va-card-content>
      </va-card>

      <va-card>
        <va-card-content>
          <settings-section icon="task_alt" :title="$t('admin.dashboard.task_status')" stacked>
            <template #actions>
              <Link href="/admin/server/tasks">
                <va-button size="small" preset="secondary" border-color="primary">{{ $t('admin.dashboard.view_all') }}</va-button>
              </Link>
            </template>
            <va-scroll-container class="data-table-box" horizontal>
              <table class="data-table data-table--fit">
                <tbody>
                  <tr v-for="status in taskStatusList" :key="status.name">
                    <td class="admin-dashboard__key">{{ status.name.replace(/_/g, ' ') }}</td>
                    <td class="data-table__number">{{ status.count }}</td>
                  </tr>
                </tbody>
              </table>
            </va-scroll-container>
          </settings-section>
        </va-card-content>
      </va-card>

      <va-card>
        <va-card-content>
          <settings-section icon="security" :title="$t('admin.dashboard.security_findings')" stacked>
            <template #actions>
              <Link href="/admin/server/security/scans">
                <va-button size="small" preset="secondary" border-color="primary">{{ $t('admin.dashboard.view_all') }}</va-button>
              </Link>
            </template>
            <va-scroll-container class="data-table-box" horizontal>
              <table class="data-table data-table--fit">
                <tbody>
                  <tr v-for="finding in securityFindingList" :key="finding.name">
                    <td class="admin-dashboard__key">{{ finding.name }}</td>
                    <td class="data-table__number">{{ finding.count }}</td>
                  </tr>
                </tbody>
              </table>
            </va-scroll-container>
          </settings-section>
        </va-card-content>
      </va-card>

      <va-card class="admin-dashboard__wide">
        <va-card-content>
          <settings-section icon="error" :title="$t('admin.dashboard.recent_failed_tasks')" stacked>
            <template #actions>
              <Link href="/admin/server/tasks">
                <va-button size="small" preset="secondary" border-color="primary">{{ $t('admin.dashboard.view_all') }}</va-button>
              </Link>
            </template>
            <p v-if="recent_failed_tasks.length === 0" class="data-table__muted m-0">{{ $t('admin.dashboard.no_failed_tasks') }}</p>
            <va-scroll-container v-else class="data-table-box" horizontal>
              <table class="data-table data-table--hoverable">
                <thead>
                  <tr>
                    <th>{{ $t('admin.dashboard.organization') }}</th>
                    <th>{{ $t('admin.dashboard.application') }}</th>
                    <th>{{ $t('admin.dashboard.error') }}</th>
                    <th>{{ $t('admin.dashboard.time') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="task in recent_failed_tasks" :key="task.id">
                    <td class="data-table__name">{{ task.organization }}</td>
                    <td>{{ task.application }}</td>
                    <td class="admin-dashboard__error">{{ task.error_message }}</td>
                    <td class="data-table__muted data-table__nowrap">{{ task.time }}</td>
                  </tr>
                </tbody>
              </table>
            </va-scroll-container>
          </settings-section>
        </va-card-content>
      </va-card>

      <va-card class="admin-dashboard__wide">
        <va-card-content>
          <settings-section icon="gpp_bad" :title="$t('admin.dashboard.recent_failed_scans')" stacked>
            <template #actions>
              <Link href="/admin/server/security/scans">
                <va-button size="small" preset="secondary" border-color="primary">{{ $t('admin.dashboard.view_all') }}</va-button>
              </Link>
            </template>
            <p v-if="recent_failed_scans.length === 0" class="data-table__muted m-0">{{ $t('admin.dashboard.no_failed_scans') }}</p>
            <va-scroll-container v-else class="data-table-box" horizontal>
              <table class="data-table data-table--hoverable">
                <thead>
                  <tr>
                    <th>{{ $t('admin.dashboard.server') }}</th>
                    <th>{{ $t('admin.dashboard.tool') }}</th>
                    <th>{{ $t('admin.dashboard.error') }}</th>
                    <th>{{ $t('admin.dashboard.time') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="scan in recent_failed_scans" :key="scan.id">
                    <td class="data-table__name">{{ scan.server }}</td>
                    <td>{{ scan.tool }}</td>
                    <td class="admin-dashboard__error">{{ scan.error_message }}</td>
                    <td class="data-table__muted data-table__nowrap">{{ scan.time }}</td>
                  </tr>
                </tbody>
              </table>
            </va-scroll-container>
          </settings-section>
        </va-card-content>
      </va-card>
    </div>
  </div>
</template>

<script lang="ts">
const TASK_STATUS_ORDER = ['pending', 'ready', 'queued', 'in_progress', 'blocked', 'complete', 'failed', 'cancelled']
const SEVERITY_ORDER = ['critical', 'high', 'medium', 'low', 'info']

export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    organizations: Object,
    applications: Object,
    plans: Object,
    app_usage: Object,
    app_updates: Array,
    pending_updates: Object,
    task_statuses: Object,
    recent_failed_tasks: Object,
    security_findings: Object,
    recent_failed_scans: Object,
    warnings: Object,
    stats: Object
  },
  computed: {
    taskStatusList () {
      const statuses = { ...this.task_statuses }
      const ordered = TASK_STATUS_ORDER.filter((status) => status in statuses)
      const remaining = Object.keys(statuses).filter((status) => !TASK_STATUS_ORDER.includes(status))

      return [...ordered, ...remaining].map((status) => ({
        name: status,
        count: statuses[status]
      }))
    },
    securityFindingList () {
      const findings = { ...this.security_findings }
      const ordered = SEVERITY_ORDER.filter((severity) => severity in findings)
      const remaining = Object.keys(findings).filter((severity) => !SEVERITY_ORDER.includes(severity))

      return [...ordered, ...remaining].map((severity) => ({
        name: severity,
        count: findings[severity]
      }))
    }
  }
}
</script>

<style lang="scss">
.admin-dashboard {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  margin-bottom: 1rem;

  &__grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;

    @media (min-width: 1200px) {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }

  &__wide {
    grid-column: 1 / -1;
  }

  &__alerts,
  &__updates {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  &__warning-link {
    color: inherit;
    text-decoration: underline;
  }

  &__key {
    text-transform: capitalize;
  }

  &__error {
    min-width: 14rem;
    white-space: normal;
    overflow-wrap: anywhere;
  }
}
</style>
