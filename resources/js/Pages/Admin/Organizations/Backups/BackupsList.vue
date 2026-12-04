<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import OrganizationLayout from '../OrganizationLayout.vue'
import StatusChip from '@/components/StatusChip.vue'
import { router, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ organization.name }} {{ $t('admin.backups.backups') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <span class="va-text-secondary">{{ $t('admin.backups.backupCount', meta.total) }}</span>
    <div class="list-toolbar__actions">
      <va-button id="scheduleBackup" icon="add" @click="openScheduleBackup">{{ $t('admin.backups.scheduleBackup') }}</va-button>
    </div>
  </div>

  <div v-if="backups.length === 0" class="data-table-empty">
    <va-icon name="backup" size="2rem" />
    <div>{{ $t('admin.organizations.noBackups') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable" id="backupsList">
      <thead>
        <tr>
          <th>{{ $t('admin.apps.appWord') }}</th>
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
            <div class="data-table__stack">
              <span class="data-table__name">{{ backup.app.name || '—' }}</span>
              <span v-if="backup.name" class="data-table__sub">{{ backup.name }}</span>
            </div>
          </td>
          <td class="data-table__muted">{{ backup.action }}</td>
          <td><va-chip size="small" outline color="textSecondary">{{ backup.type }}</va-chip></td>
          <td class="data-table__muted data-table__nowrap">{{ backup.scheduled_at }}</td>
          <td class="data-table__muted data-table__nowrap">{{ backup.completed_at || '—' }}</td>
          <td><status-chip :status="backup.status" /></td>
          <td class="data-table__shrink">
            <div class="data-table__actions">
              <va-button
                v-if="backup.status == 'completed'"
                :id="'restore-' + backup.id"
                preset="secondary"
                size="small"
                icon="settings_backup_restore"
                @click="showRestoreModal(backup)"
              >{{ $t('admin.backups.restore') }}</va-button>
              <va-button
                v-else-if="backup.status == 'scheduled'"
                :id="'delete-' + backup.id"
                preset="plain"
                color="danger"
                icon="delete"
                :title="$t('common.delete')"
                :aria-label="$t('common.delete')"
                @click="showDeleteModal(backup)"
              />
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="meta.pages" input @update:modelValue="changePage" />

  <va-modal
    v-model="showScheduleBackup"
    no-outside-dismiss
    size="small"
    :title="$t('admin.backups.scheduleBackup')"
    :ok-text="$t('common.submit')"
    :cancel-text="$t('common.cancel')"
    @ok="submitSchedule"
  >
    <form id="scheduleBackupForm" class="schedule-backup" @submit.prevent="submitSchedule">
      <div class="schedule-backup__row">
        <va-date-input v-model="form.date"
          id="backupDate"
          required-mark
          immediateValidation
          :label="$t('admin.backups.date')"
          :error="!!$page.props.errors.date || !!$page.props.errors.date_time"
          :error-messages="$page.props.errors.date || $page.props.errors.date_time"
          @update:modelValue="updateDateTime()"
          />
        <va-time-input v-model="form.time"
          id="backupTime"
          required-mark
          immediateValidation
          :label="$t('admin.backups.time')"
          :error="!!$page.props.errors.time"
          :error-messages="$page.props.errors.time"
          @update:modelValue="updateDateTime()"
          />
      </div>
      <va-input type="number"
        v-model="form.keep_for"
        id="keepFor"
        required-mark
        :label="$t('admin.backups.keepForDays')"
        :error="!!$page.props.errors.keep_for"
        :error-messages="$page.props.errors.keep_for"
        >
        <template #appendInner>
          {{ $t('admin.backups.days') }}
        </template>
      </va-input>
      <va-select
        v-model="form.backup_type"
        id="backupType"
        :label="$t('admin.backups.backupType')"
        :options="backup_types"
        text-by="text"
        value-by="value"
        required-mark
        immediateValidation
        auto-select-first-option
      />
      <va-select
        v-model="form.backup"
        id="backupTarget"
        :label="$t('admin.backups.backup')"
        :options="backup_options"
        text-by="text"
        value-by="value"
        required-mark
        immediateValidation
        auto-select-first-option
        :error="!!$page.props.errors.backup"
        :error-messages="$page.props.errors.backup"
      />
    </form>
  </va-modal>

  <va-modal
    v-model="showRestore"
    size="small"
    :title="$t('admin.backups.restoreBackup')"
    :ok-text="$t('admin.backups.restore')"
    :cancel-text="$t('common.cancel')"
    @ok="restoreBackup(selected_backup.id)"
  >
    <p>{{ $t('admin.backups.restoreConfirm', { org: organization.name, app: selected_backup.app?.name, type: selected_backup.type, scheduled: selected_backup.scheduled_at }) }}</p>
    <template v-if="selected_backup.type === 'database' && database_servers.length > 0">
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

  <va-modal v-model="showDelete" size="small" :title="$t('admin.backups.deleteScheduledBackup')">
    <p>{{ $t('admin.backups.deleteConfirm', { org: organization.name, app: selected_backup.app?.name, type: selected_backup.type, scheduled: selected_backup.scheduled_at }) }}</p>
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">{{ $t('common.cancel') }}</va-button>
      <va-button id="confirmDelete" color="danger" @click="deleteBackup(selected_backup.id)">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(OrganizationLayout, () => page))
  },
  props: {
    organization: Object,
    apps: Object,
    backups: Object,
    database_servers: {
      type: Array,
      default: () => []
    },
    supported_types: {
      type: Array,
      default: () => ['database']
    },
    errors: Object,
    meta: Object
  },
  data () {
    return {
      curPageValue: this.meta.page,
      showScheduleBackup: false,
      form: useForm({
        date: new Date(),
        time: null,
        date_time: new Date(),
        keep_for: '',
        backup_type: 'database',
        backup: ''
      }),
      // Only what there is a backup driver for
      backup_types: [
        { text: this.$t('admin.backups.email'), value: 'email' },
        { text: this.$t('admin.backups.appDatabase'), value: 'database' }
      ].filter(type => this.supported_types.includes(type.value)),
      selected_backup: '',
      restore_to: 'original',
      showRestore: false,
      showDelete: false
    }
  },
  watch: {
    // Inertia reuses this component between pages, so keep in sync with the server
    'meta.page' (page) {
      this.curPageValue = page
    }
  },
  computed: {
    restore_to_options () {
      return [{ value: 'original', text: this.$t('admin.backups.restoreToOriginal') }, ...this.database_servers]
    },
    backup_options () {
      this.form.backup = ''
      if (this.form.backup_type === 'email') {
        return this.email_domains ?? []
      } else {
        return this.apps
      }
    }
  },
  methods: {
    openScheduleBackup () {
      this.form.clearErrors()
      this.showScheduleBackup = true
    },
    submitSchedule () {
      this.form.post('/admin/organizations/' + this.organization.id + '/backups', {
        preserveScroll: true,
        onSuccess: () => {
          this.form.reset()
          this.showScheduleBackup = false
        },
        onError: () => {
          // Keep the modal open so the reason is visible
          this.showScheduleBackup = true
        }
      })
    },
    changePage (page) {
      if (page === this.meta.page) {
        return
      }
      router.get(location.pathname, { page }, { preserveScroll: true, preserveState: true })
    },
    showRestoreModal (backup) {
      this.showRestore = true
      this.selected_backup = backup
      this.restore_to = 'original'
    },
    restoreBackup (backup) {
      this.showRestore = false
      router.post('/admin/organizations/' + this.organization.id + '/backups/' + backup + '/restore', {
        database_server_id: this.restore_to === 'original' ? null : this.restore_to
      })
    },
    showDeleteModal (backup) {
      this.showDelete = true
      this.selected_backup = backup
    },
    deleteBackup (backup) {
      this.showDelete = false
      router.delete('/admin/organizations/' + this.organization.id + '/backups/' + backup)
    },
    updateDateTime () {
      const date = new Intl.DateTimeFormat('en-US').format(this.form.date)
      if (!this.form.date || !this.form.time) {
        return
      }
      const time = [this.form.time.getHours(), this.form.time.getMinutes(), this.form.time.getSeconds()]
      this.form.date_time = new Date(date + ' ' + time.join(':'))
    }
  }
}
</script>

<style lang="scss">
  .schedule-backup {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;

    .va-input-wrapper,
    .va-select {
      width: 100%;
    }

    &__row {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 1rem;
      align-items: start;
    }
  }
</style>
