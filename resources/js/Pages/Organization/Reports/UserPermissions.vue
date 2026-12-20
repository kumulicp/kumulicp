<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import UserAvatar from '@/components/UserAvatar.vue'
import kumuliLogo from '@/components/icons/KumuliLogo.png'

interface ReportApp {
  id: number | string
  name: string
  slug: string | null
}

interface ReportEntry {
  app: number | string
  access_type: string | null
  roles: string[]
}

interface ReportUser {
  id: string
  name: string
  email: string | null
  links: { show: string }
  entries: ReportEntry[]
}

interface Report {
  apps: ReportApp[]
  access_types: { value: string; text: string }[]
  users: ReportUser[]
}

const props = defineProps<{ report: Report }>()

const CONTROL_PANEL = 'control_panel'
const pageSize = 25

const search = ref('')
const app = ref<number | string | null>(null)
const accessType = ref<string | null>(null)
const currentPage = ref(1)

// A cleared select is an empty string or null, depending on how it was cleared
const isSet = (value: unknown) => value !== null && value !== undefined && value !== ''

const appsById = computed(() => new Map(props.report.apps.map((item) => [item.id, item])))
const appOptions = computed(() => props.report.apps.map((item) => ({ value: item.id, text: item.name })))
const accessTypeLabels = computed(() => Object.fromEntries(props.report.access_types.map((item) => [item.value, item.text])))

// The control panel has no access types, so choosing one next to it could only show nothing
const accessTypeDisabled = computed(() => app.value === CONTROL_PANEL)
const filtering = computed(() => isSet(app.value) || isSet(accessType.value))

// Whoever matches the search, with only the access that matches the filters: someone with nothing left
// to show is left out, as they would be an empty row under a filter
const rows = computed(() => {
  const term = search.value.trim().toLowerCase()

  return props.report.users
    .filter((user) => term === '' || [user.name, user.id, user.email].some((value) => (value ?? '').toLowerCase().includes(term)))
    .map((user) => ({
      ...user,
      entries: user.entries.filter((entry) => (!isSet(app.value) || entry.app === app.value)
        && (!isSet(accessType.value) || entry.access_type === accessType.value)),
    }))
    .filter((user) => !filtering.value || user.entries.length > 0)
})

const pages = computed(() => Math.ceil(rows.value.length / pageSize))
const pagedRows = computed(() => rows.value.slice((currentPage.value - 1) * pageSize, currentPage.value * pageSize))

// A new search or filter starts on its first page, which always exists
watch([search, app, accessType], () => {
  currentPage.value = 1
})

// Picking the control panel leaves nothing an access type could match
watch(app, (value) => {
  if (value === CONTROL_PANEL) {
    accessType.value = null
  }
})

const clearFilters = () => {
  app.value = null
  accessType.value = null
}
</script>

<template>
  <Head>
    <title>{{ $t('organization.reports.userPermissions.title') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('organization.reports.userPermissions.title')"
      :subtitle="$t('organization.users.userCount', rows.length)"
      icon="admin_panel_settings"
    >
      <template #actions>
        <list-search v-model="search" :placeholder="$t('organization.users.searchUsers')" />
      </template>
    </settings-header>

    <va-card-content>
      <div class="list-toolbar">
        <div class="report-filters">
          <va-select
            id="appFilter"
            v-model="app"
            class="report-filters__select"
            :label="$t('organization.reports.userPermissions.app')"
            :placeholder="$t('organization.reports.userPermissions.allApps')"
            :options="appOptions"
            value-by="value"
            text-by="text"
            clearable
          />
          <va-select
            id="accessTypeFilter"
            v-model="accessType"
            class="report-filters__select"
            :label="$t('organization.users.accessType')"
            :placeholder="$t('organization.reports.userPermissions.allAccessTypes')"
            :options="report.access_types"
            :disabled="accessTypeDisabled"
            value-by="value"
            text-by="text"
            clearable
          />
          <va-button v-if="filtering" id="clearFilters" preset="plain" icon="filter_alt_off" @click="clearFilters">
            {{ $t('organization.reports.userPermissions.clearFilters') }}
          </va-button>
        </div>
      </div>

      <div v-if="rows.length === 0" class="data-table-empty">
        <va-icon name="person_search" size="2rem" />
        <div>{{ $t('organization.reports.userPermissions.noMatches') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('organization.reports.userPermissions.user') }}</th>
              <th>{{ $t('organization.users.permissions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="user in pagedRows" :key="user.id">
              <td>
                <div class="data-table__person">
                  <user-avatar :name="user.name" size="2.25rem" />
                  <div class="data-table__stack">
                    <Link :href="user.links.show" class="data-table__name">{{ user.name }}</Link>
                    <span v-if="user.email" class="data-table__sub">{{ user.email }}</span>
                  </div>
                </div>
              </td>
              <td>
                <div v-if="user.entries.length > 0" class="permission-lines">
                  <div v-for="entry in user.entries" :key="entry.app" class="permission-line">
                    <div class="permission-line__app">
                      <entity-tile v-if="appsById.get(entry.app)?.slug" :image="'/images/' + appsById.get(entry.app)?.slug + '.png'" :name="appsById.get(entry.app)?.name" size="1.75rem" />
                      <entity-tile v-else :image="kumuliLogo" :name="appsById.get(entry.app)?.name" size="1.75rem" />
                      <span>{{ appsById.get(entry.app)?.name }}</span>
                    </div>
                    <va-chip v-if="entry.access_type" size="small" outline color="textSecondary">{{ accessTypeLabels[entry.access_type] ?? entry.access_type }}</va-chip>
                    <div class="data-table__chips">
                      <va-chip v-for="role in entry.roles" :key="role" size="small" outline>{{ role }}</va-chip>
                    </div>
                  </div>
                </div>
                <va-chip v-else size="small" outline color="textSecondary">{{ $t('organization.users.noAccess') }}</va-chip>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="pages > 1" v-model="currentPage" class="mt-4 justify-center" :pages="pages" input />
    </va-card-content>
  </va-card>
</template>

<style lang="scss">
  .report-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;

    &__select {
      width: 14rem;
      max-width: 100%;
    }
  }

  .permission-lines {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .permission-line {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 0.75rem;

    &__app {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      min-width: 12rem;
      font-weight: 600;
    }
  }
</style>
