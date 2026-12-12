<script setup lang="ts">
/*
 * The top bar's organization filter: names the organization every page is narrowed to ("All organizations" when
 * none), and opens a modal to change it. Only there for a user whose organization has suborganizations.
 */
import OrganizationPicker from '@/components/OrganizationPicker.vue'
import { router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const page = usePage()

const filter = computed(() => (page.props as any).org_filter)
const showModal = ref(false)
const choice = ref<number | string | null>('all')

// The options are the organizations, with "all of them" first
const options = computed(() => [
  { id: 'all', name: t('organization.filter.all') },
  ...(filter.value?.options ?? []).map((option: any) => ({
    id: option.id,
    name: option.name,
    note: option.is_suborganization ? t('organization.filter.suborganization') : null,
  })),
])

const label = computed(() => filter.value?.selected?.name ?? t('organization.filter.all'))

const open = () => {
  choice.value = filter.value?.selected?.id ?? 'all'
  showModal.value = true
}

const apply = () => {
  router.post('/organization-filter', { organization: choice.value === 'all' ? null : choice.value }, {
    preserveScroll: true,
    preserveState: false,
    onSuccess: () => { showModal.value = false },
  })
}
</script>

<template>
  <div v-if="filter?.enabled" class="org-filter-button">
    <va-button
      id="organizationFilter"
      preset="secondary"
      size="small"
      icon="apartment"
      :color="filter.selected ? 'primary' : 'secondary'"
      :aria-label="$t('organization.filter.button')"
      @click="open"
    >
      <span class="org-filter-button__label">{{ label }}</span>
    </va-button>
    <va-modal
      v-model="showModal"
      hide-default-actions
      :title="$t('organization.filter.title')"
      size="small"
    >
      <p class="org-modal__intro">{{ $t('organization.filter.message') }}</p>
      <organization-picker v-model="choice" :options="options" id="organizationFilterOptions" />
      <template #footer="{ cancel }">
        <va-button color="backgroundSecondary" @click="cancel">{{ $t('common.cancel') }}</va-button>
        <va-button id="applyOrganizationFilter" @click="apply">{{ $t('organization.filter.apply') }}</va-button>
      </template>
    </va-modal>
  </div>
</template>

<style lang="scss">
  .org-filter-button__label {
    max-width: 12rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
</style>
