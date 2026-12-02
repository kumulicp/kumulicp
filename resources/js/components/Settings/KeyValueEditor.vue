<template>
  <div class="key-value-editor">
    <div v-for="(row, index) in rows" :key="row.id" class="row align-center mb-1">
      <va-input
        v-model="row.key"
        class="flex flex-col sm5"
        size="small"
        :placeholder="$t('admin.instanceSettings.keyName')"
        :aria-label="$t('admin.instanceSettings.keyName')"
        @update:model-value="emitRows"
        />
      <va-input
        v-model="row.value"
        class="flex flex-col sm5"
        size="small"
        :placeholder="$t('admin.instanceSettings.keyValue')"
        :aria-label="$t('admin.instanceSettings.keyValue')"
        @update:model-value="emitRows"
        />
      <va-button
        class="flex flex-col sm2"
        preset="plain"
        icon="delete"
        color="danger"
        :aria-label="$t('common.remove')"
        @click="remove(index)"
        />
    </div>
    <va-button size="small" preset="secondary" icon="add" @click="add">{{ $t('common.add') }}</va-button>
  </div>
</template>

<script setup>
import { ref } from 'vue'

// A flat map of text, as rows. A row with no name is not part of it.
const props = defineProps({
  modelValue: {
    type: Object,
    default: () => ({})
  }
})

const emit = defineEmits(['update:modelValue'])

let next = 0
const rows = ref(Object.entries(props.modelValue || {}).map(([key, value]) => ({ id: next++, key, value: String(value ?? '') })))

function emitRows () {
  const map = {}

  rows.value.forEach(row => {
    if (row.key.trim() !== '') {
      map[row.key.trim()] = row.value
    }
  })

  emit('update:modelValue', map)
}

function add () {
  rows.value.push({ id: next++, key: '', value: '' })
}

function remove (index) {
  rows.value.splice(index, 1)
  emitRows()
}
</script>
