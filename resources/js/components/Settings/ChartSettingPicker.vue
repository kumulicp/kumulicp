<template>
  <div class="chart-setting-picker">
    <div class="chart-setting-picker__fields" :class="{ 'chart-setting-picker__fields--typed': ! listed }">
      <div class="chart-setting-picker__name">
        <va-inner-loading :loading="loading">
          <va-select
            v-if="listed"
            id="new-config-select"
            :model-value="modelValue.name || undefined"
            :options="options"
            value-by="value"
            text-by="text"
            searchable
            clearable
            :search-fn="matches"
            :label="$t('admin.plans.chartSetting')"
            :placeholder="$t('admin.plans.chartSettingPlaceholder')"
            :no-options-text="$t('admin.plans.noSettingsMatch')"
            @update:model-value="choose"
          >
            <template #option-content="{ option }">
              <span class="chart-setting-picker__option" :title="byName[option.value].description || undefined">
                <span class="chart-setting-picker__path">{{ option.text }}</span>
                <span class="chart-setting-picker__hint va-text-secondary">{{ byName[option.value].description }}</span>
              </span>
            </template>
          </va-select>
          <va-input
            v-else
            id="new-config-name"
            :model-value="modelValue.name"
            :label="$t('admin.plans.name')"
            :messages="$t('admin.plans.newNameMessage')"
            @update:model-value="update({ name: $event, description: null, default: null, options: null })"
          />
        </va-inner-loading>
      </div>
      <va-select
        v-if="! listed"
        :model-value="modelValue.type"
        :options="types"
        :label="$t('admin.plans.configType')"
        value-by="value"
        text-by="text"
        searchable
        @update:model-value="update({ type: $event })"
      />
      <va-checkbox
        :model-value="modelValue.persistent"
        :label="$t('admin.plans.persistentSetting')"
        :messages="$t('admin.plans.persistentSettingMessage')"
        @update:model-value="update({ persistent: $event })"
      />
    </div>

    <div v-if="chosen" class="chart-setting-picker__details va-text-secondary">
      <p>{{ chosen.description || $t('admin.plans.chartSettingNoDescription') }}</p>
      <p>
        <code>{{ chosen.path }}</code>
        &middot; {{ typeLabel(chosen.type) }}
        &middot; {{ $t('admin.plans.chartSettingDefault', { value: shown(chosen.default) }) }}
      </p>
      <p v-if="chosen.options">{{ $t('admin.plans.chartSettingAllowed', { values: chosen.options.join(', ') }) }}</p>
    </div>

    <va-button
      v-if="settings.length"
      preset="plain"
      size="small"
      class="chart-setting-picker__switch"
      @click="byHand = ! byHand"
    >{{ byHand ? $t('admin.plans.pickFromChart') : $t('admin.plans.enterByHand') }}</va-button>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { useI18n } from 'vue-i18n'

// The fields of a setting a plan adds for itself: one of the settings the plan's chart has, picked from a list with
// what the chart says of it underneath, or a name typed by hand when the chart is not known or has no such setting.
// The v-model is the setting being made: name, type, persistent and, from the chart, description, default and options.
const props = defineProps({
  modelValue: { type: Object, required: true },
  // Where the chart's settings are read from; asked for once, when the fields are shown
  url: { type: String, required: true }
})
const emit = defineEmits(['update:modelValue'])
const { t } = useI18n()

const settings = ref([])
const loading = ref(true)
const byHand = ref(false)

const byName = computed(() => Object.fromEntries(settings.value.map(setting => [setting.name, setting])))
const listed = computed(() => settings.value.length > 0 && ! byHand.value)
const chosen = computed(() => (listed.value ? byName.value[props.modelValue.name] : null))
const options = computed(() => settings.value.map(setting => ({ value: setting.name, text: setting.path })))

// A choice list is only a type the chart can give, so it is only offered once it is the setting's
const types = computed(() => ['string', 'int', 'bool', 'password', 'textarea', ...(props.modelValue.type === 'enum' ? ['enum'] : [])]
  .map(value => ({ value, text: typeLabel(value) })))

// Read again when the url changes, as when the plan's copy is switched to its draft, whose version has its own chart
async function load () {
  loading.value = true

  try {
    const { data } = await axios.get(props.url)
    settings.value = data.status === 'available' ? data.settings : []
  } catch {
    // Without the list the name is typed, as before
    settings.value = []
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch(() => props.url, load)

function typeLabel (type) {
  return t('admin.plans.configTypes.' + type)
}

function shown (value) {
  return value === null || value === undefined || value === '' ? t('admin.plans.chartSettingEmpty') : String(value)
}

// What the list is searched by: the name, the path and what the chart says of the setting
function matches (search, option) {
  const query = String(search ?? '').trim().toLowerCase()
  const setting = byName.value[option.value]

  return ! query || [setting?.name, setting?.path, setting?.description].some(text => String(text ?? '').toLowerCase().includes(query))
}

function update (changes) {
  emit('update:modelValue', { ...props.modelValue, ...changes })
}

function choose (name) {
  const setting = byName.value[name]

  // Cleared, or no longer a setting of the chart: nothing of the chart is kept
  update({
    name: setting ? setting.name : '',
    type: setting ? setting.type : 'string',
    description: setting?.description ?? null,
    default: setting?.default ?? null,
    options: setting?.options ? setting.options.map(option => ({ value: option, text: String(option) })) : null
  })
}
</script>

<style scoped>
.chart-setting-picker__fields {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-items: start;
  gap: 1rem;
}

@media (min-width: 768px) {
  .chart-setting-picker__fields {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .chart-setting-picker__fields--typed {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

/*
 * The options are in a virtual list that sizes every row from one item height, so each is exactly two lines: the
 * name and the description (empty or not), each cut short with an ellipsis instead of wrapping.
 */
.chart-setting-picker__option {
  display: flex;
  flex-direction: column;
  width: 100%;
  min-width: 0;
}

.chart-setting-picker__path,
.chart-setting-picker__hint {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.chart-setting-picker__path {
  height: 1.25rem;
  font-weight: 600;
  line-height: 1.25rem;
}

.chart-setting-picker__hint {
  height: 1rem;
  font-size: 0.75rem;
  line-height: 1rem;
}

.chart-setting-picker__details {
  margin-top: 0.75rem;
  font-size: 0.8125rem;
}

.chart-setting-picker__details p {
  margin: 0 0 0.25rem;
}

.chart-setting-picker__switch {
  margin-top: 0.5rem;
}
</style>
