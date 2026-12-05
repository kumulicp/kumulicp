<script setup lang="ts">
/*
 * A price on its own, beside the form that buys it: what the price is for, the amount, and a note under
 * it (the currency). Anything in the default slot goes between the amount and the note.
 *
 *   <price-panel :label="$t('...totalPrice')" :price="price" :note="$t('...pricesInUsd')" />
 */
defineProps({
  label: {
    type: String,
    required: true,
  },
  price: {
    type: [String, Number],
    default: '',
  },
  note: {
    type: String,
    default: '',
  },
})
</script>

<template>
  <div class="price-panel">
    <span class="price-panel__label">{{ label }}</span>
    <span class="price-panel__price">{{ price === '' || price === null ? '—' : price }}</span>
    <slot></slot>
    <span v-if="note" class="price-panel__note">{{ note }}</span>
  </div>
</template>

<style lang="scss">
  .price-panel {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.25rem;
    padding: 1.25rem 1rem;
    text-align: center;
    background: var(--va-background-element);
    border-radius: 0.75rem;

    &__label {
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      color: var(--va-text-secondary);
    }

    &__price {
      font-size: 2rem;
      font-weight: 700;
      line-height: 1.2;
      color: var(--va-text-primary);
    }

    &__note {
      font-size: 0.8rem;
      color: var(--va-text-secondary);
    }
  }
</style>
