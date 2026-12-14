<template>
  <va-switch
    v-if="field.type === 'bool'"
    :model-value="modelValue"
    size="small"
    :label="modelValue ? $t('status.enabled') : $t('status.disabled')"
    @update:model-value="change"
    />
  <va-select
    v-else-if="field.type === 'enum'"
    :model-value="modelValue"
    :options="field.options"
    value-by="value"
    text-by="text"
    searchable
    :error="!!errors"
    :error-messages="errors"
    @update:model-value="change"
    />
  <va-input
    v-else-if="field.type === 'int'"
    :model-value="modelValue"
    type="number"
    :min="min"
    :error="!!errors"
    :error-messages="errors"
    @update:model-value="change"
    />
  <va-input
    v-else-if="field.type === 'password'"
    :model-value="modelValue"
    type="password"
    :placeholder="placeholder ?? $t('admin.instanceSettings.leavePasswordBlank')"
    :error="!!errors"
    :error-messages="errors"
    @update:model-value="change"
    />
  <KeyValueEditor
    v-else-if="field.editor === 'key_value'"
    :model-value="modelValue"
    @update:model-value="change"
    />
  <YamlEditor
    v-else-if="field.type === 'yaml'"
    ref="yaml"
    :model-value="modelValue"
    :error-messages="errors"
    @update:model-value="change"
    />
  <div v-else-if="tokens.length" class="setting-input__predefined">
    <div ref="box" class="setting-input__with-picker">
      <va-textarea
        v-if="field.type === 'textarea'"
        :model-value="modelValue"
        max-rows="15"
        :error="!!errors"
        :error-messages="errors"
        @update:model-value="change"
        />
      <va-input
        v-else
        :model-value="modelValue"
        :error="!!errors"
        :error-messages="errors"
        @update:model-value="change"
        />
      <PredefinedValuePicker :tokens="tokens" @pick="insert" />
    </div>
    <div v-if="example" class="va-text-secondary setting-input__example">{{ $t('admin.plans.predefinedResult', { value: example }) }}</div>
  </div>
  <va-textarea
    v-else-if="field.type === 'json' || field.type === 'textarea'"
    :model-value="modelValue"
    max-rows="15"
    :error="!!errors"
    :error-messages="errors"
    @update:model-value="change"
    />
  <va-input
    v-else
    :model-value="modelValue"
    :error="!!errors"
    :error-messages="errors"
    @update:model-value="change"
    />
</template>

<script setup>
import { computed, nextTick, ref } from 'vue'
import KeyValueEditor from './KeyValueEditor.vue'
import PredefinedValuePicker from './PredefinedValuePicker.vue'
import YamlEditor from '@/components/YamlEditor.vue'

// The input for one configuration, by its type: the same on the instance's page, where it edits a pin, and on the
// plan's, where it edits the plan's value. It is the v-model of the value, and knows nothing of where it is kept.
const props = defineProps({
  field: { type: Object, required: true },
  modelValue: { required: false, default: undefined },
  // Left undefined when there is none: the inputs take undefined as no messages, and null breaks them
  errors: { type: [String, Array], default: undefined },
  min: { type: [String, Number], default: undefined },
  placeholder: { type: String, default: undefined },
  // The predefined values a plan's text may hold ({url}, ...), as the server lists them. None where a value is what was
  // typed, as an admin's pin is
  predefined: { type: Array, default: () => [] }
})

const emit = defineEmits(['update:modelValue'])
const yaml = ref(null)
const box = ref(null)

// What this setting offers: text only, and the ones its definition allows (`predefined`: false for none, or a list)
const tokens = computed(() => {
  const allowed = props.field.predefined

  if (allowed === false || !['string', 'textarea'].includes(props.field.type ?? 'string')) return []
  if (props.field.editor === 'key_value') return []

  return Array.isArray(allowed) ? props.predefined.filter(token => allowed.includes(token.token)) : props.predefined
})

// What the text is for an example app, so the admin sees what the tokens in it will be
const example = computed(() => {
  const text = typeof props.modelValue === 'string' ? props.modelValue : ''
  const known = Object.fromEntries(tokens.value.map(token => [token.token, token.example]))
  const filled = text.replace(/\{\{([a-z][a-z0-9_]*)\}\}|\{([a-z][a-z0-9_]*)\}/g, (match, escaped, name) => {
    if (escaped && escaped in known) return '{' + escaped + '}'
    if (name && name in known) return known[name]
    return match
  })

  return filled !== text ? filled : null
})

// The token goes where the cursor was, in place of what was selected, and the cursor stays after it
function insert (token) {
  const input = box.value?.querySelector('input, textarea')
  const text = '{' + token + '}'
  const current = props.modelValue === null || props.modelValue === undefined ? '' : String(props.modelValue)
  const start = input?.selectionStart ?? current.length
  const end = input?.selectionEnd ?? current.length

  change(current.slice(0, start) + text + current.slice(end))

  nextTick(() => {
    if (!input) return
    input.focus()
    input.setSelectionRange(start + text.length, start + text.length)
  })
}

function change (value) {
  emit('update:modelValue', value)
}

// A YAML value is only taken from its editor when it is valid: the page asks before it saves. True for any other type.
defineExpose({ applyChanges: () => (yaml.value ? yaml.value.applyChanges() : true) })
</script>

<style scoped>
.setting-input__with-picker {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
}

.setting-input__with-picker > :first-child {
  flex: 1 1 auto;
  min-width: 0;
}

/* The button keeps its size: the input takes what is left */
.setting-input__with-picker > :not(:first-child) {
  flex: 0 0 auto;
}

.setting-input__example {
  margin-top: 0.25rem;
  font-size: 0.8125rem;
  overflow-wrap: anywhere;
}
</style>
