<template>
  <va-modal :model-value="modelValue" hide-default-actions size="small" :title="title" @update:model-value="value => emit('update:modelValue', value)">
    <va-progress-circle v-if="loading" indeterminate size="small" />
    <p v-else-if="failed" class="va-text-danger">{{ $t('admin.plans.keepersFailed') }}</p>
    <p v-else-if="! keepers.length" class="va-text-secondary">{{ $t('admin.plans.keepersNone') }}</p>
    <ul v-else class="keepers">
      <li v-for="keeper in keepers" :key="keeper.id">
        <a :href="keeper.url">{{ keeper.label || '#' + keeper.id }}</a>
        <va-chip v-if="keeper.kind !== 'feature'" size="small" outline>{{ $t(keeper.kind === 'pin' ? 'admin.plans.keeperPin' : 'admin.plans.keeperInstance') }}</va-chip>
      </li>
    </ul>
  </va-modal>
</template>

<script setup>
import { ref, watch } from 'vue'
import axios from 'axios'

// The apps on a plan that have their own say on one setting or feature, from the url that lists them. They are
// fetched each time the list is opened, as an app may have been given one since.
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  title: { type: String, default: '' },
  url: { type: String, default: '' }
})

const emit = defineEmits(['update:modelValue'])
const keepers = ref([])
const loading = ref(false)
const failed = ref(false)

watch(() => props.modelValue, async (open) => {
  if (!open || !props.url) return

  keepers.value = []
  failed.value = false
  loading.value = true

  try {
    keepers.value = (await axios.get(props.url)).data
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.keepers {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
