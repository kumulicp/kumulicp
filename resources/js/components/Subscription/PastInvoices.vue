<script setup lang="ts">
import SettingsSection from '@/components/SettingsSection.vue'

/*
 * The most recent invoices: the date downloads it, then the amount and whether it was paid.
 */
defineProps({
  invoices: {
    type: Array as () => Array<{ created: string, total: string, status: string, paid?: boolean, download: string }>,
    default: () => [],
  },
})
</script>

<template>
  <settings-section
    stacked
    icon="history"
    :title="$t('organization.subscription.pastInvoices')"
    :description="$t('organization.subscription.pastInvoicesDescription')"
  >
    <div v-if="invoices.length === 0" class="data-table-empty">
      <va-icon name="receipt_long" size="2rem" />
      <div>{{ $t('organization.subscription.noInvoices') }}</div>
    </div>
    <va-scroll-container v-else class="data-table-box" horizontal>
      <table class="data-table data-table--hoverable">
        <tbody>
          <tr v-for="(invoice, index) in invoices" :key="index">
            <td>
              <a :href="invoice.download" class="past-invoices__download">
                <va-icon name="download" size="1rem" />
                {{ invoice.created }}
              </a>
            </td>
            <td class="data-table__number">{{ invoice.total }}</td>
            <td class="data-table__shrink">
              <va-chip
                size="small"
                :color="invoice.paid ? 'success' : 'warning'"
                :icon="invoice.paid ? 'check_circle' : 'schedule'"
              >
                {{ invoice.status }}
              </va-chip>
            </td>
          </tr>
        </tbody>
      </table>
    </va-scroll-container>
  </settings-section>
</template>

<style lang="scss">
  .past-invoices__download {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    white-space: nowrap;
  }
</style>
