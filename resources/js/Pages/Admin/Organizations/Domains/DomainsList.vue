<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import OrganizationLayout from '../OrganizationLayout.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ organization.name }} {{ $t('admin.domains.domains') }} - Control Panel</title>
  </Head>
  <div v-if="domains.length === 0" class="data-table-empty">
    <va-icon name="language" size="2rem" />
    <div>{{ $t('admin.organizations.noDomains') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable" id="domainsList">
      <thead>
        <tr>
          <th>{{ $t('admin.domains.domainName') }}</th>
          <th>{{ $t('admin.apps.appWord') }}</th>
          <th>{{ $t('admin.domains.type') }}</th>
          <th>{{ $t('admin.apps.status') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="domain in pagedDomains" :key="domain.id" :id="'domain-' + domain.id">
          <td class="data-table__name">{{ domain.name }}</td>
          <td>
            <Link v-if="domain.app.id" :href="'/admin/organizations/' + organization.id + '/apps/' + domain.app.id">{{ domain.app.name }}</Link>
            <span v-else class="data-table__muted">—</span>
          </td>
          <td class="data-table__muted">{{ domain.type }}</td>
          <td><status-chip :status="domain.status" /></td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="domains.length > pageSize" class="mt-4 justify-center" v-model="curPageValue" :total="domains.length" :direction-links="false" :page-size="pageSize" />
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(OrganizationLayout, () => page))
  },
  props: {
    organization: Object,
    domains: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 10
    }
  },
  computed: {
    pagedDomains () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.domains.slice(start, start + this.pageSize)
    }
  }
}
</script>
