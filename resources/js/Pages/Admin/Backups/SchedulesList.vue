<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BackupsLayout from './BackupsLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import { Link, useForm, router } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('admin.backups.backups') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <p class="data-table__muted m-0">{{ $t('admin.backups.scheduleCount', meta.total) }}</p>
    <div class="list-toolbar__actions">
      <va-button id="addBackup" icon="add" @click="showAddBackup = !showAddBackup">{{ $t('admin.backups.addBackup') }}</va-button>
    </div>
  </div>

  <va-modal v-model="showAddBackup" no-outside-dismiss no-padding>
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/server/backup_scheduler', { onSuccess: () => backupScheduled() })">
        <va-card-title>{{ $t('admin.backups.addBackup') }}</va-card-title>
        <va-card-content>
          <va-date-input v-model="form.date"
            required-mark
            immediateValidation
            :label="$t('admin.backups.date')"
            class="w-48 mb-3"
            :error="$page.props.errors.date"
            :error-messages="$page.props.errors.date"
            @update:modelValue="updateDateTime()"
            />
          <va-time-input v-model="form.time"
            class="w-28 mb-3"
            required-mark
            immediateValidation
            :label="$t('admin.backups.time')"
            :error="$page.props.errors.time"
            :error-messages="$page.props.errors.time"
            @update:modelValue="updateDateTime()"
            />
          <va-input v-model="form.keep_for"
            required-mark
            immediateValidation
            type="number"
            max="120"
            min="1"
            :label="$t('admin.backups.keepFor')"
            class="mb-3"
            :error="$page.props.errors.keep_for"
            :error-messages="$page.props.errors.keep_for"
            >
            <template #appendInner>
              {{ $t('admin.backups.days') }}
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
            :label="$t('admin.backups.organizations')"
            immediateValidation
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
    <va-icon name="backup" size="2rem" />
    <div>{{ $t('admin.backups.noScheduledBackups') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('admin.backups.scheduledAt') }}</th>
          <th class="data-table__number">{{ $t('admin.backups.appsToBackup') }}</th>
          <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="backup in backups" :key="backup.id">
          <td>
            <div class="data-table__person">
              <entity-tile icon="event" size="2.25rem" />
              <Link :href="'/admin/server/backup_scheduler/'+backup.id" class="data-table__name">{{ backup.scheduled_at }}</Link>
            </div>
          </td>
          <td class="data-table__number">{{ backup.apps }}</td>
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

  <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="meta.pages" input @update:modelValue="changePage" />

  <va-modal v-model="showRemoveBackup" hide-default-actions :title="$t('admin.backups.removeTitle', { name: removeBackup.scheduled_at })"
    :message="$t('admin.backups.removeMessage', { date: removeBackup.scheduled_at })">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/admin/server/backup_scheduler/'+removeBackup.id); showRemoveBackup = !showRemoveBackup">{{ $t('common.delete') }}</va-button>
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
    organizations: Object,
    meta: Object
  },
  data () {
    return {
      curPageValue: this.meta.page,
      removeBackup: {},
      showRemoveBackup: false,
      showAddBackup: false,
      form: useForm({
        date: new Date(),
        time: '',
        date_time: new Date(),
        keep_for: 1,
        organization: '',
        server: '',
        application: ''
      }),
      remove: useForm({})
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
    },
    updateDateTime () {
      const date = new Intl.DateTimeFormat('en-US').format(this.form.date)
      const time = [this.form.time.getHours(), this.form.time.getMinutes(), this.form.time.getSeconds()]
      this.form.date_time = new Date(date + ' ' + time.join(':'))
    },
    changePage () {
      const url = location.protocol + '//' + location.host + location.pathname
      router.visit(url + '?page=' + this.curPageValue, { method: 'get', preserveScroll: true })
    }
  }
}
</script>
