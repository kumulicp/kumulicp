<script setup lang="ts">

const formatter = new Intl.NumberFormat('en-US', {
  style: 'currency',
  currency: 'USD'

  // These options are needed to round to whole numbers if that's what you want.
  // minimumFractionDigits: 0, // (this suffices for whole numbers, but will print 2500.10 as $2,500.1)
  // maximumFractionDigits: 0, // (causes 2500.99 to be printed as $2,501)
})
</script>
<template>
  <va-card class="pricing-card mb-4">
    <div class="pricing-card__header">
      <va-icon name="sell" size="1.25rem" />
      <h2 class="pricing-card__title">{{ $t('pricing.pricing') }}</h2>
    </div>
    <va-card-content>
      <section v-for="(price, index) in prices" :key="index" class="pricing-group">
        <div class="pricing-group__name">{{ price.name }}</div>
        <div v-if="price.notice" class="trial-notice">{{ price.notice }}</div>
        <ul class="pricing-group__lines">
          <li v-for="(stat, statIndex) in price.stats" :key="statIndex" class="pricing-group__line">
            <span>{{ stat.label }}</span>
            <span class="pricing-group__amount">
              {{ formatter.format(stat.price) }}<span v-if="stat.unit" class="pricing-group__unit"> / {{ stat.unit }}</span>
            </span>
          </li>
        </ul>
      </section>
      <div v-if="total" class="pricing-total">
        <span>{{ $t('pricing.total') }}</span>
        <span class="pricing-total__amount">{{ formatter.format(total) }}</span>
      </div>
      <p v-if="perApp" class="pricing-note">
        <va-icon name="info" size="1rem" />
        <span>{{ $t('pricing.perAppMessage') }}</span>
      </p>
    </va-card-content>
  </va-card>
</template>
<script lang="ts">
export default {
  props: {
    perApp: {
      type: Boolean,
      required: false,
      default: false
    },
    prices: Object,
    total: Number
  }
}
</script>
<style lang="scss">
  .trial-notice {
    color: var(--va-text-secondary);
    font-size: 0.85rem;
    white-space: pre-line;
  }

  .pricing-card {
    &__header {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 1.25rem 1.5rem;
      border-bottom: 1px solid var(--va-background-border);
      color: var(--va-primary);
    }

    &__title {
      margin: 0;
      font-size: 1.0625rem;
      font-weight: 700;
      color: var(--va-text-primary);
    }
  }

  .pricing-group {
    padding: 1rem 0;
    border-bottom: 1px solid var(--va-background-border);

    &:first-child {
      padding-top: 0;
    }

    &__name {
      font-weight: 700;
      color: var(--va-text-primary);
    }

    &__lines {
      margin: 0.5rem 0 0;
      padding: 0;
      list-style: none;
    }

    &__line {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 1rem;
      padding: 0.25rem 0;
    }

    &__amount {
      flex-shrink: 0;
      white-space: nowrap;
      font-variant-numeric: tabular-nums;
    }

    &__unit {
      font-size: 0.875rem;
      color: var(--va-text-secondary);
    }
  }

  .pricing-total {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 1rem;
    padding: 0.75rem 1rem;
    border-radius: 0.75rem;
    background: color-mix(in srgb, var(--va-primary) 8%, transparent);
    font-weight: 700;

    &__amount {
      font-size: 1.25rem;
      font-variant-numeric: tabular-nums;
    }
  }

  .pricing-note {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
    margin: 0.75rem 0 0;
    font-size: 0.875rem;
    color: var(--va-text-secondary);

    .va-icon {
      margin-top: 0.125rem;
    }
  }
</style>
