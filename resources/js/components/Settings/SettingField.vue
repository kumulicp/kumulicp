<template>
  <div class="setting-field" :class="{ 'setting-field--dirty': dirty, 'setting-field--editing': editing }" :id="'setting-' + field.name">
    <div class="setting-field__key">
      <div class="setting-field__title">{{ field.label }}</div>
      <code v-if="field.label !== field.name" class="setting-field__name"><template v-for="(part, index) in nameParts" :key="index"><wbr v-if="index > 0" />{{ part }}</template></code>
    </div>

    <div class="setting-field__body">
      <template v-if="editing">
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
          :error="!!errors"
          :error-messages="errors"
          @update:model-value="change"
          />
        <va-input
          v-else-if="field.type === 'password'"
          :model-value="modelValue"
          type="password"
          :placeholder="$t('admin.instanceSettings.leavePasswordBlank')"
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
      <pre v-else-if="isStructured" class="setting-field__structured">{{ structured }}</pre>
      <div v-else class="setting-field__value">
        <span :class="{ 'va-text-secondary': isEmpty }">{{ shown }}</span>
      </div>

      <div v-if="hint" class="va-text-secondary setting-field__hint">{{ hint }}</div>
      <va-alert v-if="editing && field.persistent" color="warning" icon="warning" dense>
        {{ $t('admin.instanceSettings.persistentNote') }}
      </va-alert>
      <va-alert v-if="field.ignored_pin && !editing" color="warning" icon="warning" dense>
        {{ $t('admin.instanceSettings.ignoredPin') }}
      </va-alert>
    </div>

    <div class="setting-field__side">
      <va-chip size="small" :color="source.color" :outline="source.outline" class="setting-field__source">
        {{ source.label }}<template v-if="dirty"> · {{ $t('admin.instanceSettings.unsaved') }}</template>
      </va-chip>
      <va-button v-if="editing || field.ignored_pin" size="small" preset="secondary" class="setting-field__action" @click="reset">
        {{ $t(field.ignored_pin && !editing ? 'common.remove' : 'admin.instanceSettings.reset') }}
      </va-button>
      <va-button
        v-else
        size="small"
        preset="secondary"
        class="setting-field__action"
        :disabled="!field.can_pin"
        :title="field.can_pin ? '' : $t('admin.instanceSettings.notPinnable')"
        @click="start"
        >
        {{ $t('admin.instanceSettings.override') }}
      </va-button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { stringify } from 'yaml'
import { useI18n } from 'vue-i18n'
import KeyValueEditor from './KeyValueEditor.vue'
import YamlEditor from '@/components/YamlEditor.vue'

// One configuration: its value and where it comes from, and the pin that overrides it. Nothing is changed until
// the admin presses Override, and then the value is the pin's. It is v-model of the pin: undefined is no pin.
const props = defineProps({
  field: { type: Object, required: true },
  modelValue: { required: false, default: undefined },
  dirty: { type: Boolean, default: false },
  // Left undefined when there is none: the inputs take undefined as no messages, and null breaks them
  errors: { type: [String, Array], default: undefined }
})

const emit = defineEmits(['update:modelValue'])
const { t } = useI18n()

const editing = computed(() => props.modelValue !== undefined)
const isStructured = computed(() => props.field.value !== null && typeof props.field.value === 'object')
const structured = computed(() => stringify(props.field.value).trim() || '{}')

// Where the value comes from, in the colours the legend uses
const SOURCES = {
  pin: { color: 'primary', outline: false },
  instance: { color: 'warning', outline: false },
  plan: { color: 'textSecondary', outline: true },
  default: { color: 'textSecondary', outline: true },
  none: { color: 'textSecondary', outline: true }
}

