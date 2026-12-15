<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BulkEditLayout from './BulkEditLayout.vue'
import SettingInput from '@/components/Settings/SettingInput.vue'
import ChartSettingPicker from '@/components/Settings/ChartSettingPicker.vue'
import { headline } from '@/services/arrayConfigs'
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
            </th>
            <th v-for="plan in plans" :key="plan.id" class="plan-col">{{ plan.name }}</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="section in sections" :key="section.id">
            <tr class="bulk-edit__group-row">
              <th :colspan="plans.length + 1" scope="colgroup">{{ section.title }}</th>
            </tr>
            <tr v-for="[key, config] in section.configs" :key="key">
              <td class="setting-label">
                <div>{{ config.label || config.name }}</div>
                <code v-if="(config.label || config.name) !== config.name" class="va-text-secondary" style="font-size:0.8em">{{ config.name }}</code>
                <div v-if="config.persistent"><va-chip size="small" color="warning">{{ $t('admin.plans.activationChip') }}</va-chip></div>
              </td>
              <td v-for="plan in plans" :key="plan.id" :id="'config-' + plan.id + '-' + config.name">
                <SettingInput
                  :ref="el => setInputRef(plan.id, config.name, el)"
                  v-model="form.plans[plan.id].configurations[config.name]"
                  :field="config"
                  :predefined="predefined_values"
                  :min="config.type === 'int' ? 0 : undefined"
                  :errors="errors && errors['plans.' + plan.id + '.configurations.' + config.name]"
                  :placeholder="$t('admin.plans.leavePasswordBlank')"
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
      <ChartSettingPicker v-model="newConfig" :url="chartSettingsUrl" />
      <div class="bulk-edit__buttons">
        <va-button id="confirmAddConfig" icon="add" :disabled="! newConfig.name" @click="addNewConfig">{{ $t('admin.plans.addConfig') }}</va-button>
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
    predefined_values: {
      type: Array,
      default: () => []
    },
    groups: {
      type: Array,
      default: () => []
    },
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
      newConfig: this.emptyNewConfig(),
      form: useForm({
        plan_ids: this.plan_ids,
        plans: plansMap
      }),
      inputRefs: {},
      firstInvalidConfig: null
    }
  },
  computed: {
    // Where the box that adds a setting reads the settings the plans' charts have, when it is opened
    chartSettingsUrl () {
      return '/admin/apps/' + this.app.slug + '/plans/bulk-edit/configurations/chart-settings?' + this.plan_ids.map((id: number) => 'plans[]=' + id).join('&')
    },
    // The settings in the instance page's groups, in the order they first appear
    sections () {
      const titles = Object.fromEntries(this.groups.map(group => [group.id, group.title]))
      const entries = Object.entries(this.configList)
      const ids = [...new Set([...this.groups.map(group => group.id), ...entries.map(([, config]) => config.group ?? 'general')])]

      return ids
        .map(id => ({ id, title: titles[id] ?? headline(id), configs: entries.filter(([, config]) => (config.group ?? 'general') === id) }))
        .filter(section => section.configs.length)
    }
  },
  mounted () {
    this.scrollToFirstError()
  },
  methods: {
    setInputRef (planId, name, el) {
      const key = planId + '.' + name
      if (el) {
        this.inputRefs[key] = el
      } else {
        delete this.inputRefs[key]
      }
    },
    submit () {
      this.firstInvalidConfig = null

      for (const [key, editor] of Object.entries(this.inputRefs)) {
        if (! editor.applyChanges() && ! this.firstInvalidConfig) {
          this.firstInvalidConfig = key
        }
      }

      if (this.firstInvalidConfig) {
        const [planId, ...nameParts] = this.firstInvalidConfig.split('.')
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
    emptyNewConfig () {
      return { name: '', type: 'string', persistent: false, description: null, default: null, options: null }
    },
    addNewConfig () {
      const { name, type, persistent, description, options } = this.newConfig
      if (! name) return

      // What the chart says of the setting is kept with it, so the row shows it after the page is loaded again
      const definition = {
        name,
        type,
        persistent,
        ...(description ? { description } : {}),
        ...(options ? { options } : {}),
        ...(this.newConfig.default !== null ? { default: this.newConfig.default } : {})
      }

      // Add to the config schema so a new row appears in the table
      this.configList[name] = {
        ...definition,
        additional: true,
        label: headline(name),
        group: name.includes('-') ? name.split('-')[0] : 'general'
      }

      // For each plan, add an entry in additionalConfigs and the chart's default as its value
      for (const plan of this.plans) {
        this.form.plans[plan.id].additionalConfigs[name] = { ...definition }
        this.form.plans[plan.id].configurations[name] = this.newConfig.default
      }

      this.newConfig = this.emptyNewConfig()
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

<style scoped>
.bulk-edit__group-row th {
  padding: 0.75rem 1rem 0.375rem;
  font-size: 0.9rem;
  font-weight: 700;
  text-align: left;
  background: var(--va-background-element);
}
</style>
