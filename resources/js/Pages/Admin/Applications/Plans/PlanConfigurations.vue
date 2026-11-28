<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import PlanLayout from './PlanLayout.vue'
import YamlEditor from '@/components/YamlEditor.vue'
import { useForm } from '@inertiajs/vue3'
import axios from 'axios'
import { stringify } from 'yaml'
import { buildRows, newArrayItem, parseArrayConfigName, removalMap } from '@/services/arrayConfigs'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.editPlan') }} - Control Panel</title>
  </Head>
  <va-card v-if="volumes.length" id="planVolumes" class="mb-4">
    <va-card-title>{{ $t('admin.volumes.title') }}</va-card-title>
    <va-card-content>
      <p class="va-text-secondary mb-3">{{ $t('admin.volumes.plan_note') }}</p>
      <div v-for="volume in volumes" :key="volume.name" :id="'plan-volume-' + volume.name" class="mb-3">
        <h4 class="va-h6">{{ $t(volume.label) }}</h4>
        <ul class="mb-2">
          <li>{{ $t('admin.volumes.enabled') }}: {{ volume.effective.enabled ? $t('admin.volumes.on') : $t('admin.volumes.off') }}</li>
          <li v-if="volume.follows_quota">{{ $t('admin.volumes.plan_quota') }}</li>
          <li v-else>{{ $t('admin.volumes.size') }}: {{ volume.effective.size }}</li>
          <li>{{ $t('admin.volumes.storage_class') }}: {{ volume.effective.storage_class || $t('admin.volumes.default') }}</li>
          <li v-if="volume.effective.access_mode">{{ $t('admin.volumes.access_mode') }}: {{ volume.effective.access_mode }}</li>
        </ul>
        <va-button :id="'edit-plan-volume-' + volume.name" size="small" @click="openVolume(volume)">{{ $t('admin.volumes.edit_defaults') }}</va-button>
      </div>
    </va-card-content>
  </va-card>
  <va-modal v-model="showVolumeModal" hide-default-actions no-padding class="p-0">
    <template #content>
      <form v-if="editingVolume" id="planVolumeForm" class="p-4" @submit.prevent="volumeForm.put('/admin/apps/' + app.slug + '/plans/' + plan.id + '/volumes/' + editingVolume.name, { onSuccess: () => { showVolumeModal = false } })">
        <h3 class="va-h5 mb-1">{{ $t(editingVolume.label) }}</h3>
        <p class="va-text-secondary mb-3">{{ $t('admin.volumes.plan_modal_note') }}</p>
        <va-switch v-model="volumeForm.enabled" class="mb-3" :label="$t('admin.volumes.enabled')" />
        <va-input v-if="!editingVolume.follows_quota" v-model="volumeForm.size" type="number" min="1" class="mb-3" :label="$t('admin.volumes.size')" :error="!!volumeForm.errors.size" :error-messages="volumeForm.errors.size" />
        <va-input v-model="volumeForm.storage_class" class="mb-3" :label="$t('admin.volumes.storage_class')" :error="!!volumeForm.errors.storage_class" :error-messages="volumeForm.errors.storage_class" />
        <va-select v-model="volumeForm.access_mode" class="mb-3" :options="editingVolume.access_modes" clearable :label="$t('admin.volumes.access_mode')" />
        <va-button type="submit" id="savePlanVolume" :disabled="volumeForm.processing">{{ $t('common.save') }}</va-button>
        <va-button preset="secondary" class="ml-2" @click="showVolumeModal = false">{{ $t('common.cancel') }}</va-button>
      </form>
    </template>
  </va-modal>
  <div class="config-editor__toolbar">
    <va-button
      preset="secondary"
      size="small"
      icon="fa-code"
      class="values-preview-toggle"
      :aria-expanded="previewOpen"
      aria-controls="values-preview"
      @click="togglePreview"
      >
      {{ previewOpen ? $t('admin.plans.hideValuesPreview') : $t('admin.plans.showValuesPreview') }}
    </va-button>
  </div>
  <div class="config-editor" :class="{ 'config-editor--with-preview': previewOpen }">
  <form class="config-editor__form" @submit.prevent="submit">
    <va-list>
      <va-list-item class="py-3">
        <va-list-item-section label>
          <va-list-item-label>
            <h3 class="va-h3">{{ $t('admin.plans.configurations') }}</h3>
          </va-list-item-label>
        </va-list-item-section>
      </va-list-item>
      <template v-for="(row, rowIndex) in rows" :key="row.key">
        <va-list-item v-if="row.kind === 'groupStart'" class="pt-3">
          <va-list-item-section label>
            <va-list-item-label>
              <h4 class="va-h4">{{ row.title }}</h4>
            </va-list-item-label>
          </va-list-item-section>
        </va-list-item>
        <va-list-item v-else-if="row.kind === 'itemStart'" class="array-item array-item-start">
          <va-list-item-section v-if="row.removable" icon>
            <va-button
              color="backgroundSecondary"
              @click="removeArrayItem(row.prefix, row.index)"
              :title="$t('admin.plans.removeArrayItem', { name: row.title })"
              >
              <va-icon name="entypo-cancel" color="danger" />
            </va-button>
          </va-list-item-section>
        </va-list-item>
        <va-list-item v-else-if="row.kind === 'groupEnd'" class="py-3">
          <va-button color="secondary" @click="addArrayItem(row.prefix)">{{ $t('admin.plans.addArrayItem', { name: row.title }) }}</va-button>
        </va-list-item>
        <va-list-item v-else class="py-3" :class="{ 'array-item': row.grouped }" :id="'config-' + row.config.name">
          <va-list-item-section label>
            <va-list-item-label>
              <h5>{{ row.label }}</h5>
            </va-list-item-label>
            <va-list-item-label caption :lines="2">
              <b>{{ $t('admin.plans.persistentSetting') }}:</b> {{ row.config.persistent }}
            </va-list-item-label>
          </va-list-item-section>
          <va-list-item-section>
            <va-list-item-label>
              <va-input
                v-if="row.config.type == 'string'"
                v-model="form['configurations'][row.config.name]"
                immediateValidation
                class="pb-1"
                >
                <template #appendInner>
                  <va-icon
                    v-if="canResetToDefault(row.config)"
                    name="fa-rotate-left"
                    size="small"
                    color="primary"
                    class="cursor-pointer"
                    role="button"
                    :title="$t('admin.plans.resetToDefault')"
                    @click="resetToDefault(row.config)"
                    />
                </template>
              </va-input>
              <va-input
                v-if="row.config.type == 'int'"
                v-model="form['configurations'][row.config.name]"
                immediateValidation
                type="number"
                min="0"
                class="pb-1"
                >
                <template #appendInner>
                  <va-icon
                    v-if="canResetToDefault(row.config)"
                    name="fa-rotate-left"
                    size="small"
                    color="primary"
                    class="cursor-pointer"
                    role="button"
                    :title="$t('admin.plans.resetToDefault')"
                    @click="resetToDefault(row.config)"
                    />
                </template>
              </va-input>
              <div v-if="row.config.type == 'bool'" class="bool-row">
                <va-checkbox
                  v-model="form['configurations'][row.config.name]"
                  immediateValidation
                  class="pb-1"
                  />
                <va-icon
                  v-if="canResetToDefault(row.config)"
                  name="fa-rotate-left"
                  size="small"
                  color="primary"
                  class="cursor-pointer"
                  role="button"
                  :title="$t('admin.plans.resetToDefault')"
                  @click="resetToDefault(row.config)"
                  />
              </div>
              <YamlEditor
                v-if="row.config.type == 'yaml'"
                :ref="el => setYamlEditorRef(row.config.name, el)"
                v-model="form['configurations'][row.config.name]"
                class="pb-1"
                :error-messages="errors && errors['configurations.' + row.config.name]"
                />
              <va-input
                v-if="row.config.type == 'json'"
                v-model="form['configurations'][row.config.name]"
                immediateValidation
                class="pb-1"
                />
              <va-input
                v-if="row.config.type == 'password'"
                v-model="form['configurations'][row.config.name]"
                immediateValidation
                type="password"
                class="pb-1"
                :placeholder="$t('admin.plans.leavePasswordBlank')"
                />
              <va-select
                v-if="row.config.type == 'enum'"
                v-model="form['configurations'][row.config.name]"
                immediateValidation
                :options="row.config.options"
                value-by="value"
                text-by="text"
                searchable
                >
                <template #appendInner>
                  <va-icon
                    v-if="canResetToDefault(row.config)"
                    name="fa-rotate-left"
                    size="small"
                    color="primary"
                    class="cursor-pointer"
                    role="button"
                    :title="$t('admin.plans.resetToDefault')"
                    @click.stop="resetToDefault(row.config)"
                    />
                </template>
              </va-select>
              <va-textarea
                v-if="row.config.type == 'textarea'"
                v-model="form['configurations'][row.config.name]"
                immediateValidation
                class="full-width"
                max-rows="15"
                >
                <template #appendInner>
                  <va-icon
                    v-if="canResetToDefault(row.config)"
                    name="fa-rotate-left"
                    size="small"
                    color="primary"
                    class="cursor-pointer"
                    role="button"
                    :title="$t('admin.plans.resetToDefault')"
                    @click="resetToDefault(row.config)"
                    />
                </template>
              </va-textarea>
            </va-list-item-label>
          </va-list-item-section>
          <va-list-item-section v-if="row.removable" icon>
                <va-button color="backgroundSecondary" @click="removeConfig(row.config.name)" :title="$t('admin.plans.removeConfig')"><va-icon name="entypo-cancel" color="danger" /></va-button>
          </va-list-item-section>
        </va-list-item>
        <va-list-separator class="my-1" fit v-if="hasSeparatorAfter(rowIndex)" />
      </template>
    </va-list>
    <div class="row mb-3 ml-1">{{ $t('admin.plans.persistentSettingsNotice') }}</div>
    <va-card v-if="showAddNewConfigOptions" stripe stripe-color="success" class="mb-2">
      <va-card-title>
        {{ $t('admin.plans.addConfig') }}
      </va-card-title>
      <va-card-content>
        <div class="row">
          <div class="flex flex-col lg3">
            <va-input
              v-model="newConfig.name"
              :label="$t('admin.plans.name')"
              :messages="$t('admin.plans.newNameMessage')"
              />
          </div>
          <div class="flex flex-col lg3">
            <va-select
              v-model="newConfig.type"
              :options="configTypes"
              :label="$t('admin.plans.configType')"
              value-by="value"
              text-by="text"
              searchable
              />
          </div>
          <div class="flex flex-col lg3">
            <va-checkbox
              v-model="newConfig.persistentSetting"
              :label="$t('admin.plans.persistentSetting')"
              :messages="$t('admin.plans.persistentSettingMessage')"
              immediateValidation
              />
          </div>
          <div class="flex flex-col lg3">
            <div>
              <va-button color="secondary" @click="addNewConfig()">{{ $t('admin.plans.addConfig') }}</va-button>
              <va-button class="ml-3" color="backgroundSecondary" @click="showAddNewConfigOptions = ! showAddNewConfigOptions">{{ $t('admin.plans.hide') }}</va-button>
            </div>
          </div>
        </div>
      </va-card-content>
    </va-card>
    <va-button v-if="! showAddNewConfigOptions" class="mr-2 mb-2" @click="showAddNewConfigOptions = ! showAddNewConfigOptions">{{ $t('admin.plans.addConfig') }}</va-button>
    <va-button type="submit" id="submit" class="mr-2 mb-2" :disabled="form.processing">{{ $t('common.update') }}</va-button>
  </form>
  <aside v-if="previewOpen" id="values-preview" class="config-editor__preview" :aria-label="$t('admin.plans.valuesPreview')">
    <div class="values-preview__header">
      <h4 class="va-h5">{{ $t('admin.plans.valuesPreview') }}</h4>
      <va-progress-circle v-if="previewLoading" indeterminate size="small" :thickness="0.2" />
    </div>
    <p class="values-preview__caption va-text-secondary">
      <template v-if="preview.instance">
        {{ $t(preview.instance.example ? 'admin.plans.valuesPreviewExampleSource' : 'admin.plans.valuesPreviewSource', { app: preview.instance.label, organization: preview.instance.organization }) }}
      </template>
      {{ $t('admin.plans.valuesPreviewNotice') }}
    </p>
    <va-alert v-if="preview.status === 'no_instance'" color="info" class="mb-2">
      {{ $t('admin.plans.valuesPreviewNoInstance') }}
      <div class="mt-2">
        <va-button size="small" :loading="previewLoading" :disabled="previewLoading" @click="generatePreview">{{ $t('admin.plans.generatePreview') }}</va-button>
      </div>
    </va-alert>
    <va-alert v-else-if="preview.status === 'no_version'" color="warning" class="mb-2">{{ $t('admin.plans.valuesPreviewNoVersion') }}</va-alert>
    <va-alert v-else-if="preview.status === 'failed'" color="danger" class="mb-2">{{ $t('admin.plans.valuesPreviewFailed') }}</va-alert>
    <div v-for="chart in preview.charts" :key="chart.name" class="mb-3">
      <h5 class="mb-1">{{ chart.name }}</h5>
      <pre class="values-preview__yaml" tabindex="0">{{ toYaml(chart.values) }}</pre>
    </div>
  </aside>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(PlanLayout, () => page))
  },
  props: {
    plan: Object,
    errors: Object,
    app: Object,
    configs: Object,
    volumes: {
      type: Array,
      default: () => []
    }
  },
  data () {
    const configs = {}
    for (const [key, config] of Object.entries(this.configs)) {
      if (config) {
        configs[key] = config.value
      }
    }

    return {
      editingVolume: null,
      showVolumeModal: false,
      volumeForm: useForm({ enabled: null, size: null, storage_class: null, access_mode: null }),
      configList: { ...this.configs },
      // The configs defined by the app's profile, as opposed to the ones added to this plan
      profileConfigs: Object.fromEntries(Object.entries(this.configs).filter(([, config]) => config && ! config.additional)),
      feature_options: [
        { text: this.$t('status.disabled'), value: 'disabled' },
        { text: this.$t('status.enabled'), value: 'enabled' },
        { text: this.$t('status.optional'), value: 'optional' }
      ],
      featurePaymentTypes: [
        { text: this.$t('admin.plans.perUser'), value: 'user' },
        { text: this.$t('admin.plans.addToBill'), value: 'addon' }
      ],
      previewOpen: this.storedPreviewOpen(),
      previewLoading: false,
      previewRequestId: 0,
      previewTimer: null,
      preview: { status: null, charts: [], instance: null },
      form: useForm({
        configurations: configs,
        additionalConfigs: {}
      }),
      newConfig: {
        name: '',
        type: 'string',
        persistent: false
      },
      showAddNewConfigOptions: false,
      yamlEditorRefs: {},
      firstInvalidYamlConfig: null,
      configTypes: [
        { text: this.$t('admin.plans.configTypes.string'), value: 'string' },
        { text: this.$t('admin.plans.configTypes.int'), value: 'int' },
        { text: this.$t('admin.plans.configTypes.bool'), value: 'bool' },
        { text: this.$t('admin.plans.configTypes.password'), value: 'password' },
        { text: this.$t('admin.plans.configTypes.textarea'), value: 'textarea' }
      ]
    }
  },
  computed: {
    rows () {
      return buildRows(this.configList, this.profileConfigs)
    },
    // Everything the example depends on; a change to it refreshes the preview.
    previewPayload () {
      return JSON.stringify({
        configurations: this.form.configurations,
        additionalConfigs: this.form.additionalConfigs
      })
    }
  },
  watch: {
    previewPayload () {
      if (this.previewOpen) this.schedulePreview()
    }
  },
  mounted () {
    this.scrollToFirstError()
    if (this.previewOpen) this.fetchPreview()
  },
  beforeUnmount () {
    clearTimeout(this.previewTimer)
    // Discard any response still in flight
    this.previewRequestId++
  },
  methods: {
    openVolume (volume) {
      this.editingVolume = volume
      this.volumeForm.defaults({
        enabled: volume.own.enabled ?? volume.effective.enabled,
        ...(volume.follows_quota ? {} : { size: volume.own.size ?? null }),
        storage_class: volume.own.storage_class ?? null,
        access_mode: volume.own.access_mode ?? null
      }).reset()
      this.showVolumeModal = true
    },
    storedPreviewOpen () {
      try {
        return window.localStorage.getItem('plan-configurations-values-preview') === 'open'
      } catch {
        return false
      }
    },
    togglePreview () {
      this.previewOpen = ! this.previewOpen

      try {
        window.localStorage.setItem('plan-configurations-values-preview', this.previewOpen ? 'open' : 'closed')
      } catch {
        // The panel just won't be remembered
      }

      if (this.previewOpen) {
        this.fetchPreview()
      } else {
        clearTimeout(this.previewTimer)
        this.previewRequestId++
        this.previewLoading = false
      }
    },
    schedulePreview () {
      clearTimeout(this.previewTimer)
      this.previewTimer = setTimeout(() => this.fetchPreview(), 500)
    },
    // Makes an example instance on the app's latest version for the preview to borrow
    generatePreview () {
      return this.fetchPreview('/example')
    },
    async fetchPreview (path = '') {
      clearTimeout(this.previewTimer)
      const requestId = ++this.previewRequestId
      this.previewLoading = true

      try {
        const { data } = await axios.post(
          '/admin/apps/' + this.app.slug + '/plans/' + this.plan.id + '/configurations/preview' + path,
          { configurations: this.form.configurations, additionalConfigs: this.form.additionalConfigs }
        )
        // A newer request (or closing the panel) supersedes this response
        if (requestId !== this.previewRequestId) return
        this.preview = data
      } catch {
        if (requestId !== this.previewRequestId) return
        this.preview = { status: 'failed', charts: [], instance: null }
      } finally {
        if (requestId === this.previewRequestId) this.previewLoading = false
      }
    },
    toYaml (values) {
      return stringify(values ?? {})
    },
    hasSeparatorAfter (rowIndex) {
      const row = this.rows[rowIndex]

      if (rowIndex === this.rows.length - 1) return false

      return row.kind === 'groupEnd' || (row.kind === 'config' && ! row.grouped)
    },
    // Defaults are only applied when a config is first created, so a blank value is kept as
    // blank. These let the admin put the default back on any config that differs from it.
    hasDefault (config) {
      return ['string', 'int', 'bool', 'enum', 'textarea'].includes(config.type)
        && config.default !== undefined
        && config.default !== null
    },
    normalizeConfigValue (config, value) {
      if (config.type === 'bool') return !! value
      if (value === null || value === undefined) return ''

      return String(value)
    },
    canResetToDefault (config) {
      if (! this.hasDefault(config)) return false

      return this.normalizeConfigValue(config, this.form.configurations[config.name])
        !== this.normalizeConfigValue(config, config.default)
    },
    resetToDefault (config) {
      this.form.configurations[config.name] = config.default
    },
    setYamlEditorRef (name, el) {
      if (el) {
        this.yamlEditorRefs[name] = el
      } else {
        delete this.yamlEditorRefs[name]
      }
    },
    submit () {
      this.firstInvalidYamlConfig = null

      for (const [name, editor] of Object.entries(this.yamlEditorRefs)) {
        if (! editor.applyChanges() && ! this.firstInvalidYamlConfig) {
          this.firstInvalidYamlConfig = name
        }
      }

      if (this.firstInvalidYamlConfig) {
        const el = document.getElementById('config-' + this.firstInvalidYamlConfig)
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' })
        return
      }

      this.form.put('/admin/apps/' + this.app.slug + '/plans/' + this.plan.id + '/configurations')
    },
    scrollToFirstError () {
      if (! this.errors) return

      const name = Object.keys(this.errors).find(key => key.startsWith('configurations.'))
      if (! name) return

      const configName = name.replace('configurations.', '')
      const el = document.getElementById('config-' + configName)
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' })
    },
    addNewConfig () {
      this.configList[this.newConfig.name] = {
        name: this.newConfig.name,
        type: this.newConfig.type,
        persistent: this.newConfig.persistent,
        additional: true
      }

      this.form.additionalConfigs[this.newConfig.name] = {
        name: this.newConfig.name,
        type: this.newConfig.type,
        persistent: this.newConfig.persistent
      }

      this.form.configurations[this.newConfig.name] = null

      this.newConfig.name = ''
    },
    removeConfig (name) {
      delete this.configList[name]
      delete this.form.configurations[name]
      delete this.form.additionalConfigs[name]
    },
    addArrayItem (prefix) {
      for (const { config, value } of newArrayItem(this.configList, this.profileConfigs, prefix)) {
        this.configList[config.name] = config
        this.form.configurations[config.name] = value
        this.form.additionalConfigs[config.name] = {
          name: config.name,
          type: config.type,
          persistent: config.persistent,
          ...(config.options !== undefined ? { options: config.options } : {})
        }
      }
    },
    removeArrayItem (prefix, index) {
      const map = removalMap(Object.keys(this.configList), prefix, index)
      const configList = {}
      const values = {}
      const additionalConfigs = {}

      for (const [name, config] of Object.entries(this.configList)) {
        const newName = name in map ? map[name] : name
        if (newName === null) continue

        if (newName === name) {
          configList[name] = config
          if (name in this.form.additionalConfigs) additionalConfigs[name] = this.form.additionalConfigs[name]
        } else if (this.profileConfigs[newName]) {
          // Shifted onto a name the profile defines, so it takes the profile's definition back
          configList[newName] = { ...this.profileConfigs[newName] }
        } else {
          configList[newName] = { ...config, name: newName, additional: true }
          additionalConfigs[newName] = {
            name: newName,
            type: config.type,
            persistent: config.persistent,
            ...(config.options !== undefined ? { options: config.options } : {})
          }
        }

        values[newName] = this.form.configurations[name]
      }

      // The profile's configs always exist for the plan, so restore any that the shift left behind
      for (const [name, config] of Object.entries(this.profileConfigs)) {
        const parsed = parseArrayConfigName(name)
        if (! parsed || parsed.prefix !== prefix || name in configList) continue

        configList[name] = { ...config }
        values[name] = config.default ?? (config.type === 'bool' ? false : null)
      }

      this.configList = configList
      this.form.configurations = values
      this.form.additionalConfigs = additionalConfigs
    }
  }
}
</script>