const source = computed(() => {
  const key = props.field.source
  const label = key === 'instance'
    ? (props.field.persistent ? t('admin.instanceSettings.sources.activation') : t('admin.instanceSettings.sources.customer'))
    : t(`admin.instanceSettings.sources.${key}`)

  return { ...SOURCES[key], label, color: key === 'instance' && !props.field.persistent ? 'info' : SOURCES[key].color }
})

function plain (value) {
  if (value === true) return t('status.enabled')
  if (value === false) return t('status.disabled')
  if (value === null || value === undefined || value === '') return t('admin.instanceSettings.empty')
  return String(value)
}

// The name, in pieces it may wrap between: after each dot and underscore, never inside a word
const nameParts = computed(() => props.field.name.split(/(?<=[._])/))
const shown = computed(() => plain(props.field.value))
const isEmpty = computed(() => props.field.value === null || props.field.value === undefined || props.field.value === '')

// What the layer under the pin says, which is what Reset shows; else what the plan says, when this is not it
const hint = computed(() => {
  if (editing.value) {
    const under = props.field.pinned ? props.field.beneath : { source: props.field.source, value: props.field.value }

    return t('admin.instanceSettings.resetShows', { value: describe(under.value), source: t(`admin.instanceSettings.sources.${under.source}`).toLowerCase() })
  }

  if (props.field.differs) {
    return t('admin.instanceSettings.planNow', { value: describe(props.field.plan) })
  }

  return null
})

function describe (value) {
  return value !== null && typeof value === 'object' ? JSON.stringify(value) : plain(value)
}

// What the pin starts as: the value as it is, so that pinning is a choice and not a change
function start () {
  const value = props.field.value

  if (props.field.type === 'password') {
    emit('update:modelValue', '')
  } else if (props.field.type === 'json') {
    emit('update:modelValue', JSON.stringify(value ?? {}, null, 2))
  } else if (value !== null && typeof value === 'object') {
    emit('update:modelValue', JSON.parse(JSON.stringify(value)))
  } else {
    emit('update:modelValue', value ?? (props.field.type === 'bool' ? false : ''))
  }
}

function reset () {
  emit('update:modelValue', undefined)
}

function change (value) {
  emit('update:modelValue', value)
}
</script>

<style scoped>
/* One row of a group: the setting, its value and where it comes from, and the button that overrides it */
.setting-field {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.5rem 1.25rem;
  padding: 0.75rem 1rem;
  border-top: 1px solid var(--va-background-border);
}

.setting-field:first-child {
  border-top: none;
}

@media (min-width: 768px) {
  .setting-field {
    grid-template-columns: minmax(9rem, 15rem) minmax(0, 1fr) auto;
    align-items: start;
  }
}

.setting-field--dirty {
  background: var(--va-background-element);
}

.setting-field__key {
  min-width: 0;
}

.setting-field__title {
  font-weight: 600;
  overflow-wrap: anywhere;
}

.setting-field__name {
  display: block;
  font-size: 0.75rem;
  color: var(--va-text-secondary);
}

.setting-field__body {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
  min-width: 0;
}

.setting-field__value {
  padding-top: 0.0625rem;
  font-family: monospace;
  overflow-wrap: anywhere;
}

.setting-field__structured {
  margin: 0;
  padding: 0.5rem 0.75rem;
  font-size: 0.8125rem;
  overflow-x: auto;
  border-radius: 0.375rem;
  background: var(--va-background-element);
}

.setting-field__hint {
  font-size: 0.8125rem;
}

.setting-field__side {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 0.5rem;
}

.setting-field__action {
  min-width: 5rem;
}

/* Wide enough that the value, where it comes from and its button can sit together instead of at both edges */
@media (min-width: 1200px) {
  .setting-field {
    grid-template-columns: 15rem minmax(0, 30rem) auto;
    justify-content: start;
  }

  /* The chips differ in width: give them a column of their own so the buttons line up */
  .setting-field__side {
    display: grid;
    grid-template-columns: 9.5rem auto;
    justify-items: start;
  }
}
</style>
