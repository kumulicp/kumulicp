<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import PlanLayout from './PlanLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingInput from '@/components/Settings/SettingInput.vue'
import KeepersModal from '@/components/Settings/KeepersModal.vue'
import { useForm } from '@inertiajs/vue3'
import { buildCurrencyPrices, currencyByCode } from '@/constants/currencies'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.editPlan') }} - Control Panel</title>
  </Head>
  <div v-if="features.length === 0" class="data-table-empty">
    <va-icon name="extension" size="2rem" />
    <div>{{ $t('admin.plans.noFeatures') }}</div>
  </div>
  <form v-else @submit.prevent="form.put('/admin/apps/'+app.slug+'/plans/'+plan.id+'/features')">
    <settings-section
      v-for="(feature, index) in features"
      :key="index"
      icon="extension"
      :title="feature.label"
      :description="feature.description"
    >
      <template v-if="overriding.own[feature.value]" #actions>
        <va-chip size="small" outline color="primary" class="cursor-pointer" role="button" tabindex="0" @click="showOverriding(feature)" @keyup.enter="showOverriding(feature)">
          {{ $t('admin.plans.featureKeepOwn', overriding.own[feature.value]) }}
        </va-chip>
      </template>
      <va-select
        v-model="form['features'][feature.value]['status']"
        :options="feature_options"
        :label="$t('admin.plans.featureStatus')"
        immediateValidation
        class="full-width"
        value-by="value"
        text-by="text"
        />
      <template v-if="features[feature.value]['settings']">
        <div v-for="setting in Object.values(feature.settings)" :key="setting.name" class="plan-feature__setting">
          <label class="plan-feature__label" :for="'feature-' + feature.value + '-' + setting.name">{{ setting.label }}</label>
          <SettingInput
            :id="'feature-' + feature.value + '-' + setting.name"
            v-model="form['features'][feature.value]['settings'][setting.name]"
            :field="setting"
            :placeholder="setting.secret && plan.settings.features[feature.value]?.secrets_set?.[setting.name] ? $t('admin.plans.secretValueSet') : ''"
          />
        </div>
      </template>
      <!-- Billing is for the plans organizations subscribe to, which a single-organization install has none of -->
      <template v-if="!plan.hidden && !$page.props.tenancy.single">
        <div v-for="currency in enabled_currencies" :key="currency" class="settings-section__row">
          <va-input
            v-model="form['features'][feature.value]['prices'][currency]['amount']"
            type="number"
            :label="$t('admin.plans.price') + ' (' + currency + ')'"
            immediateValidation
            min="0"
            step=".01"
            class="full-width"
          >
            <template #prependInner>
              {{ currencySymbol(currency) }}
            </template>
          </va-input>
          <va-input
            v-model="form['features'][feature.value]['prices'][currency]['price_id']"
            :label="$t('admin.plans.productID') + ' (' + currency + ')'"
            immediateValidation
            class="full-width"
          />
        </div>
        <va-select
          v-model="form['features'][feature.value]['payment_type']"
          immediateValidation
          clearable
          value-by="value"
          text-by="text"
          class="full-width"
          :label="$t('admin.plans.howFeatureIsBilled')"
          :options="featurePaymentTypes"
          :error="$page.props.errors.payment_type"
          :error-messages="$page.props.errors.payment_type"
        />
      </template>
    </settings-section>

    <settings-footer>
      <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
    </settings-footer>
  </form>
  <KeepersModal v-model="overridingOpen" :title="overridingFor ? $t('admin.plans.featureKeepersTitle', { name: overridingFor.label }) : ''" :url="overridingUrl" />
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
    features: Object,
    overriding: {
      type: Object,
      default: () => ({ apps: 0, own: {} })
    },
    enabled_currencies: {
      type: Array,
      default: () => ['USD']
    }
  },
  data () {
    // Every feature gets a price for every enabled currency, from its saved prices
    // (or the single price older plans have, for the first currency)
    const planFeatures = this.plan.settings.features ?? {}
    const features: Record<string, any> = {}
    for (const [name, feature] of Object.entries(planFeatures)) {
      features[name] = { ...feature, prices: buildCurrencyPrices(planFeatures, name, this.enabled_currencies) }
    }

    return {
      overridingOpen: false,
      overridingFor: null,
      overridingUrl: '',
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
        features
      })
    }
  },
  methods: {
    showOverriding (feature: any) {
      this.overridingFor = feature
      this.overridingUrl = '/admin/apps/' + this.app.slug + '/plans/' + this.plan.id + '/features/' + encodeURIComponent(feature.value) + '/instances'
      this.overridingOpen = true
    },
    currencySymbol (code: string) {
      return currencyByCode(code)?.symbol ?? code
    }
  }
}
</script>

<style scoped>
.plan-feature__setting {
  margin-bottom: 0.75rem;
}

.plan-feature__label {
  display: block;
  margin-bottom: 0.25rem;
  font-size: 0.875rem;
  font-weight: 600;
}
</style>
