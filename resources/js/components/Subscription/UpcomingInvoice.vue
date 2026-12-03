<script setup lang="ts">
import { computed } from 'vue'
import SettingsSection from '@/components/SettingsSection.vue'

/*
 * The next invoice as three tiles: amount due, due date and the subscription's status. Empty (an array,
 * once it is JSON) when there is no billing account to ask, and then each tile shows a dash.
 */
const props = defineProps({
  upcomingInvoice: {
    type: [Object, Array],
    default: () => ({}),
  },
})

// A colour and an icon for the status, so it never reads by colour alone
const statusStyles: Record<string, { color: string, icon: string }> = {
  active: { color: 'success', icon: 'check_circle' },
  trial_period: { color: 'info', icon: 'hourglass_top' },
  grace_period: { color: 'warning', icon: 'schedule' },
  ended: { color: 'danger', icon: 'cancel' },
}

const invoice = computed(() => (Array.isArray(props.upcomingInvoice) ? {} : props.upcomingInvoice) as Record<string, string | undefined>)
const status = computed(() => statusStyles[invoice.value.status_key ?? ''] ?? { color: 'primary', icon: 'info' })
</script>

<template>
  <settings-section stacked icon="event" :title="$t('organization.subscription.upcomingInvoice')">
    <div class="stat-tiles">
      <div class="stat-tile">
        <div class="stat-tile__label">{{ $t('organization.subscription.amountDue') }}</div>
        <div class="stat-tile__value">{{ invoice.amount_due ?? '—' }}</div>
      </div>
      <div class="stat-tile">
        <div class="stat-tile__label">{{ $t('organization.subscription.dueDate') }}</div>
        <div class="stat-tile__value">{{ invoice.due_date ?? '—' }}</div>
      </div>
      <div class="stat-tile">
        <div class="stat-tile__label">{{ $t('organization.subscription.subscriptionStatus') }}</div>
        <div class="stat-tile__value">
          <va-chip v-if="invoice.status" :color="status.color" :icon="status.icon">
            {{ invoice.status }}
          </va-chip>
          <template v-else>—</template>
        </div>
      </div>
    </div>
    <p class="stat-tiles-note">
      <va-icon name="info" size="1rem" />
      <span>{{ $t('organization.subscription.paymentNote') }}</span>
    </p>
  </settings-section>
</template>

<style lang="scss">
  .stat-tiles {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;

    @media (min-width: 768px) {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }

  .stat-tile {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
    padding: 1.25rem 1.5rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;

    &__label {
      font-size: 0.875rem;
      font-weight: 600;
      color: var(--va-text-secondary);
    }

    &__value {
      display: flex;
      align-items: center;
      min-height: 2.5rem;
      font-size: 1.875rem;
      font-weight: 600;
      line-height: 1.2;
      font-variant-numeric: tabular-nums;
      color: var(--va-text-primary);
    }
  }

  .stat-tiles-note {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
    margin: 0;
    font-size: 0.875rem;
    color: var(--va-text-secondary);

    .va-icon {
      margin-top: 0.125rem;
    }
  }
</style>
