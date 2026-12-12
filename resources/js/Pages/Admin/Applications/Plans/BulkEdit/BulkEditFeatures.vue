<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BulkEditLayout from './BulkEditLayout.vue'
import SettingInput from '@/components/Settings/SettingInput.vue'
import { useForm } from '@inertiajs/vue3'
import { buildCurrencyPrices, currencyByCode } from '@/constants/currencies'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.bulkEdit') }} - Control Panel</title>
  </Head>
  <div v-if="features.length === 0" class="data-table-empty">
    <va-icon name="extension" size="2rem" />
    <div>{{ $t('admin.plans.noFeatures') }}</div>
  </div>
  <form v-else @submit.prevent="submit">
    <va-scroll-container class="data-table-box" horizontal>
      <table class="data-table bulk-edit-table">
        <thead>
          <tr>
            <th class="setting-col">{{ $t('admin.plans.setting') }}</th>
            <th v-for="plan in plans" :key="plan.id" class="plan-col">{{ plan.name }}</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="(feature, fi) in features" :key="fi">
            <!-- Feature section header -->
            <tr class="section-header">
              <td :colspan="plans.length + 1">
                <strong>{{ feature.label }}</strong>
                <span v-if="feature.description" class="va-text-secondary ml-2" style="font-weight:normal;font-size:0.85em">— {{ feature.description }}</span>
              </td>
            </tr>

            <!-- Status -->
            <tr>
              <td class="setting-label">{{ $t('admin.plans.featureStatus') }}</td>
              <td v-for="plan in plans" :key="plan.id">
                <va-select
                  v-model="form.plans[plan.id].features[feature.value].status"
                  :options="feature_options"
                  value-by="value"
                  text-by="text"
                  immediateValidation
                />
              </td>
            </tr>

            <!-- Feature-specific settings -->
            <template v-for="setting in Object.values(feature.settings ?? {})" :key="setting.name">
              <tr>
                <td class="setting-label pl-4">{{ setting.label }}</td>
                <td v-for="plan in plans" :key="plan.id">
                  <SettingInput
                    v-model="form.plans[plan.id].features[feature.value].settings[setting.name]"
                    :field="setting"
                    :placeholder="setting.secret && plan.settings?.features?.[feature.value]?.secrets_set?.[setting.name] ? $t('admin.plans.secretValueSet') : ''"
                  />
                </td>
              </tr>
            </template>

            <!-- Price and product ID, for each currency -->
            <template v-for="currency in priceCurrencies" :key="currency">
              <tr>
                <td class="setting-label">{{ $t('admin.plans.price') }} ({{ currency }})</td>
                <td v-for="plan in plans" :key="plan.id">
                  <va-input
                    v-model="form.plans[plan.id].features[feature.value].prices[currency].amount"
                    type="number"
                    min="0"
                    step=".01"
                    immediateValidation
                  >
                    <template #prependInner>{{ currencySymbol(currency) }}</template>
                  </va-input>
                </td>
              </tr>
              <tr>
                <td class="setting-label">{{ $t('admin.plans.productID') }} ({{ currency }})</td>
                <td v-for="plan in plans" :key="plan.id">
                  <va-input
                    v-model="form.plans[plan.id].features[feature.value].prices[currency].price_id"
                    immediateValidation
                  />
                </td>
              </tr>
            </template>

            <!-- Payment Type -->
            <tr v-if="!$page.props.tenancy.single">
              <td class="setting-label">{{ $t('admin.plans.howFeatureIsBilled') }}</td>
              <td v-for="plan in plans" :key="plan.id">
                <va-select
                  v-model="form.plans[plan.id].features[feature.value].payment_type"
                  :options="featurePaymentTypes"
                  value-by="value"
                  text-by="text"
                  clearable
                  immediateValidation
                />
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </va-scroll-container>
    <div class="bulk-edit__actions">
      <va-button type="submit" :disabled="form.processing">{{ $t('common.update') }}</va-button>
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
    features: Array,
    errors: Object,
    enabled_currencies: {
      type: Array,
      default: () => ['USD']
    }
  },
  data () {
    const plansMap: Record<number, any> = {}
    for (const plan of this.plans) {
      const planFeatures: Record<string, any> = {}
      for (const feature of Object.values(this.features)) {
        const existing = plan.settings?.features?.[feature.value] ?? {}
        const settingsMap: Record<string, any> = {}
        for (const s of Object.values(feature.settings ?? {}) as any[]) {
          settingsMap[s.name] = existing.settings?.[s.name] ?? ''
        }
        planFeatures[feature.value] = {
          status: existing.status ?? 'disabled',
          prices: buildCurrencyPrices(plan.settings?.features, feature.value, this.enabled_currencies),
          payment_type: existing.payment_type ?? null,
          settings: settingsMap
        }
      }
      plansMap[plan.id] = { features: planFeatures }
    }

    return {
      feature_options: [
        { text: this.$t('status.disabled'), value: 'disabled' },
        { text: this.$t('status.enabled'), value: 'enabled' },
        { text: this.$t('status.optional'), value: 'optional' }
      ],
      featurePaymentTypes: [
        { text: this.$t('admin.plans.perUser'), value: 'user' },
        { text: this.$t('admin.plans.addToBill'), value: 'addon' }
      ],
      form: useForm({
        plan_ids: this.plan_ids,
        plans: plansMap
      })
    }
  },
  computed: {
    // Nobody pays in a single-organization install, so there are no prices to show
    priceCurrencies () {
      return this.$page.props.tenancy.single ? [] : this.enabled_currencies
    }
  },
  methods: {
    currencySymbol (code: string) {
      return currencyByCode(code)?.symbol ?? code
    },
    submit () {
      this.form.put('/admin/apps/' + this.app.slug + '/plans/bulk-edit/features')
    }
  }
}
</script>
