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
 *
 * For a table or a list that needs the whole width, set `stacked`: the title goes above the content
 * instead of beside it. The #actions slot holds buttons for the section (Add record): beside the title
 * when stacked, under the description otherwise.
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
  // Title above the content, which then takes the full width of the card
  stacked: {
    type: Boolean,
    default: false,
  },
})
</script>

<template>
  <section class="settings-section" :class="{ 'settings-section--stacked': stacked }">
    <div class="settings-section__intro">
      <div class="min-w-0">
        <h2 class="settings-section__title">
          <va-icon v-if="icon" :name="icon" size="1.25rem" />
          {{ title }}
        </h2>
        <p v-if="description || $slots.description" class="settings-section__description">
          <slot name="description">{{ description }}</slot>
        </p>
      </div>
      <div v-if="$slots.actions" class="settings-section__actions">
        <slot name="actions"></slot>
      </div>
    </div>
    <div class="settings-section__body" :class="{ 'settings-section__body--wide': wide || stacked }">
      <slot></slot>
    </div>
  </section>
</template>

<style lang="scss">
  .settings-section {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    // Rows packed at the top if the section is ever taller than its content, instead of spread apart
    align-content: start;
    gap: 1rem 2.5rem;
    padding: 1.75rem 0;
    border-bottom: 1px solid var(--va-background-border);

    &:first-child {
      padding-top: 0.5rem;
    }

    // Nothing after it to divide off
    &:last-child {
      padding-bottom: 0;
      border-bottom: none;
    }

    @media (min-width: 992px) {
      grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
    }

    &--stacked {
      @media (min-width: 992px) {
        grid-template-columns: minmax(0, 1fr);
      }
    }

    &__intro {
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
    }

    &--stacked &__intro {
      flex-direction: row;
      flex-wrap: wrap;
      align-items: flex-start;
      justify-content: space-between;
    }

    &__actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.5rem;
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
      // A field with a caption under it does not stretch its neighbour
      align-items: start;

      @media (min-width: 576px) {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
  }

  // Labels and their values, for a page that shows details and does not edit them:
  //   <dl class="settings-facts"><dt>Username</dt><dd>demo</dd> ...</dl>
  .settings-facts {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.25rem 1.5rem;
    margin: 0;

    @media (min-width: 576px) {
      grid-template-columns: minmax(8rem, 12rem) minmax(0, 1fr);
      gap: 1rem 1.5rem;
    }

    dt {
      padding-top: 0.125rem;
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      color: var(--va-text-secondary);
    }

    dd {
      margin: 0 0 0.75rem;
      min-width: 0;
      overflow-wrap: anywhere;

      @media (min-width: 576px) {
        margin: 0;
      }
    }
  }
</style>
