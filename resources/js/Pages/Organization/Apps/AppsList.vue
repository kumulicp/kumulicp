<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppStatusIcon from '@/components/App/AppStatusIcon.vue'
import EntityTile from '@/components/EntityTile.vue'
import OrganizationFilterControl from '@/components/OrganizationFilterControl.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link, useForm, router } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('organization.apps.appsTitle') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('organization.apps.appsTitle')"
      :subtitle="$t('organization.apps.appCount', apps.length)"
      icon="apps"
    >
      <template #actions>
        <organization-filter-control :selected="organization_filter" />
        <Link v-if="$page.props.auth.status !== 'deactivated'" href="/discover"><va-button icon="explore">{{ $t('organization.apps.discoverMore') }}</va-button></Link>
      </template>
    </settings-header>

    <va-card-content>
      <div v-if="apps.length === 0" class="data-table-empty">
        <va-icon name="apps" size="2rem" />
        <div>{{ $t('organization.apps.noAppsInOrganization') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('admin.apps.appWord') }}</th>
              <th v-if="multiple_orgs">{{ $t('organization.organization') }}</th>
              <th v-if="$page.props.auth.status !== 'deactivated'" class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="app in apps" :key="app.id">
              <td>
                <div class="data-table__person">
                  <entity-tile :image="'/images/'+app.slug+'.png'" :name="app.name">
                    <template #badge>
                      <app-status-icon :status="app.status" :maintenance="app.maintenance" />
                    </template>
                  </entity-tile>
                  <div class="data-table__stack">
                    <Link v-if="isOpen(app)" :href="'/apps/'+app.id+'/edit'" class="data-table__name">{{ app.name }}</Link>
                    <span v-else class="data-table__name">{{ app.name }}</span>
                    <Link v-if="app.manage_url" :id="'manage-'+app.id" :href="app.manage_url" class="data-table__sub">
                      {{ $t('organization.apps.manage') }}
                    </Link>
                    <span v-if="app.maintenance && app.status === 'active'" :id="'maintenance-'+app.id" class="data-table__sub">
                      {{ $t('organization.apps.maintenanceMode') }}
                    </span>
                    <span v-for="(task, index) in app.tasks" :key="index" class="data-table__sub">
                      {{ task.description }}
                    </span>
                  </div>
                </div>
              </td>
              <td v-if="multiple_orgs" class="data-table__muted">{{ app.organization.name }}</td>
              <td v-if="$page.props.auth.status !== 'deactivated'" class="data-table__shrink">
                <div class="data-table__actions">
                  <template v-if="isOpen(app)">
                    <a v-if="app.address && app.has_admin_address" :href="app.address" target="_blank">
                      <va-button
                        preset="plain"
                        icon="open_in_new"
                        :title="$t('organization.apps.visitWebsite')"
                        :aria-label="$t('organization.apps.visitWebsite')"
                      />
                    </a>
                    <a v-else-if="app.address" :href="app.address" target="_blank">
                      <va-button
                        preset="plain"
                        icon="login"
                        :title="$t('organization.apps.loginToApp')"
                        :aria-label="$t('organization.apps.loginToApp')"
                      />
                    </a>
                    <a v-if="app.has_admin_address" :href="app.admin_address" target="_blank">
                      <va-button
                        preset="plain"
                        icon="login"
                        :title="$t('organization.apps.loginToApp')"
                        :aria-label="$t('organization.apps.loginToApp')"
                      />
                    </a>
                  </template>
                  <va-button
                    preset="plain"
                    color="danger"
                    icon="power_settings_new"
                    :disabled="deactivated_statuses.includes(app.status)"
                    :title="$t('plan.deactivate')"
                    :aria-label="$t('plan.deactivate')"
                    @click="deactivateApp(app)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>
    </va-card-content>
  </va-card>
  <va-modal v-model="showDeactivateModal" hide-default-actions>
    <template #content>
      <va-card-title class="m-0"> {{ $t('organization.apps.deactivateTitle', { name: appToDeactivate.name }) }} </va-card-title>
      <va-card-content class="m-0">
        <p class="va-p mb-2">{{ $t('messages.deactivate', {app: appToDeactivate.name}) }}</p>
        <p class="va-p mb-2 va-text-bold">{{ $t('messages.typeToDeactivate', {app: appToDeactivate.name}) }}</p>
        <va-input v-model="deactivateName" required-mark class="mt-3" />
      </va-card-content>
      <va-card-actions align="right" class="">
        <va-button color="backgroundSecondary" @click="showDeactivateModal = false">
          {{ $t('common.cancel') }}
        </va-button>
        <va-button id="deactivate" color="danger"
          :disabled="deactivateName !== appToDeactivate.name"
          @click="deactivate.delete('/apps/'+appToDeactivate.id); showDeactivateModal = !showDeactivateModal">
            {{ $t('plan.deactivate') }}
        </va-button>
      </va-card-actions>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    apps: Object,
    multiple_orgs: Boolean,
    organization_filter: Number
  },
  data () {
    return {
      deactivated_statuses: ['activating', 'deactivated', 'deactivating', 'deleting', 'updating'],
      showDeactivateModal: false,
      appToDeactivate: {
        name: ''
      },
      deactivateName: '',
      deactivate: useForm({}),
      interval: ''
    }
  },
  mounted () {
    this.interval = setInterval(this.updateApps, 30000)
  },
  unmounted () {
    clearInterval(this.interval)
  },
  methods: {
    // An app that can be opened and changed: not one that is being set up, updated or taken away
    isOpen (app) {
      return this.$page.props.auth.status !== 'deactivated' && !this.deactivated_statuses.includes(app.status)
    },
    deactivateApp (app) {
      this.showDeactivateModal = true
      this.appToDeactivate = app
    },
    updateApps () {
      router.reload({ only: ['apps'] })
    }
  }
}
</script>
