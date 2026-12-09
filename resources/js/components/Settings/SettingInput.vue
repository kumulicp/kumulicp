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
import { ref } from 'vue'
import KeyValueEditor from './KeyValueEditor.vue'
import YamlEditor from '@/components/YamlEditor.vue'

// The input for one configuration, by its type: the same on the instance's page, where it edits a pin, and on the
// plan's, where it edits the plan's value. It is the v-model of the value, and knows nothing of where it is kept.
defineProps({
  field: { type: Object, required: true },
  modelValue: { required: false, default: undefined },
  // Left undefined when there is none: the inputs take undefined as no messages, and null breaks them
  errors: { type: [String, Array], default: undefined },
  min: { type: [String, Number], default: undefined },
  placeholder: { type: String, default: undefined }
})

const emit = defineEmits(['update:modelValue'])
const yaml = ref(null)

function change (value) {
  emit('update:modelValue', value)
}

// A YAML value is only taken from its editor when it is valid: the page asks before it saves. True for any other type.
defineExpose({ applyChanges: () => (yaml.value ? yaml.value.applyChanges() : true) })
</script>
