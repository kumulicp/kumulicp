<template>
  <va-collapse v-if="items.length" v-model="open" :header="header" class="mb-3" :id="'settings-group-' + group.id">
    <p v-if="group.blurb" class="va-text-secondary mb-2">{{ group.blurb }}</p>
    <va-list>
      <template v-for="(field, index) in items" :key="field.name">
        <SettingField
          :field="field"
          :model-value="pins[field.name]"
          :dirty="dirtyNames.includes(field.name)"
          :errors="errors['pins.' + field.name]"
          @update:model-value="value => emit('update-pin', field.name, value)"
          />
        <va-list-separator v-if="index < items.length - 1" class="my-1" fit />
      </template>
    </va-list>
  </va-collapse>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import SettingField from './SettingField.vue'

// A card of the configurations of one group. What it shows is what the filter and the search leave, and what the
// admin is changing is always shown.
const props = defineProps({
  group: { type: Object, required: true },
  // The pins the page holds, by name
  pins: { type: Object, default: () => ({}) },
  dirtyNames: { type: Array, default: () => [] },
  errors: { type: Object, default: () => ({}) },
  // 'all', or 'differs' for what is not the plan's
  filter: { type: String, default: 'all' },
  query: { type: String, default: '' }
})

const emit = defineEmits(['update-pin'])
const { t } = useI18n()
const open = ref(true)

const items = computed(() => props.group.items.filter(field => {
  const query = props.query.trim().toLowerCase()
  const matches = !query || field.name.toLowerCase().includes(query) || String(field.label).toLowerCase().includes(query)
  const shown = props.filter === 'all' || field.differs || field.pinned || props.pins[field.name] !== undefined

  return matches && shown
}))

const differing = computed(() => props.group.items.filter(field => field.differs || field.pinned).length)

const header = computed(() => differing.value
  ? t('admin.instanceSettings.groupHeader', { title: props.group.title, count: differing.value })
  : props.group.title)
</script>
