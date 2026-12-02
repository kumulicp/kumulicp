<template>
  <va-list-item class="py-2" :class="{ 'setting-field--dirty': dirty }" :id="'setting-' + field.name">
    <va-list-item-section label>
      <va-list-item-label class="setting-field__label">
        <h5>{{ field.label }}</h5>
        <div class="va-text-secondary setting-field__name">{{ field.name }}</div>
      </va-list-item-label>
    </va-list-item-section>
    <va-list-item-section>
      <va-list-item-label class="setting-field__label">
        <template v-if="editing">
          <va-switch
            v-if="field.type === 'bool'"
            :model-value="modelValue"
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
        <div v-else class="setting-field__value">{{ shown }}</div>

        <div v-if="hint" class="va-text-secondary setting-field__hint">{{ hint }}</div>
        <va-alert v-if="editing && field.persistent" color="warning" icon="warning" class="mt-2" dense>
          {{ $t('admin.instanceSettings.persistentNote') }}
        </va-alert>
        <va-alert v-if="field.ignored_pin && !editing" color="warning" icon="warning" class="mt-2" dense>
          {{ $t('admin.instanceSettings.ignoredPin') }}
        </va-alert>
      </va-list-item-label>
    </va-list-item-section>
    <va-list-item-section icon class="setting-field__side">
      <va-chip size="small" :color="source.color" :outline="source.outline">
        {{ source.label }}<template v-if="dirty"> · {{ $t('admin.instanceSettings.unsaved') }}</template>
      </va-chip>
      <div class="mt-1">
        <va-button v-if="editing || field.ignored_pin" size="small" preset="secondary" @click="reset">
          {{ $t(field.ignored_pin && !editing ? 'common.remove' : 'admin.instanceSettings.reset') }}
        </va-button>
        <va-button
          v-else
          size="small"
          preset="secondary"
          :disabled="!field.can_pin"
          :title="field.can_pin ? '' : $t('admin.instanceSettings.notPinnable')"
          @click="start"
          >
          {{ $t('admin.instanceSettings.override') }}
        </va-button>
      </div>
    </va-list-item-section>
  </va-list-item>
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
  plan: { color: 'secondary', outline: true },
  default: { color: 'secondary', outline: true },
  none: { color: 'secondary', outline: true }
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

const shown = computed(() => plain(props.field.value))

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
/* A list item label shows one line and then "…" unless told otherwise; these hold several things, so show them all */
.setting-field__label {
  display: block;
  -webkit-line-clamp: unset !important;
}

.setting-field__name {
  font-family: monospace;
  font-size: 0.8rem;
  overflow-wrap: anywhere;
}

.setting-field__value {
  font-family: monospace;
  overflow-wrap: anywhere;
}

.setting-field__structured {
  margin: 0;
  font-size: 0.85rem;
  overflow-x: auto;
}

.setting-field__hint {
  font-size: 0.85rem;
}

.setting-field__side {
  align-items: flex-end;
  min-width: 11rem;
}

.setting-field--dirty {
  background: var(--va-background-element);
}
</style>
