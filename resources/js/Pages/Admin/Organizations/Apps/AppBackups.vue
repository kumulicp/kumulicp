<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppsLayout from './AppsLayout.vue'
import StatusChip from '@/components/StatusChip.vue'
import { router } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ app.name }} {{ $t('admin.backups.backups') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <span class="va-text-secondary">{{ $t('admin.backups.backupCount', meta.total) }}</span>
    <div class="list-toolbar__actions">
      <va-button id="runBackup" icon="backup" :disabled="!can_backup" @click="showRun = true">{{ $t('admin.backups.runNow') }}</va-button>
    </div>
  </div>
  <va-alert v-if="!can_backup" id="cannotBackup" color="info" icon="info" class="mb-4">{{ $t('admin.backups.runNowDisabled') }}</va-alert>

  <div v-if="!backups.length" class="data-table-empty">
    <va-icon name="backup" size="2rem" />
    <div>{{ $t('admin.backups.noBackups') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable" id="backupsList">
      <thead>
        <tr>
          <th>{{ $t('admin.backups.name') }}</th>
          <th>{{ $t('admin.backups.action') }}</th>
          <th>{{ $t('admin.backups.type') }}</th>
          <th>{{ $t('admin.backups.scheduledAt') }}</th>
          <th>{{ $t('admin.backups.completedAt') }}</th>
          <th>{{ $t('admin.backups.status') }}</th>
          <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="backup in backups" :key="backup.id" :id="'backup-' + backup.id">
          <td>
            <span v-if="backup.name" class="data-table__name">{{ backup.name }}</span>
            <span v-else class="data-table__muted">—</span>
          </td>
          <td class="data-table__muted">{{ backup.action }}</td>
          <td><va-chip size="small" outline color="textSecondary">{{ backup.type }}</va-chip></td>
          <td class="data-table__muted data-table__nowrap">{{ backup.scheduled_at }}</td>
          <td class="data-table__muted data-table__nowrap">{{ backup.completed_at || '—' }}</td>
          <td><status-chip :status="backup.status" /></td>
          <td class="data-table__shrink">
            <div class="data-table__actions">
              <va-button
                v-if="backup.action === 'backup' && backup.status === 'completed'"
                :id="'restore-' + backup.id"
                preset="secondary"
                size="small"
                icon="settings_backup_restore"
                @click="showRestoreModal(backup)"
              >{{ $t('admin.backups.restore') }}</va-button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="meta.pages > 1" class="mt-4 justify-center" :model-value="meta.page" :pages="meta.pages" :direction-links="false" @update:modelValue="goToPage" />

  <va-modal
    v-model="showRun"
    size="small"
    :title="$t('admin.backups.runNowTitle')"
    :ok-text="$t('admin.backups.runNow')"
    :cancel-text="$t('common.cancel')"
    @ok="runBackup"
  >
    <p>{{ $t('admin.backups.runNowConfirm', { org: organization.name, app: app.name }) }}</p>
    <va-input
      v-model="keep_for"
      id="keepFor"
      type="number"
      class="mt-4 w-full"
      :label="$t('admin.backups.keepForDays')"
    >
      <template #appendInner>
        {{ $t('admin.backups.days') }}
      </template>
    </va-input>
  </va-modal>

  <va-modal
    v-model="showRestore"
    size="small"
    :title="$t('admin.backups.restoreBackup')"
    :ok-text="$t('admin.backups.restore')"
    :cancel-text="$t('common.cancel')"
    @ok="restoreBackup"
  >
    <p>{{ $t('admin.backups.restoreConfirmApp', { app: app.name, scheduled: selected_backup?.scheduled_at }) }}</p>
    <template v-if="database_servers.length > 0">
      <va-select
        v-model="restore_to"
        id="restoreTo"
        class="mt-4 w-full"
        :label="$t('admin.backups.restoreTo')"
        :options="restore_to_options"
        text-by="text"
        value-by="value"
      />
      <p v-if="restore_to !== 'original'" class="mt-2 va-text-secondary">{{ $t('admin.backups.restoreToNote') }}</p>
    </template>
  </va-modal>
</template>

<script lang="ts">
// Backups settle on their own, once the backup runner has been through them
const SETTLED = ['completed', 'failed', 'deleted', 'no_driver', 'no_backup_driver']
const POLL_MS = 10000

export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(AppsLayout, () => page))
  },
  props: {
    app: Object,
    organization: Object,
    backups: Array,
    can_backup: Boolean,
    keep_days: Number,
    database_servers: {
      type: Array,
      default: () => []
    },
    meta: Object
  },
  data () {
    return {
      showRun: false,
      showRestore: false,
      keep_for: this.keep_days,
      selected_backup: null,
      restore_to: 'original',
      poller: null
    }
  },
  computed: {
    base () {
      return '/admin/organizations/' + this.organization.id + '/apps/' + this.app.id + '/backups'
    },
    restore_to_options () {
      return [{ value: 'original', text: this.$t('admin.backups.restoreToOriginal') }, ...this.database_servers]
    },
    unsettled () {
      return this.backups.some(backup => !SETTLED.includes(backup.status))
    }
  },
  mounted () {
    this.poller = setInterval(() => {
      if (this.unsettled) {
        router.reload({ only: ['backups', 'meta'] })
      }
    }, POLL_MS)
  },
  beforeUnmount () {
    clearInterval(this.poller)
  },
  methods: {
    runBackup () {
      this.showRun = false
      router.post(this.base, { keep_for: this.keep_for })
    },
    showRestoreModal (backup) {
      this.selected_backup = backup
      this.restore_to = 'original'
      this.showRestore = true
    },
    restoreBackup () {
      this.showRestore = false
      router.post(this.base + '/' + this.selected_backup.id + '/restore', {
        database_server_id: this.restore_to === 'original' ? null : this.restore_to
      })
    },
    goToPage (page) {
      router.get(this.base, { page }, { preserveState: true })
    }
  }
}
</script>
