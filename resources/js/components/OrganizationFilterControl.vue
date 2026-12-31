<script setup lang="ts">
/*
 * A list page's own organization filter, for narrowing just that page. In a <settings-header>'s #actions, next to
 * <list-search>. The page passes the organization it is filtered to (`selected`, its `organization_filter`
 * prop); changing it reloads the page with `?organization=`.
 *
 * Not shown when the top bar's filter is set, which narrows every page, or when the user has no
 * suborganizations to choose between.
 *
 *   <organization-filter-control :selected="organization_filter" />
 */
import { router, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  selected: {
    type: Number,
    default: null,
  },
})

const { t } = useI18n()
const page = usePage()
const filter = computed(() => (page.props as any).org_filter)
const visible = computed(() => filter.value?.enabled && !filter.value?.selected)

const options = computed(() => [
  { value: 'all', text: t('organization.filter.all') },
  ...(filter.value?.options ?? []).map((option: any) => ({ value: option.id, text: option.name })),
])

const change = (value: number | string) => {
  router.get(window.location.pathname, value === 'all' ? {} : { organization: value }, { preserveState: true, replace: true })
}
</script>

<template>
  <va-select
    v-if="visible"
    :model-value="props.selected ?? 'all'"
    class="organization-filter-control"
    :options="options"
    value-by="value"
    text-by="text"
    :aria-label="$t('organization.filter.button')"
    @update:model-value="change"
  />
</template>

<style lang="scss">
  .organization-filter-control {
    width: 14rem;
    max-width: 100%;
  }
</style>
