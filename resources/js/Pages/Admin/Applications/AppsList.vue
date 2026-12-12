<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link, useForm, router } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.apps.appsTitle') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.apps.appsTitle')"
      :subtitle="$t('admin.apps.appCount', meta.total)"
      icon="apps"
    >
      <template #actions>
        <list-search id="filterSearch" v-model="selected.search" :placeholder="$t('admin.apps.search')" @update:modelValue="searchChanged" />
        <va-button
          id="rescanApps"
          preset="secondary"
          icon="refresh"
          :title="$t('admin.apps.rescanHint')"
          :disabled="rescanForm.processing"
          :loading="rescanForm.processing"
          @click="rescanForm.post('/admin/apps/rescan')"
        >{{ $t('admin.apps.rescan') }}</va-button>
        <va-button id="createApp" icon="add" @click="showAddApp = !showAddApp">{{ $t('admin.apps.addApp') }}</va-button>
      </template>
    </settings-header>

    <va-card-content>
      <div class="list-toolbar">
        <div class="apps-filters">
          <va-select
            v-model="selected.status"
            id="filterStatus"
            :label="$t('admin.apps.status')"
            :options="statusOptions"
            value-by="value"
            @update:modelValue="applyFilters"
          />
          <va-select
            v-model="selected.source"
            id="filterSource"
            :label="$t('admin.apps.source')"
            :options="filter_options.sources"
            value-by="value"
            clearable
            @update:modelValue="applyFilters"
          />
          <va-select
            v-model="selected.capability"
            id="filterCapability"
            :label="$t('admin.apps.capability')"
            :options="filter_options.capabilities"
            value-by="value"
            clearable
            @update:modelValue="applyFilters"
          />
          <va-select
            v-model="selected.tags"
            id="filterTags"
            :label="$t('admin.apps.filterTags')"
            :options="filter_options.tags"
            value-by="value"
            multiple
            searchable
            clearable
            @update:modelValue="applyFilters"
          />
          <va-button id="resetFilters" preset="secondary" border-color="primary" icon="filter_alt_off" :disabled="isDefault" @click="resetFilters">{{ $t('admin.apps.resetFilters') }}</va-button>
        </div>
      </div>

      <div v-if="apps.length === 0" class="data-table-empty">
        <va-icon name="apps" size="2rem" />
        <div>{{ $t('admin.apps.noApps') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('common.name') }}</th>
              <th>{{ $t('admin.apps.source') }}</th>
              <th>{{ $t('admin.apps.tags') }}</th>
              <th>{{ $t('admin.apps.status') }}</th>
              <th>{{ $t('admin.apps.version') }}</th>
              <th>{{ $t('admin.apps.chartVersion') }}</th>
              <th>{{ $t('admin.apps.updatesAvailable') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="app in apps" :key="app.slug">
              <td>
                <div class="data-table__person">
                  <entity-tile :image="'/images/'+app.slug+'.png'" :name="app.name" size="2.25rem" />
                  <Link :href="'/admin/apps/'+app.slug" class="data-table__name">{{ app.name }}</Link>
                </div>
              </td>
              <td class="data-table__muted">{{ app.source }}</td>
              <td>
                <div class="data-table__chips">
                  <va-chip v-for="tag in app.tags" :key="tag" size="small" outline color="textSecondary">{{ tag }}</va-chip>
                  <span v-if="!app.tags || app.tags.length === 0" class="data-table__muted">—</span>
                </div>
              </td>
              <td><status-chip :status="app.status" /></td>
              <td>
                <div v-for="version in app.versions" :key="'version-' + version.id">{{ version.version }}</div>
              </td>
              <td class="data-table__muted">
                <div v-for="version in app.versions" :key="'chart-' + version.id">{{ version.chart_version }}</div>
              </td>
              <td>
                <div v-for="version in app.versions" :key="'updates-' + version.id" class="data-table__chips">
                  <template v-if="version.updates">
                    <va-chip v-if="version.updates.image" size="small" color="success">{{ $t('admin.versions.imageBadge', { latest: version.updates.image }) }}</va-chip>
                    <va-chip v-for="image in version.updates.images" :key="image.key" size="small" color="success">{{ $t('admin.versions.otherImageBadge', { image: image.label, latest: image.latest }) }}</va-chip>
                    <va-chip v-if="version.updates.chart" size="small" color="success">{{ $t('admin.versions.chartBadge', { latest: version.updates.chart }) }}</va-chip>
                    <va-chip v-if="version.updates.chart_incompatible" size="small" color="warning">{{ $t('admin.versions.chartBlockedBadge', { latest: version.updates.chart_incompatible.version }) }}</va-chip>
                    <va-chip v-if="version.updates.image_error || version.updates.images_errors.length || version.updates.chart_error" size="small" color="danger">{{ $t('admin.versions.checkFailedBadge') }}</va-chip>
                    <span v-if="!version.updates.image && !version.updates.images.length && !version.updates.chart && !version.updates.chart_incompatible && !version.updates.image_error && !version.updates.images_errors.length && !version.updates.chart_error" class="data-table__muted">{{ $t('admin.versions.upToDate') }}</span>
                  </template>
                  <span v-else class="data-table__muted">{{ $t('admin.versions.notChecked') }}</span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="pages" input @update:modelValue="changePage" />
    </va-card-content>
  </va-card>

  <va-modal v-model="showAddApp" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/apps')">
        <va-card-title class="m-0">{{ $t('admin.apps.addApp') }}</va-card-title>
        <va-card-content class="m-0">
          <va-input v-model="form.name"
            immediateValidation
            id="name"
            required-mark
            :label="$t('common.name')"
            class="mb-3"
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name" />
          <va-input v-model="form.slug"
            immediateValidation
            id="slug"
            required-mark
            :label="$t('organization.slug')"
            class="mb-3"
            :error="$page.props.errors.slug"
            :error-messages="$page.props.errors.slug" />
          <va-input v-model="form.category"
            id="category"
            required-mark
            immediateValidation
            :label="$t('admin.apps.category')"
            class="mb-3"
            :error="$page.props.errors.category"
            :error-messages="$page.props.errors.category" />
          <va-input v-model="form.description"
            id="description"
            required-mark
            immediateValidation
            :label="$t('admin.apps.description')"
            class="mb-3"
            :error="$page.props.errors.description"
            :error-messages="$page.props.errors.description" />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="form.processing" id="submit" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>
</template>

<script lang="ts">
const STORAGE_KEY = 'admin.apps.filters'
const DEFAULT_FILTERS = { search: '', status: 'enabled', source: '', tags: [], capability: '' }

export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    apps: Object,
    meta: Object,
    filters: Object,
    filter_options: Object,
    errors: Object
  },
  data () {
    return {
      curPageValue: this.meta.page,
      pageSize: 20,
      showAddApp: false,
      rescanForm: useForm({}),
      selected: { ...this.filters, tags: [...this.filters.tags] },
      statusOptions: [
        { value: 'enabled', text: this.$t('admin.apps.filterStatusEnabled') },
        { value: 'disabled', text: this.$t('admin.apps.filterStatusDisabled') },
        { value: 'all', text: this.$t('admin.apps.filterStatusAll') }
      ],
      searchTimer: null,
      form: useForm({
        name: '',
        slug: '',
        description: '',
        category: ''
      })
    }
  },
  computed: {
    pages () {
      return this.meta.pages
    },
    isDefault () {
      return JSON.stringify(this.normalized(this.selected)) === JSON.stringify(this.normalized(DEFAULT_FILTERS))
    }
  },
  watch: {
    'meta.page' (page) {
      this.curPageValue = page
    }
  },
  mounted () {
    // Coming in with no filters in the URL restores the last ones used
    const hasUrlFilters = Object.keys(this.$page.props.ziggy?.query ?? {}).some(key => key !== 'page')
    const saved = hasUrlFilters ? null : this.savedFilters()

    if (saved && JSON.stringify(this.normalized(saved)) !== JSON.stringify(this.normalized(this.selected))) {
      this.selected = saved
      this.visit(false)
    }
  },
  beforeUnmount () {
    clearTimeout(this.searchTimer)
  },
  methods: {
    normalized (filters) {
      return {
        search: (filters.search ?? '').trim(),
        status: filters.status || DEFAULT_FILTERS.status,
        source: filters.source || '',
        capability: filters.capability || '',
        tags: [...(filters.tags ?? [])].sort()
      }
    },
    savedFilters () {
      try {
        const saved = JSON.parse(localStorage.getItem(STORAGE_KEY))
        return saved && typeof saved === 'object' ? this.normalized(saved) : null
      } catch {
        return null
      }
    },
    query (page = null) {
      const filters = this.normalized(this.selected)
      const query = {}

      if (filters.search) query.search = filters.search
      if (filters.status !== DEFAULT_FILTERS.status) query.status = filters.status
      if (filters.source) query.source = filters.source
      if (filters.capability) query.capability = filters.capability
      if (filters.tags.length) query.tags = filters.tags
      if (page && page > 1) query.page = page

      return query
    },
    visit (remember = true, page = null) {
      if (remember) {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(this.normalized(this.selected)))
      }

      router.get('/admin/apps', this.query(page), { preserveState: true, preserveScroll: true, replace: true })
    },
    applyFilters () {
      this.curPageValue = 1
      this.visit()
    },
    searchChanged () {
      clearTimeout(this.searchTimer)
      this.searchTimer = setTimeout(this.applyFilters, 300)
    },
    resetFilters () {
      this.selected = { ...DEFAULT_FILTERS, tags: [] }
      this.applyFilters()
    },
    changePage () {
      this.visit(false, this.curPageValue)
    }
  }
}
</script>

<style lang="scss">
  // The filters share a row, each as wide as it needs to be, and wrap on a narrow screen
  .apps-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.75rem;
    width: 100%;

    .va-select {
      flex: 1 1 11rem;
      min-width: 11rem;
      max-width: 18rem;
    }
  }
</style>
