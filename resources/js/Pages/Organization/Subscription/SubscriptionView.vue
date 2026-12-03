<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BillingSyncNotice from '@/components/BillingSyncNotice.vue'
import SettingsColumns from '@/components/SettingsColumns.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import PastInvoices from '@/components/Subscription/PastInvoices.vue'
import UpcomingInvoice from '@/components/Subscription/UpcomingInvoice.vue'

</script>

<template>
  <Head>
    <title>{{ $t('organization.subscription.planOverview') }} - Control Panel</title>
  </Head>
  <BillingSyncNotice />
  <va-card class="mb-4">
    <settings-header
      :title="organization?.name ?? $t('organization.subscription.subscriptionSummary')"
      :subtitle="organization?.name ? $t('organization.subscription.subscriptionSummary') : ''"
      icon="receipt_long"
    />

    <va-card-content>
      <upcoming-invoice :upcoming-invoice="upcoming_invoice" />

      <settings-columns>
        <settings-section
          stacked
          icon="request_quote"
          :title="$t('organization.subscription.invoiceSummary')"
          :description="$t('organization.subscription.invoiceSummaryDescription')"
        >
          <div v-for="(item, index) in stats" :key="index" class="invoice-group">
            <div class="invoice-group__header">
              <span class="invoice-group__name">{{ item.name }}</span>
              <span v-if="item.notice" class="invoice-group__notice">
                <va-icon name="hourglass_top" size="1rem" />
                {{ item.notice }}
              </span>
            </div>
            <va-scroll-container class="data-table-box" horizontal>
              <table class="data-table data-table--hoverable">
                <thead>
                  <tr>
                    <th>{{ $t('organization.subscription.description') }}</th>
                    <th class="data-table__number">{{ $t('organization.subscription.quantity') }}</th>
                    <th class="data-table__number">{{ $t('admin.plans.price') }}</th>
                    <th>{{ $t('organization.subscription.forEvery') }}</th>
                    <th class="data-table__number">{{ $t('organization.subscription.total') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(stat, statIndex) in item.stats" :key="statIndex">
                    <td>{{ stat.label }}</td>
                    <td class="data-table__number">{{ stat.quantity }}</td>
                    <td class="data-table__number"><span v-if="stat.price">$</span>{{ stat.price }}</td>
                    <td class="data-table__muted">{{ stat.unit }}</td>
                    <td class="data-table__number">${{ stat.total_price }}</td>
                  </tr>
                </tbody>
              </table>
            </va-scroll-container>
          </div>
          <div v-if="discount?.type === 'amount' || discount?.type === 'percent'" class="invoice-discount">
            <va-icon name="sell" size="1.25rem" color="success" />
            <span>{{ $t('organization.subscription.discount') }}</span>
            <b>{{ discount.amount }}</b>
          </div>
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
    organization: Object,
    stats: {
      type: Array,
      default: () => []
    },
    invoices: {
      type: Array,
      default: () => []
    },
    upcoming_invoice: {
      type: [Object, Array],
      default: () => ({})
    },
    discount: {
      type: [Object, Array],
      default: () => ({})
    }
  }
}
</script>

<style lang="scss">
  .invoice-group {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;

    &__header {
      display: flex;
      flex-wrap: wrap;
      align-items: baseline;
      justify-content: space-between;
      gap: 0.25rem 1rem;
    }

    &__name {
      font-weight: 600;
      color: var(--va-text-primary);
    }

    &__notice {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      font-size: 0.875rem;
      color: var(--va-info);
    }
  }

  .invoice-discount {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem 1rem;
    border: 1px solid color-mix(in srgb, var(--va-success) 40%, transparent);
    border-radius: 0.75rem;
    background: color-mix(in srgb, var(--va-success) 6%, transparent);
  }
</style>
