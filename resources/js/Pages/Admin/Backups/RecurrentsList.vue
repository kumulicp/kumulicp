<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BackupsLayout from './BackupsLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('admin.backups.backups') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <list-search v-if="backups.length > 0" v-model="search" />
    <div class="list-toolbar__actions">
      <va-button id="addRecurring" icon="add" @click="showAddBackup = !showAddBackup">{{ $t('admin.backups.addRecurringBackups') }}</va-button>
    </div>
  </div>

  <va-modal v-model="showAddBackup" no-outside-dismiss no-padding>
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/server/backup_scheduler/recurring', { onSuccess: () => backupScheduled() })">
        <va-card-title>{{ $t('admin.backups.addBackup') }}</va-card-title>
        <va-card-content>
          <va-select v-model="form.recurrence"
            :options="recurrences"
            class="mb-3"
            required-mark
            immediateValidation
            :label="$t('admin.backups.recurrence')"
            value-by="value"
            text-by="text"
            :error-messages="$page.props.errors.recurrence"
            :error="$page.props.errors.recurrence"
            />
          <va-time-input v-model="form.time"
            class="mb-3"
            required-mark
            immediateValidation
            :label="$t('admin.backups.time')"
            :error="$page.props.errors.time"
            :error-messages="$page.props.errors.time"
            />
          <va-input v-model="form.keep_for"
            required-mark
            immediateValidation
            type="number"
            max="120"
            min="1"
            :label="$t('admin.backups.keep')"
            class="mb-3"
            :error="$page.props.errors.keep_for"
            :error-messages="$page.props.errors.keep_for"
            >
            <template #appendInner>
              <va-select
                v-model="form.keep_interval"
                :options="intervals"
                text-by="text"
                value-by="value"
                immediateValidation
                :error="$page.props.errors.keep_interval"
                :error-messages="$page.props.errors.keep_interval"
              />
            </template>
          </va-input>
          <va-select v-model="form.server"
            :options="servers"
            class="mb-3"
            required-mark
            immediateValidation
            :label="$t('admin.backups.server')"
            value-by="id"
            text-by="name"
            :error-messages="$page.props.errors.server"
            :error="$page.props.errors.server"
            />
          <va-select v-model="form.organization"
            :options="organizations"
            class="mb-3"
            immediateValidation
            :label="$t('admin.backups.organizations')"
            value-by="id"
            text-by="name"
            :error-messages="$page.props.errors.organization"
            :error="$page.props.errors.organization"
            />
          <va-select v-model="form.application"
            :options="applications"
            class="mb-3"
            :label="$t('admin.backups.application')"
            immediateValidation
            value-by="id"
            text-by="name"
            :error-messages="$page.props.errors.application"
            :error="$page.props.errors.application"
            />
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" class="mr-2 mb-2" :disabled="form.processing">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <div v-if="backups.length === 0" class="data-table-empty">
    <va-icon name="update" size="2rem" />
    <div>{{ $t('admin.backups.noRecurringBackups') }}</div>
  </div>
  <div v-else-if="filteredBackups.length === 0" class="data-table-empty">
    <va-icon name="search_off" size="2rem" />
    <div>{{ $t('common.noMatches') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('admin.backups.recurrence') }}</th>
          <th>{{ $t('organization.organization') }}</th>
          <th>{{ $t('admin.backups.application') }}</th>
          <th>{{ $t('admin.backups.server') }}</th>
          <th>{{ $t('admin.backups.type') }}</th>
          <th>{{ $t('admin.backups.deleteAfter') }}</th>
          <th>{{ $t('admin.backups.lastScheduledAt') }}</th>
          <th>{{ $t('admin.apps.status') }}</th>
          <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="backup in pagedBackups" :key="backup.id">
          <td>
            <div class="data-table__person">
              <entity-tile icon="update" size="2.25rem" />
              <div class="data-table__stack">
                <span class="data-table__name" style="text-transform: capitalize">{{ backup.recurrence }}</span>
                <span class="data-table__sub">{{ backup.time }}</span>
              </div>
            </div>
          </td>
          <td>
            <template v-if="!backup.organization?.id">—</template>
            <template v-else-if="$page.props.tenancy.single">{{ backup.organization.name }}</template>
            <Link v-else :href="'/admin/organizations/'+backup.organization.id">{{ backup.organization.name }}</Link>
          </td>
          <td>
            <Link v-if="backup.application?.id" :href="'/admin/apps/'+backup.application.id">{{ backup.application.name }}</Link>
            <template v-else>—</template>
          </td>
          <td><Link :href="'/admin/server/servers/'+backup.server.id">{{ backup.server.name }}</Link></td>
          <td>
            <va-chip size="small" outline color="textSecondary">{{ backup.type }}</va-chip>
          </td>
          <td class="data-table__muted data-table__nowrap">{{ backup.delete_after }} {{ backup.delete_interval }}</td>
          <td class="data-table__muted data-table__nowrap">{{ backup.last_scheduled_at || '—' }}</td>
          <td><status-chip :status="backup.status" /></td>
          <td class="data-table__shrink">
            <div class="data-table__actions">
              <Link v-if="backup.status == 'active'" :href="'/admin/server/backup_scheduler/recurring/'+backup.id+'/deactivate'">
                <va-button
                  preset="plain"
                  icon="toggle_on"
                  :title="$t('admin.backups.deactivateRecurring')"
                  :aria-label="$t('admin.backups.deactivateRecurring')"
                />
              </Link>
              <Link v-else :href="'/admin/server/backup_scheduler/recurring/'+backup.id+'/activate'">
                <va-button
                  preset="plain"
                  color="textSecondary"
                  icon="toggle_off"
                  :title="$t('admin.backups.activateRecurring')"
                  :aria-label="$t('admin.backups.activateRecurring')"
                />
              </Link>
              <va-button
                :id="'delete'+backup.id"
                preset="plain"
                color="danger"
                icon="delete"
                :title="$t('common.delete')"
                :aria-label="$t('common.delete')"
                @click="showRemoveBackupModal(backup)"
              />
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="pages" input />

  <va-modal v-model="showRemoveBackup" hide-default-actions :title="$t('admin.backups.removeRecurringTitle')"
    :message="$t('admin.backups.removeRecurringMessage')">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/admin/server/backup_scheduler/recurring/' + removeBackup.id); showRemoveBackup = !showRemoveBackup">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(BackupsLayout, () => page))
  },
  props: {
    backups: Object,
    errors: Object,
    servers: Object,
    applications: Object,
    organizations: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 20,
      search: '',
      removeBackup: {},
      showRemoveBackup: false,
      showAddBackup: false,
      form: useForm({
        recurrence: 'daily',
        date: new Date(),
        time: '',
        keep_for: 1,
        keep_interval: 'backups',
        organization: '',
        server: '',
        application: ''
      }),
      remove: useForm({}),
      recurrences: [
        { value: 'daily', text: this.$t('admin.backups.daily') },
        { value: 'monthly', text: this.$t('admin.backups.monthly') }
      ],
      intervals: [
        { value: 'backups', text: this.$t('admin.backups.backupsInterval') },
        { value: 'days', text: this.$t('admin.backups.daysInterval') },
        { value: 'months', text: this.$t('admin.backups.monthsInterval') }
      ]
    }
  },
  computed: {
    // Every recurring backup whose organization, app, server, type or recurrence has the search in it
    filteredBackups () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.backups
      }

      return this.backups.filter((backup) => [backup.recurrence, backup.type, backup.organization?.name, backup.application?.name, backup.server?.name]
        .some((value) => (value ?? '').toLowerCase().includes(search)))
    },
    pages () {
      return Math.ceil(this.filteredBackups.length / this.pageSize)
    },
    pagedBackups () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.filteredBackups.slice(start, start + this.pageSize)
    }
  },
  watch: {
    // A new search starts on its first page, which always exists
    search () {
      this.curPageValue = 1
    },
    // So does a list that got shorter (the last backup on a page was removed)
    pages (value) {
      if (this.curPageValue > Math.max(1, value)) {
        this.curPageValue = Math.max(1, value)
      }
    }
  },
  methods: {
    showRemoveBackupModal (backup) {
      this.showRemoveBackup = true
      this.removeBackup = backup
    },
    backupScheduled () {
      this.form.reset()
      this.showAddBackup = false
    }
  }
}
</script>
