<script setup lang="ts">
/*
 * The search box for a list: a field with a magnifier, for filtering what the page already has. In a
 * <settings-header>'s #actions, or in a .list-toolbar.
 *
 *   <list-search v-model="search" />
 */
defineProps({
  placeholder: {
    type: String,
    default: '',
  },
})

const search = defineModel<string>({ default: '' })
</script>

<template>
  <va-input
    v-model="search"
    class="list-search"
    :placeholder="placeholder || $t('common.search')"
    :aria-label="placeholder || $t('common.search')"
    clearable
  >
    <template #prependInner>
      <va-icon name="search" size="small" color="textSecondary" />
    </template>
  </va-input>
</template>

<style lang="scss">
  .list-search {
    width: 16rem;
    max-width: 100%;
  }
</style>
