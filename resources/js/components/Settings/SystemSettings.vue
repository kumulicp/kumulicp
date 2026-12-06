<template>
  <va-collapse v-model="open" id="systemSettings" :header="$t('admin.instanceSettings.system')" class="mb-3">
    <p class="va-text-secondary mb-3">{{ $t('admin.instanceSettings.systemNote') }}</p>

    <div v-for="section in system.sections" :key="section.id" :id="'system-' + section.id" class="mb-4">
      <h5 class="mb-2">{{ $t('admin.instanceSettings.systemSections.' + section.id) }}</h5>
      <dl class="settings-facts">
        <template v-for="row in section.rows" :key="row.label">
          <dt>{{ rowLabel(section.id, row.label) }}</dt>
          <dd>
            <va-chip v-if="row.type === 'bool'" size="small" :color="row.value ? 'success' : 'secondary'" :outline="!row.value">{{ row.value ? $t('admin.instanceSettings.yes') : $t('admin.instanceSettings.no') }}</va-chip>
            <va-chip v-else-if="row.type === 'set'" size="small" :color="row.value ? 'success' : 'secondary'" :outline="!row.value">{{ row.value ? $t('admin.instanceSettings.isSet') : $t('admin.instanceSettings.notSet') }}</va-chip>
            <span v-else-if="row.type === 'date'" :title="row.value">{{ date(row.value) }}</span>
            <span v-else class="system-settings__value">{{ row.value }}</span>
          </dd>
        </template>
      </dl>
    </div>

    <template v-if="system.keys.length">
      <h5 class="mb-2">{{ $t('admin.instanceSettings.systemOther') }}</h5>
      <va-list>
        <va-list-item v-for="row in system.keys" :key="row.key" class="py-1">
          <va-list-item-section label>
            <va-list-item-label class="system-settings__label system-settings__key">{{ row.key }}</va-list-item-label>
          </va-list-item-section>
          <va-list-item-section>
            <va-list-item-label class="system-settings__label">
              <span class="system-settings__value">{{ display(row.value) }}</span>
              <va-chip v-if="row.source === 'profile'" size="small" outline class="ml-2">{{ $t('admin.instanceSettings.fromPlugin') }}</va-chip>
              <va-chip v-else-if="row.source === 'unknown'" size="small" outline color="warning" class="ml-2">{{ $t('admin.instanceSettings.notDeclared') }}</va-chip>
              <va-chip v-if="row.legacy" size="small" outline color="secondary" class="ml-2">{{ $t('admin.instanceSettings.goingAway') }}</va-chip>
            </va-list-item-label>
          </va-list-item-section>
        </va-list-item>
      </va-list>
    </template>
    <p v-if="!system.sections.length && !system.keys.length" class="va-text-secondary mb-3">{{ $t('admin.instanceSettings.systemEmpty') }}</p>

    <template v-if="undeclared.length">
      <h5 class="mt-3 mb-1">{{ $t('admin.instanceSettings.undeclaredPins') }}</h5>
      <p class="va-text-secondary mb-2">{{ $t('admin.instanceSettings.undeclaredPinsNote') }}</p>
      <va-list>
        <va-list-item v-for="[name, value] in undeclared" :key="name" class="py-1">
          <va-list-item-section label>
            <va-list-item-label class="system-settings__label system-settings__key">override.{{ name }}</va-list-item-label>
          </va-list-item-section>
          <va-list-item-section>
            <va-list-item-label class="system-settings__label"><span class="system-settings__value">{{ display(value) }}</span></va-list-item-label>
          </va-list-item-section>
        </va-list-item>
      </va-list>
    </template>

    <va-collapse v-model="showRaw" id="rawSettings" :header="$t('admin.instanceSettings.raw')" class="mt-3">
      <pre class="system-settings__raw">{{ rawText }}</pre>
    </va-collapse>
  </va-collapse>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

// What the system keeps in an app's settings, to read and not to change: its own keys in sections (sign-on,
// availability, maintenance, what waits for the app to answer), the keys that are not the core's as they are stored,
// the overrides of names the app does not declare, and all of it as JSON with the secrets taken out, for support.
const props = defineProps({
  system: { type: Object, required: true },
  raw: { type: [Object, Array], default: () => ({}) }
})

const open = ref(false)
const showRaw = ref(false)

const undeclared = computed(() => Object.entries(props.system.undeclared_pins || {}))
const rawText = computed(() => JSON.stringify(props.raw, null, 2))

const { t, te, locale } = useI18n()

// A row's name in the page's words; one the page has none for (a change a newer release records) is shown as it is
function rowLabel (section, label) {
  const key = `admin.instanceSettings.systemRows.${section}.${label}`

  return te(key) ? t(key) : label
}

function date (value) {
  const parsed = new Date(value)

  return Number.isNaN(parsed.getTime()) ? String(value) : parsed.toLocaleString(locale.value)
}

function display (value) {
  return value !== null && typeof value === 'object' ? JSON.stringify(value) : String(value)
}
</script>

<style scoped>
/* A list item label shows one line and then "…" unless told otherwise */
.system-settings__label {
  display: block;
  -webkit-line-clamp: unset !important;
}

.system-settings__key,
.system-settings__value {
  font-family: monospace;
  font-size: 0.85rem;
  overflow-wrap: anywhere;
}

.system-settings__raw {
  margin: 0;
  font-size: 0.85rem;
  overflow-x: auto;
}
</style>
