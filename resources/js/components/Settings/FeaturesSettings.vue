<template>
  <va-collapse v-if="features.length" v-model="open" :header="$t('admin.instanceSettings.features.title')" id="featuresSettings" class="features-settings">
    <p class="va-text-secondary features-settings__blurb">{{ $t('admin.instanceSettings.features.note') }}</p>

    <div class="features-settings__rows">
      <div v-for="feature in features" :id="'feature-' + feature.name" :key="feature.name" class="feature-row" :class="{ 'feature-row--editing': editing[feature.name] }">
        <div class="feature-row__key">
          <div class="feature-row__title">
            {{ feature.label }}
            <va-chip v-if="feature.price" size="small" outline class="ml-1">+${{ feature.price }}</va-chip>
          </div>
          <div class="va-text-secondary feature-row__description">{{ feature.description }}</div>
        </div>

        <div class="feature-row__body">
          <div v-if="!editing[feature.name]" class="feature-row__value">
            <va-chip size="small" :color="feature.status === 'enabled' ? 'success' : 'secondary'">
              {{ feature.status === 'enabled' ? $t('status.enabled') : $t('status.disabled') }}
            </va-chip>
          </div>
          <div class="va-text-secondary feature-row__hint">
            {{ $t('admin.instanceSettings.features.planSays') }}:
            {{ $t('admin.instanceSettings.features.plan.' + feature.plan_status) }}
          </div>
          <div v-if="billed(feature)" class="va-text-secondary feature-row__hint">{{ $t('admin.instanceSettings.features.billed', { price: feature.price }) }}</div>
          <div v-if="feature.overridden && feature.plan_status === 'optional'" class="va-text-secondary feature-row__hint">
            {{ $t('admin.instanceSettings.features.customerNote', { choice: feature.previous === 'enabled' ? $t('status.enabled') : $t('status.disabled') }) }}
          </div>

          <form v-if="editing[feature.name]" @submit.prevent="apply(feature)">
            <va-switch
              :model-value="editing[feature.name].status === 'enabled'"
              :label="editing[feature.name].status === 'enabled' ? $t('status.enabled') : $t('status.disabled')"
              class="mb-2"
              @update:model-value="value => setStatus(feature, value)"
              />
            <div v-for="[key, definition] in Object.entries(feature.schema || {})" :key="key" class="mb-2">
              <div class="feature-row__label">{{ definition.label || key }}</div>
              <SettingInput v-model="editing[feature.name].settings[key]" :field="definition" />
            </div>
            <va-alert v-if="$page.props.errors.status || $page.props.errors.settings" color="danger" class="mb-2" dense>
              {{ $page.props.errors.status || $page.props.errors.settings }}
            </va-alert>
            <va-button type="submit" size="small" class="mr-2" :loading="saving === feature.name" :disabled="!!saving">{{ $t('admin.instanceSettings.features.apply') }}</va-button>
            <va-button size="small" preset="secondary" :disabled="!!saving" @click="cancel(feature)">{{ $t('common.cancel') }}</va-button>
          </form>
        </div>

        <div class="feature-row__side">
          <va-chip size="small" :color="feature.overridden ? 'primary' : 'textSecondary'" :outline="!feature.overridden" class="feature-row__source">{{ source(feature) }}</va-chip>
          <va-button
            v-if="feature.overridden && !editing[feature.name]"
            size="small"
            preset="secondary"
            class="feature-row__action"
            :loading="saving === feature.name"
            :disabled="!!saving"
            @click="reset(feature)"
            >
            {{ $t('admin.instanceSettings.reset') }}
          </va-button>
          <va-button v-if="!editing[feature.name]" size="small" preset="secondary" class="feature-row__action" :disabled="!!saving" @click="start(feature)">
            {{ $t(feature.overridden ? 'common.edit' : 'admin.instanceSettings.override') }}
          </va-button>
        </div>
      </div>
    </div>
  </va-collapse>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import SettingInput from './SettingInput.vue'

// What the plan says of each feature, what the app has, and an admin's override of the plan for this app. An override
// is a choice made for one app, so it is applied one feature at a time, and is followed up as the customer's choice is.
const props = defineProps({
  features: { type: Array, default: () => [] },
  // Where a feature is saved, up to its name
  url: { type: String, required: true }
})

const { t } = useI18n()
const open = ref(true)
const editing = reactive({})
const saving = ref('')

function source (feature) {
  if (feature.overridden) return t('admin.instanceSettings.features.sources.override')
  return t(`admin.instanceSettings.features.sources.${feature.plan_status === 'optional' ? 'customer' : 'plan'}`)
}

// What it costs is charged while the app has it, at the plan's price: an override does not waive it
function billed (feature) {
  return feature.price && feature.status === 'enabled'
}

function start (feature) {
  editing[feature.name] = {
    status: feature.status,
    settings: JSON.parse(JSON.stringify(feature.settings || {}))
  }
}

function cancel (feature) {
  delete editing[feature.name]
}

function setStatus (feature, enabled) {
  editing[feature.name].status = enabled ? 'enabled' : 'disabled'
}

function send (feature, data, onSuccess) {
  router.put(props.url + feature.name, data, {
    preserveScroll: true,
    onStart: () => { saving.value = feature.name },
    onSuccess,
    onFinish: () => { saving.value = '' }
  })
}

function apply (feature) {
  send(feature, { override: true, status: editing[feature.name].status, settings: editing[feature.name].settings }, () => cancel(feature))
}

function reset (feature) {
  send(feature, { override: false })
}
</script>

<style scoped>
.features-settings {
  margin-top: 1rem;
}

.features-settings__blurb {
  margin: 0 0 0.75rem;
  font-size: 0.875rem;
}

.features-settings__rows {
  overflow: hidden;
  border: 1px solid var(--va-background-border);
  border-radius: 0.5rem;
}

/* One row, laid out as the rows of the configurations are: the feature, what it is, and where it comes from */
.feature-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.5rem 1.25rem;
  padding: 0.75rem 1rem;
  border-top: 1px solid var(--va-background-border);
}

.feature-row:first-child {
  border-top: none;
}

.feature-row--editing {
  background: var(--va-background-element);
}

@media (min-width: 768px) {
  .feature-row {
    grid-template-columns: minmax(9rem, 15rem) minmax(0, 1fr) auto;
    align-items: start;
  }
}

.feature-row__key,
.feature-row__body {
  min-width: 0;
}

.feature-row__title {
  font-weight: 600;
  overflow-wrap: anywhere;
}

.feature-row__description {
  font-size: 0.75rem;
}

.feature-row__body {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
}

.feature-row__hint {
  font-size: 0.8125rem;
}

.feature-row__label {
  margin-bottom: 0.25rem;
  font-size: 0.875rem;
  font-weight: 600;
}

.feature-row__side {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 0.5rem;
}

.feature-row__action {
  min-width: 5rem;
}

@media (min-width: 1200px) {
  .feature-row {
    grid-template-columns: 15rem minmax(0, 30rem) auto;
    justify-content: start;
  }

  .feature-row__side {
    display: grid;
    grid-template-columns: 9.5rem auto auto;
    justify-items: start;
  }
}
</style>
