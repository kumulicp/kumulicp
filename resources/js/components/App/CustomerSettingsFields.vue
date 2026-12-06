<script setup>
import { useI18n } from 'vue-i18n'
import SettingsToggle from '@/components/SettingsToggle.vue'

/*
 * What the customer may change of their app, in a <settings-section>: a field for each, of the kind its type is.
 * What a field shows is what the app has. One an administrator overrode is locked, and says so. One they chose
 * themselves can be given back, so that the plan's value shows again and follows the plan.
 *
 *   <customer-settings-fields v-model="form.configurations" v-model:resets="form.reset_configurations" :settings="settings" />
 *
 * `settings` is what CustomerSettings::fields() gives. The value is `{ name: value }` of all of them, as the page
 * posts it (a password is blank, which keeps it), and `resets` is the names given back.
 */
const props = defineProps({
  settings: {
    type: Array,
    default: () => [],
  },
})

const values = defineModel({ default: () => ({}) })
const resets = defineModel('resets', { default: () => [] })

const { t } = useI18n()

const change = (setting, value) => {
  values.value = { ...values.value, [setting.name]: value }
  resets.value = resets.value.filter(name => name !== setting.name)
}

// The plan's value shows again, and the server takes their choice off
const giveBack = (setting) => {
  values.value = { ...values.value, [setting.name]: setting.type === 'password' ? '' : setting.default }
  resets.value = [...resets.value.filter(name => name !== setting.name), setting.name]
}

const canGiveBack = (setting) => setting.chosen && !setting.locked && !resets.value.includes(setting.name)

const described = (value) => {
  if (value === true) return t('status.enabled')
  if (value === false) return t('status.disabled')
  return String(value)
}

// What goes under a field: that it is not theirs to change, or what they would have if they gave their choice back
const message = (setting) => {
  if (setting.locked) return t('organization.apps.featureLocked')
  if (canGiveBack(setting) && setting.type !== 'password' && setting.default !== '' && setting.default !== null) {
    return t('organization.apps.settingDefault', { value: described(setting.default) })
  }
  return ''
}
</script>

<template>
  <div class="customer-settings">
    <template v-for="setting in props.settings" :key="setting.name">
      <settings-toggle
        v-if="setting.type === 'bool'"
        :id="'setting-' + setting.name"
        :model-value="!!values[setting.name]"
        :label="setting.label"
        :description="message(setting)"
        :disabled="setting.locked"
        @update:model-value="change(setting, $event)"
      />
      <va-select
        v-else-if="setting.type === 'enum'"
        :id="'setting-' + setting.name"
        class="full-width"
        :model-value="values[setting.name]"
        :label="setting.label"
        :options="setting.options"
        :messages="message(setting)"
        :disabled="setting.locked"
        value-by="value"
        text-by="text"
        searchable
        placement="auto"
        @update:model-value="change(setting, $event)"
      />
      <va-input
        v-else
        :id="'setting-' + setting.name"
        class="full-width"
        :model-value="values[setting.name]"
        :label="setting.label"
        :type="setting.type === 'password' ? 'password' : (setting.type === 'int' ? 'number' : 'text')"
        :placeholder="setting.type === 'password' ? $t('components.appSettings.leavePasswordBlank') : ''"
        :messages="message(setting)"
        :disabled="setting.locked"
        @update:model-value="change(setting, $event)"
      />
      <div v-if="canGiveBack(setting)" class="customer-settings__give-back">
        <va-button :id="'give-back-' + setting.name" size="small" preset="secondary" @click="giveBack(setting)">
          {{ $t('organization.apps.settingUseDefault') }}
        </va-button>
      </div>
    </template>
    <p v-if="props.settings.length > 0" class="customer-settings__note">{{ $t('organization.apps.settingsApplyNote') }}</p>
  </div>
</template>

<style lang="scss">
  .customer-settings {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;

    &__give-back {
      // Under the field it gives back, not apart from it
      margin-top: -0.75rem;
    }

    &__note {
      margin: 0;
      font-size: 0.9rem;
      color: var(--va-text-secondary);
    }
  }
</style>
