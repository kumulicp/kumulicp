<script setup lang="ts">
/*
 * Two <settings-section stacked> side by side on a wide screen, the one above the other otherwise.
 *
 *   <settings-columns>
 *     <settings-section stacked ...>...</settings-section>
 *     <settings-section stacked ...>...</settings-section>
 *   </settings-columns>
 */
</script>

<template>
  <div class="settings-columns">
    <slot></slot>
  </div>
</template>

<style lang="scss">
  .settings-columns {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    column-gap: 2.5rem;
    // Each column as tall as its own content, not stretched to match the taller one
    align-items: start;

    @media (min-width: 1200px) {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    // Doubled class: outranks the section's own first-child and last-child rules, whichever stylesheet
    // loads last. Every section gets the full padding on top, since one comes before the columns
    > .settings-section.settings-section {
      padding-top: 1.75rem;
    }

    // Side by side, the columns are divided by the gap: no lines under them
    @media (min-width: 1200px) {
      > .settings-section.settings-section {
        padding-bottom: 0;
        border-bottom: none;
      }
    }
  }
</style>
