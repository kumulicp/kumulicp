<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('admin.backups.backups') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.backups.scheduledBackups')"
      :subtitle="$t('admin.backups.backupCount', backups.length)"
      icon="backup"
    >
      <template v-if="backups.length > 0" #actions>
        <list-search v-model="search" />
      </template>
    </settings-header>

    <va-card-content>
      <div v-if="backups.length === 0" class="data-table-empty">
        <va-icon name="backup" size="2rem" />
        <div>{{ $t('admin.backups.noBackupsInSchedule') }}</div>
      </div>
      <div v-else-if="filteredBackups.length === 0" class="data-table-empty">
        <va-icon name="search_off" size="2rem" />
        <div>{{ $t('common.noMatches') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('organization.organization') }}</th>
              <th>{{ $t('admin.apps.appWord') }}</th>
              <th>{{ $t('admin.backups.type') }}</th>
              <th>{{ $t('admin.backups.scheduledAt') }}</th>
              <th>{{ $t('admin.backups.completedAt') }}</th>
              <th>{{ $t('admin.apps.status') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="backup in pagedBackups" :key="backup.id">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="business" size="2.25rem" />
                  <span v-if="$page.props.tenancy.single" class="data-table__name">{{ backup.organization.name }}</span>
                  <Link v-else :href="'/admin/organizations/'+backup.organization.id" class="data-table__name">{{ backup.organization.name }}</Link>
                </div>
              </td>
              <td>{{ backup.app.label }}</td>
              <td>
                <va-chip size="small" outline color="textSecondary">{{ backup.type }}</va-chip>
              </td>
              <td class="data-table__muted data-table__nowrap">{{ backup.scheduled_at }}</td>
              <td class="data-table__muted data-table__nowrap">{{ backup.completed_at || '—' }}</td>
              <td><status-chip :status="backup.status" /></td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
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
    </va-card-content>
  </va-card>

  <va-modal v-model="showRemoveBackup" hide-default-actions :title="$t('admin.backups.removeTitle', { name: removeBackup.scheduled_at })"
    :message="$t('admin.backups.removeMessage', { date: removeBackup.scheduled_at })">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/admin/organizations/'+removeBackup.organization.id+'/backups/'+removeBackup.id); showRemoveBackup = !showRemoveBackup">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    backups: Object,
    scheduler: Object,
    errors: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 20,
      search: '',
      removeBackup: {},
      showRemoveBackup: false,
      remove: useForm({
        backup_scheduler_id: this.scheduler.id
      })
    }
  },
  computed: {
    // Every backup whose organization, app, type or status has the search in it
    filteredBackups () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.backups
      }

      return this.backups.filter((backup) => [backup.organization.name, backup.app.label, backup.type, backup.status]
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
    }
  }
}
</script>
