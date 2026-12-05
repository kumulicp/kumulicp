<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BulkEditLayout from './BulkEditLayout.vue'
import YamlEditor from '@/components/YamlEditor.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.bulkEdit') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="submit">
    <va-scroll-container class="data-table-box" horizontal>
      <table class="data-table bulk-edit-table">
        <thead>
          <tr>
            <th class="setting-col">
              <div>{{ $t('admin.plans.configurations') }}</div>
              <div class="va-text-secondary" style="font-size:0.8em;font-weight:normal">{{ $t('admin.plans.persistentSetting') }}</div>
            </th>
            <th v-for="plan in plans" :key="plan.id" class="plan-col">{{ plan.name }}</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="(config, key) in configList" :key="key">
            <tr>
              <td class="setting-label">
                <div>{{ config.name }}</div>
                <div class="va-text-secondary" style="font-size:0.8em">{{ config.persistent }}</div>
              </td>
              <td v-for="plan in plans" :key="plan.id" :id="'config-' + plan.id + '-' + config.name">
                <va-input
                  v-if="config.type === 'string'"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  immediateValidation
                />
                <va-input
                  v-else-if="config.type === 'int'"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  type="number"
                  min="0"
                  immediateValidation
                />
                <va-checkbox
                  v-else-if="config.type === 'bool'"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  immediateValidation
                />
                <YamlEditor
                  v-else-if="config.type === 'yaml'"
                  :ref="el => setYamlEditorRef(plan.id, config.name, el)"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  :error-messages="errors && errors['plans.' + plan.id + '.configurations.' + config.name]"
                />
                <va-input
                  v-else-if="config.type === 'json'"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  immediateValidation
                />
                <va-input
                  v-else-if="config.type === 'password'"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  type="password"
                  immediateValidation
                  :placeholder="$t('admin.plans.leavePasswordBlank')"
                />
                <va-select
                  v-else-if="config.type === 'enum'"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  :options="config.options"
                  value-by="value"
                  text-by="text"
                  searchable
                  immediateValidation
                />
                <va-textarea
                  v-else-if="config.type === 'textarea'"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  immediateValidation
                  class="full-width"
                  max-rows="6"
                />
                <va-button
                  v-if="config.additional"
                  color="backgroundSecondary"
                  size="small"
                  class="ml-1"
                  @click="removeConfig(key)"
                  :title="$t('admin.plans.removeConfig')"
                >
                  <va-icon name="entypo-cancel" color="danger" />
                </va-button>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </va-scroll-container>

    <p class="data-table__muted mt-3 mb-0">{{ $t('admin.plans.persistentSettingsNotice') }}</p>

    <!-- A setting for every selected plan at once -->
    <div v-if="showAddNewConfigOptions" class="bulk-edit__new-config">
      <h3 class="bulk-edit__heading">{{ $t('admin.plans.addConfig') }}</h3>
      <div class="bulk-edit__new-config-fields">
        <va-input
          id="new-config-name"
          v-model="newConfig.name"
          :label="$t('admin.plans.name')"
          :messages="$t('admin.plans.newNameMessage')"
        />
        <va-select
          v-model="newConfig.type"
          :options="configTypes"
          :label="$t('admin.plans.configType')"
          value-by="value"
          text-by="text"
          searchable
        />
        <va-checkbox
          v-model="newConfig.persistent"
          :label="$t('admin.plans.persistentSetting')"
          :messages="$t('admin.plans.persistentSettingMessage')"
          immediateValidation
        />
      </div>
      <div class="bulk-edit__buttons">
        <va-button id="confirmAddConfig" icon="add" @click="addNewConfig">{{ $t('admin.plans.addConfig') }}</va-button>
        <va-button preset="secondary" border-color="primary" @click="showAddNewConfigOptions = false">{{ $t('admin.plans.hide') }}</va-button>
      </div>
    </div>

    <div class="bulk-edit__actions">
      <va-button type="submit" :disabled="form.processing">{{ $t('common.update') }}</va-button>
      <va-button v-if="!showAddNewConfigOptions" id="addNewConfigButton" preset="secondary" border-color="primary" icon="add" @click="showAddNewConfigOptions = true">{{ $t('admin.plans.addConfig') }}</va-button>
    </div>
  </form>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(BulkEditLayout, () => page))
  },
  props: {
    app: Object,
    plans: Array,
    plan_ids: Array,
    config_schema: Object,
    errors: Object
  },
  data () {
    // Build per-plan configuration values keyed by plan id
    const plansMap: Record<number, any> = {}
    for (const plan of this.plans) {
      const configs: Record<string, any> = {}
      for (const [key, config] of Object.entries(plan.configs ?? {})) {
        if (config) {
          configs[key] = (config as any).value
        }
      }
      plansMap[plan.id] = {
        configurations: configs,
        additionalConfigs: {}
      }
    }

    return {
      configList: { ...this.config_schema },
      showAddNewConfigOptions: false,
      newConfig: {
        name: '',
        type: 'string',
        persistent: false
      },
      configTypes: [
        { text: this.$t('admin.plans.configTypes.string'), value: 'string' },
        { text: this.$t('admin.plans.configTypes.int'), value: 'int' },
        { text: this.$t('admin.plans.configTypes.bool'), value: 'bool' },
        { text: this.$t('admin.plans.configTypes.password'), value: 'password' },
        { text: this.$t('admin.plans.configTypes.textarea'), value: 'textarea' }
      ],
      form: useForm({
        plan_ids: this.plan_ids,
        plans: plansMap
      }),
      yamlEditorRefs: {},
      firstInvalidYamlConfig: null
    }
  },
  mounted () {
    this.scrollToFirstError()
  },
  methods: {
    setYamlEditorRef (planId, name, el) {
      const key = planId + '.' + name
      if (el) {
        this.yamlEditorRefs[key] = el
      } else {
        delete this.yamlEditorRefs[key]
      }
    },
    submit () {
      this.firstInvalidYamlConfig = null

      for (const [key, editor] of Object.entries(this.yamlEditorRefs)) {
        if (! editor.applyChanges() && ! this.firstInvalidYamlConfig) {
          this.firstInvalidYamlConfig = key
        }
      }

      if (this.firstInvalidYamlConfig) {
        const [planId, ...nameParts] = this.firstInvalidYamlConfig.split('.')
        const el = document.getElementById('config-' + planId + '-' + nameParts.join('.'))
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' })
        return
      }

      this.form.put('/admin/apps/' + this.app.slug + '/plans/bulk-edit/configurations')
    },
    scrollToFirstError () {
      if (! this.errors) return

      const match = Object.keys(this.errors)
        .find(key => /^plans\.\d+\.configurations\./.test(key))
      if (! match) return

      const [, planId, configName] = match.match(/^plans\.(\d+)\.configurations\.(.+)$/)
      const el = document.getElementById('config-' + planId + '-' + configName)
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' })
    },
    addNewConfig () {
      if (!this.newConfig.name) return

      // Add to the config schema so a new row appears in the table
      this.configList[this.newConfig.name] = {
        name: this.newConfig.name,
        type: this.newConfig.type,
        persistent: this.newConfig.persistent,
        additional: true
      }

      // For each plan, add an entry in additionalConfigs and a null configurations value
      for (const plan of this.plans) {
        this.form.plans[plan.id].additionalConfigs[this.newConfig.name] = {
          name: this.newConfig.name,
          type: this.newConfig.type,
          persistent: this.newConfig.persistent
        }
        this.form.plans[plan.id].configurations[this.newConfig.name] = null
      }

      this.newConfig.name = ''
      this.showAddNewConfigOptions = false
    },
    removeConfig (key: string) {
      delete this.configList[key]
      for (const plan of this.plans) {
        delete this.form.plans[plan.id].configurations[key]
        delete this.form.plans[plan.id].additionalConfigs[key]
      }
    }
  }
}
</script>
