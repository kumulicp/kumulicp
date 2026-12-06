<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link, router } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.organizations.organizations') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.organizations.organizations')"
      :subtitle="$t('admin.organizations.organizationCount', meta.total)"
      icon="business"
    />

    <va-card-content>
      <div v-if="organizations.length === 0" class="data-table-empty">
        <va-icon name="business" size="2rem" />
        <div>{{ $t('admin.organizations.noOrganizations') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('admin.organizations.name') }}</th>
              <th>{{ $t('admin.organizations.contactName') }}</th>
              <th>{{ $t('admin.organizations.status') }}</th>
              <th>{{ $t('admin.organizations.outOfDate') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="organization in organizations" :key="organization.id">
              <td>
                <div class="data-table__person">
                  <entity-tile :icon="organization.is_suborg ? 'account_tree' : 'business'" size="2.25rem" />
                  <div class="data-table__stack">
                    <Link :href="'/admin/organizations/'+organization.id" class="data-table__name">{{ organization.name }}</Link>
                    <span v-if="organization.is_suborg" class="data-table__sub">{{ $t('admin.organizations.suborganization') }}</span>
                  </div>
                </div>
              </td>
              <td>
                <div class="data-table__stack">
                  <span>{{ organization.contact_name }}</span>
                  <a v-if="organization.contact_email" :href="'mailto:'+organization.contact_email" class="data-table__sub">{{ organization.contact_email }}</a>
                </div>
              </td>
              <td><status-chip :status="organization.status" /></td>
              <td>
                <div class="data-table__chips">
                  <Link v-if="organization.out_of_date > 0" :href="'/admin/organizations/'+organization.id" :id="'outOfDate-'+organization.id">
                    <va-chip size="small" color="warning">{{ $t('admin.updates.appInstances', { count: organization.out_of_date }) }}</va-chip>
                  </Link>
                  <Link v-if="organization.subscription_out_of_date" :href="'/admin/organizations/'+organization.id" :id="'subscriptionOutOfDate-'+organization.id">
                    <va-chip size="small" color="warning">{{ $t('admin.updates.subscription') }}</va-chip>
                  </Link>
                  <span v-if="!(organization.out_of_date > 0) && !organization.subscription_out_of_date" class="data-table__muted">—</span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="meta.pages" input @update:modelValue="changePage" />
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    organizations: Object,
    meta: Object
  },
  data () {
    return {
      curPageValue: this.meta.page
    }
  },
  methods: {
    // The server sends one page at a time
    changePage () {
      const url = location.protocol + '//' + location.host + location.pathname
      router.visit(url + '?page=' + this.curPageValue, { method: 'get', preserveScroll: true })
    }
  }
}
</script>
