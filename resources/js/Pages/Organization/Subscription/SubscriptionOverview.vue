<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BillingSyncNotice from '@/components/BillingSyncNotice.vue'
import OrganizationFilterControl from '@/components/OrganizationFilterControl.vue'
import SettingsColumns from '@/components/SettingsColumns.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import PastInvoices from '@/components/Subscription/PastInvoices.vue'
import UpcomingInvoice from '@/components/Subscription/UpcomingInvoice.vue'
import { Link } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('organization.subscription.planOverview') }} - Control Panel</title>
  </Head>
  <BillingSyncNotice />
  <va-card class="mb-4">
    <settings-header :title="$t('organization.subscription.subscriptionSummary')" icon="receipt_long">
      <template #actions>
        <organization-filter-control :selected="organization_filter" />
      </template>
    </settings-header>

    <va-card-content>
      <upcoming-invoice :upcoming-invoice="upcoming_invoice" />

      <settings-columns>
        <settings-section
          stacked
          icon="corporate_fare"
          :title="$t('organization.subscription.organizationSummary')"
          :description="$t('organization.subscription.organizationSummaryDescription')"
        >
          <va-scroll-container class="data-table-box" horizontal>
            <table class="data-table data-table--hoverable">
              <thead>
                <tr>
                  <th>{{ $t('organization.organization') }}</th>
                  <th>{{ $t('organization.subscription.billed') }}</th>
                  <th class="data-table__number">{{ $t('organization.subscription.total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(organization, index) in organizations" :key="index">
                  <td><Link :href="'/subscription/'+organization.id">{{ organization.name }}</Link></td>
                  <td class="data-table__muted">{{ organization.billing_type ?? '—' }}</td>
                  <td class="data-table__number">${{ organization.total }}</td>
                </tr>
              </tbody>
            </table>
          </va-scroll-container>
        </settings-section>

        <past-invoices :invoices="invoices" />
      </settings-columns>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    organizations: Object,
    organization_filter: Number,
    invoices: {
      type: Array,
      default: () => []
    },
    upcoming_invoice: {
      type: [Object, Array],
      default: () => ({})
    }
  }
}
</script>
