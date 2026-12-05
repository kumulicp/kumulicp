<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import OrganizationLayout from '../OrganizationLayout.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.apps.pageTitleShort') }} - Control Panel</title>
  </Head>
  <div v-if="apps.length === 0" class="data-table-empty">
    <va-icon name="apps" size="2rem" />
    <div>{{ $t('admin.organizations.noApps') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable" id="appsList">
      <thead>
        <tr>
          <th>{{ $t('common.name') }}</th>
          <th>{{ $t('admin.versions.version') }}</th>
          <th>{{ $t('admin.apps.domainName') }}</th>
          <th>{{ $t('admin.apps.status') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="app in pagedApps" :key="app.id" :id="'app-' + app.id">
          <td>
            <div class="data-table__person">
              <entity-tile :image="'/images/' + app.app_slug + '.png'" :name="app.app_name" size="2.25rem" />
              <div class="data-table__stack">
                <Link :href="'/admin/organizations/'+organization.id+'/apps/'+app.id" class="data-table__name">{{ app.name }}</Link>
                <span v-if="app.app_name && app.app_name !== app.name" class="data-table__sub">{{ app.app_name }}</span>
              </div>
            </div>
          </td>
          <td class="data-table__muted data-table__nowrap">{{ app.version }}</td>
          <td>
            <a v-if="app.domain.name" :href="'https://' + app.domain.name" target="_blank" rel="noopener">{{ app.domain.name }}</a>
            <span v-else class="data-table__muted">—</span>
          </td>
          <td><status-chip :status="app.status" /></td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="apps.length > pageSize" class="mt-4 justify-center" v-model="curPageValue" :total="apps.length" :direction-links="false" :page-size="pageSize" />
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(OrganizationLayout, () => page))
  },
  props: {
    organization: Object,
    apps: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 10
    }
  },
  computed: {
    pagedApps () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.apps.slice(start, start + this.pageSize)
    }
  }
}
</script>
