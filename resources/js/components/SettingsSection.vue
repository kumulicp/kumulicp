<script setup lang="ts">
/*
 * One group of settings on a settings page: what the group is about on the left, its fields on the
 * right. Stacks on narrow screens. Put several in a row; each draws a line under itself.
 *
 *   <settings-section icon="tune" :title="..." :description="...">
 *     <va-input class="full-width" ... />
 *     <div class="settings-section__row">
 *       <va-input class="full-width" ... />
 *       <va-input class="full-width" ... />
 *     </div>
 *   </settings-section>
 *
 * Fields are spaced evenly on their own. Wrap two short ones in .settings-section__row to put them side
 * by side; they stack again on narrow screens.
 */
defineProps({
  title: {
    type: String,
    required: true,
  },
  description: {
    type: String,
    default: '',
  },
  // Material icon shown before the title
  icon: {
    type: String,
    default: '',
  },
  // Let the fields use the full width of their column, for tables and lists
  wide: {
    type: Boolean,
    default: false,
  },
})
</script>

<template>
  <section class="settings-section">
    <div class="settings-section__intro">
      <h2 class="settings-section__title">
        <va-icon v-if="icon" :name="icon" size="1.25rem" />
        {{ title }}
      </h2>
      <p v-if="description || $slots.description" class="settings-section__description">
        <slot name="description">{{ description }}</slot>
      </p>
    </div>
    <div class="settings-section__body" :class="{ 'settings-section__body--wide': wide }">
      <slot></slot>
    </div>
  </section>
</template>

<style lang="scss">
  .settings-section {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem 2.5rem;
    padding: 1.75rem 0;
    border-bottom: 1px solid var(--va-background-border);

    &:first-child {
      padding-top: 0.5rem;
    }

    @media (min-width: 992px) {
      grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
    }

    &__title {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      margin: 0 0 0.25rem;
      font-size: 1.0625rem;
      font-weight: 700;
      color: var(--va-text-primary);

      .va-icon {
        color: var(--va-primary);
      }
    }

    &__description {
      margin: 0;
      font-size: 0.9rem;
      color: var(--va-text-secondary);
    }

    &__body {
      display: flex;
      flex-direction: column;
      gap: 1.25rem;
      max-width: 40rem;

      &--wide {
        max-width: none;
      }
    }

    &__row {
      display: grid;
      grid-template-columns: minmax(0, 1fr);
      gap: 1.25rem 1rem;

      @media (min-width: 576px) {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
  }
</style>
