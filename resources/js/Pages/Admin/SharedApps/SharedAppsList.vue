<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link, useForm, router } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.sharedApps.apps') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.sharedApps.sharedApps')"
      :subtitle="enabled ? $t('admin.sharedApps.appCount', apps.length) : ''"
      icon="group_work"
    >
      <template v-if="enabled" #actions>
        <va-button id="createApp" icon="add" @click="showAddApp = !showAddApp">{{ $t('admin.sharedApps.addApp') }}</va-button>
      </template>
    </settings-header>

    <va-card-content v-if="enabled">
      <div v-if="apps.length === 0" class="data-table-empty">
        <va-icon name="group_work" size="2rem" />
        <div>{{ $t('admin.sharedApps.noApps') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('admin.sharedApps.name') }}</th>
              <th>{{ $t('admin.sharedApps.status') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="app in apps" :key="app.id">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="group_work" size="2.25rem" />
                  <Link :href="'/admin/service/shared-apps/'+app.id" class="data-table__name">{{ app.label }}</Link>
                </div>
              </td>
              <td><status-chip :status="app.status" /></td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="pages" input @update:modelValue="changePage" />
    </va-card-content>
    <va-card-content v-else>
      <div class="data-table-empty">
        <va-icon name="group_work" size="2rem" />
        <div>{{ $t('admin.sharedApps.setupPrompt') }}</div>
        <Link href="/admin/service/shared-apps/activate"><va-button>{{ $t('admin.sharedApps.enableSharedApps') }}</va-button></Link>
      </div>
    </va-card-content>
  </va-card>

  <va-modal v-model="showAddApp" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/service/shared-apps')">
        <va-card-title class="m-0"> {{ $t('admin.sharedApps.addApp') }} </va-card-title>
        <va-card-content class="m-0">
          <va-select v-model="form.app"
            :label="$t('admin.sharedApps.availableApps')"
            :options="available_apps"
            id="app"
            value-by="id"
            text-by="name"
            class="mb-3"
            immediateValidation
            :error="$page.props.errors.app"
            :error-messages="$page.props.errors.app"
          />
          <va-select v-if="versionGroups.length"
            v-model="form.version_group_id"
            id="versionGroup"
            :label="$t('admin.plans.versionGroup')"
            :messages="$t('admin.plans.versionGroupCaption')"
            class="mb-3"
            clearable
            value-by="value"
            text-by="text"
            :placeholder="$t('admin.plans.versionGroupDefault')"
            :options="versionGroups"
            :error="!!$page.props.errors.version_group_id"
            :error-messages="$page.props.errors.version_group_id"
          />
          <va-input v-model="form.label"
            id="label"
            required-mark
            immediateValidation
            :label="$t('admin.sharedApps.label')"
            class="mb-3"
            :error="$page.props.errors.label"
            :error-messages="$page.props.errors.label" />
          <va-checkbox v-model="form.externally_managed"
            id="externallyManaged"
            :label="$t('admin.sharedApps.externallyManaged')"
            class="mb-1" />
          <p class="va-text-secondary text-sm">{{ $t('admin.sharedApps.externallyManagedHint') }}</p>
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
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    enabled: Boolean,
    available_apps: Array,
    apps: Object,
    meta: Object,
    errors: Object
  },
  data () {
    return {
      curPageValue: this.meta.page,
      pages: this.meta.pages,
      showAddApp: false,
      form: useForm({
        app: null,
        label: '',
        version_group_id: null,
        externally_managed: false
      })
    }
  },
  computed: {
    versionGroups () {
      return this.available_apps.find(app => app.id === this.form.app)?.version_groups ?? []
    }
  },
  watch: {
    'form.app' () {
      this.form.version_group_id = null
    }
  },
  methods: {
    changePage () {
      const url = location.protocol + '//' + location.host + location.pathname
      router.visit(url + '?page=' + this.curPageValue, { method: 'get', preserveScroll: true })
    }
  }
}
</script>