<style scoped>
.config-editor__toolbar {
  display: flex;
  justify-content: flex-end;
  margin: 0.5rem 0;
}

.config-editor {
  display: flex;
  align-items: flex-start;
  gap: 1.5rem;
}

.config-editor__form {
  flex: 1 1 0;
  min-width: 0;
}

.config-editor__preview {
  flex: 0 0 min(34rem, 40%);
  min-width: 0;
  position: sticky;
  top: 1rem;
  max-height: calc(100vh - 2rem);
  overflow-y: auto;
  padding: 1rem;
  border: 1px solid var(--va-background-border);
  border-radius: 0.5rem;
  background: var(--va-background-secondary);
}

.values-preview__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.values-preview__caption {
  font-size: 0.85em;
  margin-bottom: 0.75rem;
}

.values-preview__yaml {
  margin: 0;
  padding: 0.75rem;
  font-size: 0.8em;
  white-space: pre-wrap;
  word-break: break-word;
  border-radius: 0.25rem;
  background: var(--va-background-primary);
}

@media (max-width: 1023px) {
  .config-editor {
    flex-direction: column;
  }

  .config-editor__form,
  .config-editor__preview {
    flex: none;
    width: 100%;
  }

  .config-editor__preview {
    position: static;
    max-height: none;
  }
}

.array-item {
  border-left: 3px solid var(--va-primary);
  padding-left: 1rem;
}

.bool-row {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
}

.array-item-start {
  margin-top: 1rem;
  justify-content: flex-end;
}
</style>
