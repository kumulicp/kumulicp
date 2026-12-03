<script setup lang="ts">
/*
 * The buttons at the end of a settings form, lined up on the right after the last section.
 *
 *   <settings-footer>
 *     <va-button type="submit" id="submit" :loading="form.processing">{{ $t('common.update') }}</va-button>
 *   </settings-footer>
 */
</script>

<template>
  <div class="settings-footer">
    <slot></slot>
  </div>
</template>

<style lang="scss">
  .settings-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
    padding-top: 1.5rem;
  }
</style>
