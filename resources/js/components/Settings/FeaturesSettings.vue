<template>
  <section v-if="features.length" id="featuresSettings" class="mb-4">
    <h3 class="va-h4 mb-3">{{ $t('admin.instanceSettings.features.title') }}</h3>
    <p class="va-text-secondary mb-3">{{ $t('admin.instanceSettings.features.note') }}</p>

    <va-card>
      <va-list>
        <template v-for="(feature, index) in features" :key="feature.name">
          <va-list-item :id="'feature-' + feature.name" class="py-3">
            <va-list-item-section label>
              <va-list-item-label>
                <h5>
                  {{ feature.label }}
                  <va-chip v-if="feature.price" size="small" outline class="ml-1">+${{ feature.price }}</va-chip>
                </h5>
              </va-list-item-label>
              <va-list-item-label caption lines="3">{{ feature.description }}</va-list-item-label>
            </va-list-item-section>

            <va-list-item-section>
              <!-- A plain div: va-list-item-label clamps its content to one line, which hid the rest of this column -->
              <div>
                <div class="mb-1">
                  <span class="va-text-secondary mr-2">{{ $t('admin.instanceSettings.features.planSays') }}</span>
                  <va-chip size="small" outline>{{ $t('admin.instanceSettings.features.plan.' + feature.plan_status) }}</va-chip>
                </div>
                <div class="mb-1">
                  <span class="va-text-secondary mr-2">{{ $t('admin.instanceSettings.features.thisApp') }}</span>
                  <va-chip size="small" :color="feature.status === 'enabled' ? 'success' : 'secondary'">
                    {{ feature.status === 'enabled' ? $t('status.enabled') : $t('status.disabled') }}
                  </va-chip>
                  <va-chip size="small" outline :color="feature.overridden ? 'primary' : 'secondary'" class="ml-1">{{ source(feature) }}</va-chip>
                </div>
                <p v-if="billed(feature)" class="va-text-secondary mb-1">{{ $t('admin.instanceSettings.features.billed', { price: feature.price }) }}</p>
                <p v-if="feature.overridden && feature.plan_status === 'optional'" class="va-text-secondary mb-1">
                  {{ $t('admin.instanceSettings.features.customerNote', { choice: feature.previous === 'enabled' ? $t('status.enabled') : $t('status.disabled') }) }}
                </p>

                <form v-if="editing[feature.name]" class="mt-2" @submit.prevent="apply(feature)">
                  <va-switch
                    :model-value="editing[feature.name].status === 'enabled'"
                    :label="editing[feature.name].status === 'enabled' ? $t('status.enabled') : $t('status.disabled')"
                    class="mb-2"
                    @update:model-value="value => setStatus(feature, value)"
                    />
                  <template v-for="[key, definition] in Object.entries(feature.schema || {})" :key="key">
                    <va-switch
                      v-if="definition.type === 'bool'"
                      v-model="editing[feature.name].settings[key]"
                      :label="definition.label || key"
                      class="mb-2"
                      />
                    <va-input
                      v-else
                      v-model="editing[feature.name].settings[key]"
                      :type="definition.secret ? 'password' : (definition.type === 'int' ? 'number' : 'text')"
                      :label="definition.label || key"
                      :placeholder="definition.secret ? $t('admin.instanceSettings.leavePasswordBlank') : ''"
                      class="mb-2"
                      />
                  </template>
                  <va-alert v-if="$page.props.errors.status || $page.props.errors.settings" color="danger" class="mb-2" dense>
                    {{ $page.props.errors.status || $page.props.errors.settings }}
                  </va-alert>
                  <va-button type="submit" size="small" class="mr-2" :loading="saving === feature.name" :disabled="!!saving">{{ $t('admin.instanceSettings.features.apply') }}</va-button>
                  <va-button size="small" preset="secondary" :disabled="!!saving" @click="cancel(feature)">{{ $t('common.cancel') }}</va-button>
                </form>
              </div>
            </va-list-item-section>

            <va-list-item-section icon class="features-settings__side">
              <va-button
                v-if="feature.overridden && !editing[feature.name]"
                size="small"
                preset="secondary"
                :loading="saving === feature.name"
                :disabled="!!saving"
                @click="reset(feature)"
                >
                {{ $t('admin.instanceSettings.reset') }}
              </va-button>
              <va-button v-if="!editing[feature.name]" size="small" preset="secondary" :disabled="!!saving" @click="start(feature)">
                {{ $t(feature.overridden ? 'common.edit' : 'admin.instanceSettings.override') }}
              </va-button>
            </va-list-item-section>
          </va-list-item>
          <va-list-separator v-if="index < features.length - 1" class="my-1" fit />
        </template>
      </va-list>
    </va-card>
  </section>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

// What the plan says of each feature, what the app has, and an admin's override of the plan for this app. An override
// is a choice made for one app, so it is applied one feature at a time, and is followed up as the customer's choice is.
const props = defineProps({
  features: { type: Array, default: () => [] },
  // Where a feature is saved, up to its name
  url: { type: String, required: true }
})

const { t } = useI18n()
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
.features-settings__side {
  align-items: flex-end;
  gap: 0.5rem;
  min-width: 9rem;
}
</style>
