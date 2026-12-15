<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from './SettingsLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import { router } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('settings.appCatalogs') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <p class="data-table__muted m-0">{{ $t('settings.appCatalogsDescription') }}</p>
  </div>

  <va-alert v-if="!catalog_feature_enabled" id="catalogFeatureOff" color="warning" icon="warning" outline class="mb-4">
    {{ $t('settings.appCatalogsFeatureOff') }}
  </va-alert>

  <div v-if="sources.length === 0" class="data-table-empty">
    <va-icon name="apps" size="2rem" />
    <div>{{ $t('settings.appCatalogsEmpty') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table">
      <thead>
        <tr>
          <th>{{ $t('settings.appCatalogName') }}</th>
          <th>{{ $t('settings.appCatalogSchema') }}</th>
          <th class="data-table__number">{{ $t('settings.appCatalogApps') }}</th>
          <th>{{ $t('settings.appCatalogLastSynced') }}</th>
          <th>{{ $t('settings.appCatalogEnabled') }}</th>
          <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <template v-for="source in sources" :key="source.id">
          <tr :id="`catalog-${source.id}`">
            <td>
              <div class="data-table__person">
                <entity-tile icon="apps" size="2.25rem" />
                <div>
                  <div class="data-table__name">{{ source.name }}</div>
                  <div class="data-table__muted">{{ source.url }}</div>
                </div>
              </div>
            </td>
            <td>
              <va-chip v-if="source.schema" size="small" outline color="textSecondary">{{ source.schema }}</va-chip>
              <va-chip v-else size="small" color="warning" icon="block" class="data-table__nowrap">{{ $t('settings.appCatalogUnsupported') }}</va-chip>
            </td>
            <td class="data-table__number">{{ source.app_count }}</td>
            <td class="data-table__muted data-table__nowrap">
              <va-chip v-if="source.sync_queued_at" size="small" color="info" icon="schedule">{{ $t('settings.appCatalogSyncQueued') }}</va-chip>
              <template v-else>{{ formatDate(source.last_synced_at) || $t('settings.appCatalogNeverSynced') }}</template>
            </td>
            <td>
              <va-switch
                :id="`catalog-enabled-${source.id}`"
                :model-value="source.enabled"
                :aria-label="`${$t('settings.appCatalogEnabled')}: ${source.name}`"
                :disabled="updating === source.id"
                @update:model-value="setEnabled(source, $event)"
              />
            </td>
            <td class="data-table__shrink">
              <va-button
                :id="`catalog-sync-${source.id}`"
                preset="secondary"
                border-color="primary"
                icon="sync"
                :disabled="!canSync(source)"
                :loading="syncing === source.id"
                @click="sync(source)"
              >{{ $t('settings.appCatalogSync') }}</va-button>
            </td>
          </tr>
          <tr v-if="source.last_sync_error" :id="`catalog-error-${source.id}`">
            <td colspan="6">
              <va-alert color="danger" icon="error" outline class="m-0">
                <strong>{{ $t('settings.appCatalogSyncFailed') }}:</strong> {{ source.last_sync_error }}
              </va-alert>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
  </va-scroll-container>
</template>

<script>
export default {
  layout: (h, page) => h(AppLayout, () => h(SettingsLayout, () => page)),
  props: {
    sources: Array,
    catalog_feature_enabled: Boolean,
    errors: Object,
  },
  data () {
    return {
      updating: null,
      syncing: null,
      poller: null,
    }
  },
  computed: {
    anyQueued () {
      return this.sources.some((source) => source.sync_queued_at)
    },
  },
  watch: {
    // A queued sync finishes on a worker, so look again until it has
    anyQueued: {
      immediate: true,
      handler (queued) {
        if (queued && !this.poller) {
          this.poller = setInterval(() => router.reload({ only: ['sources'] }), 5000)
        } else if (!queued && this.poller) {
          clearInterval(this.poller)
          this.poller = null
        }
      },
    },
  },
  beforeUnmount () {
    clearInterval(this.poller)
  },
  methods: {
    canSync (source) {
      return this.catalog_feature_enabled && source.enabled && !!source.schema && !source.sync_queued_at
    },
    setEnabled (source, enabled) {
      this.updating = source.id
      router.put(`/admin/settings/app-catalogs/${source.id}`, { enabled }, {
        preserveScroll: true,
        onFinish: () => { this.updating = null },
      })
    },
    sync (source) {
      this.syncing = source.id
      router.post(`/admin/settings/app-catalogs/${source.id}/sync`, {}, {
        preserveScroll: true,
        onFinish: () => { this.syncing = null },
      })
    },
    formatDate (value) {
      return value ? new Date(value).toLocaleString() : ''
    },
  },
}
</script>
