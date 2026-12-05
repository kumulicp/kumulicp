<script setup>
// Heading for a page one level down inside a support desk tab (an integration's settings or deliveries):
// the way back, the page's title and its actions.
import { Link } from '@inertiajs/vue3'

defineProps({
  title: { type: String, required: true },
  back: { type: String, required: true },
  backLabel: { type: String, required: true },
})
</script>
<template>
  <div class="support-subheader">
    <div class="support-subheader__main">
      <Link :href="back" class="support-subheader__back">
        <va-icon name="arrow_back" size="1rem" />
        {{ backLabel }}
      </Link>
      <h2 class="support-subheader__title">{{ title }}</h2>
      <div v-if="$slots.meta" class="support-subheader__meta"><slot name="meta" /></div>
    </div>
    <div v-if="$slots.actions" class="support-subheader__actions"><slot name="actions" /></div>
  </div>
</template>
<style lang="scss">
  .support-subheader {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 0.75rem 1rem;
    margin-bottom: 1.25rem;

    &__main {
      min-width: 0;
    }

    &__back {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      font-size: 0.875rem;
      color: var(--va-text-secondary);

      &:hover {
        color: var(--va-primary);
      }
    }

    &__title {
      margin: 0.25rem 0 0;
      font-size: 1.25rem;
      font-weight: 700;
      overflow-wrap: anywhere;
    }

    &__meta {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
      margin-top: 0.5rem;
    }

    &__actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.5rem;
    }
  }
</style>
