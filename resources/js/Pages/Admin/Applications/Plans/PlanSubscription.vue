<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import PlanLayout from './PlanLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm } from '@inertiajs/vue3'
import { currencyByCode } from '@/constants/currencies'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.subscription') }} - Control Panel</title>
  </Head>
  <!-- What organizations pay for with this plan. A single-organization install has no subscriptions, so no tab -->
  <form @submit.prevent="form.put('/admin/apps/'+app.slug+'/plans/'+plan.id+'/subscription')">
    <settings-section icon="payments" :title="$t('admin.plans.subscription')" :description="$t('admin.plans.subscriptionDescription')">
      <va-checkbox v-model="form.payment_enabled"
        id="paymentEnabled"
        :label="$t('admin.plans.enablePayment')"
        immediateValidation
        :error="$page.props.errors.payment_enabled"
        :error-messages="$page.props.errors.payment_enabled"
      />
      <va-input
        type="number"
        class="full-width"
        min="0"
        v-model="form.expires_after"
        :label="$t('admin.plans.expiresAfter')"
        :messages="$t('admin.plans.expiresAfterCaption')"
        id="expiresAfter"
        immediateValidation
        :error="$page.props.errors.expires_after"
        :error-messages="$page.props.errors.expires_after"
      >
        <template #appendInner>
          {{ $t('admin.plans.days') }}
        </template>
      </va-input>
      <va-input
        type="number"
        class="full-width"
        min="0"
        v-model="form.trial_for"
        id="trialFor"
        :label="$t('admin.plans.trialPeriodFor')"
        :messages="$t('admin.plans.trialPeriodForCaption')"
        immediateValidation
        :error="$page.props.errors.trial_for"
        :error-messages="$page.props.errors.trial_for"
      >
        <template #appendInner>
          {{ $t('admin.plans.days') }}
        </template>
      </va-input>
    </settings-section>

    <settings-section icon="checklist" :title="$t('admin.plans.displayedFeatures')" :description="$t('admin.plans.displayedFeaturesDescription')">
      <template v-for="(feature, index) in form.displayed_features" :key="index">
        <div class="settings-section__row">
          <va-input class="full-width" v-model="form.displayed_features[index]['name']"
            :label="$t('admin.plans.name')"
            immediateValidation
            :error="$page.props.errors.displayed_features"
            :error-messages="$page.props.errors.displayed_features"
            />
          <va-input class="full-width" v-model="form.displayed_features[index]['description']"
            :label="$t('admin.plans.description')"
            immediateValidation
            :error="$page.props.errors.displayed_features"
            :error-messages="$page.props.errors.displayed_features"
            >
            <template #append>
              <va-icon name="entypo-cancel" color="danger" style="cursor:pointer" @click="removeFeature(index)" />
            </template>
          </va-input>
        </div>
      </template>
      <div>
        <va-button type="button" preset="secondary" icon="add" @click="addNewFeature()">{{ $t('admin.plans.addFeature') }}</va-button>
      </div>
    </settings-section>

    <settings-section icon="inventory_2" :title="$t('admin.plans.baseOptions')">
      <div v-for="currency in enabled_currencies" :key="currency" class="settings-section__row">
        <va-input
          :id="'base-price-' + currency"
          type="number"
          v-model="form.prices.base[currency].amount"
          :label="$t('admin.plans.price') + ' (' + currency + ')'"
          :messages="$t('admin.plans.basePriceCaption')"
          class="full-width"
          immediateValidation
          min="0"
          step=".01"
        >
          <template #prependInner>{{ currencySymbol(currency) }}</template>
        </va-input>
        <va-input :id="'base-price-id-' + currency"
          v-model="form.prices.base[currency].price_id"
          :label="$t('admin.plans.productID') + ' (' + currency + ')'"
          :messages="$t('admin.plans.productIDCaption')"
          class="full-width"
        />
      </div>
    </settings-section>

    <settings-section icon="person" :title="$t('admin.plans.standardUsers')">
      <div v-for="currency in enabled_currencies" :key="currency" class="settings-section__row">
        <va-input
          :id="'standard-price-' + currency"
          type="number"
          v-model="form.prices.standard[currency].amount"
          :label="$t('admin.plans.price') + ' (' + currency + ')'"
          :messages="$t('admin.plans.standardUserPriceCaption')"
          class="full-width"
          immediateValidation
          min="0"
          step=".01"
        >
          <template #prependInner>{{ currencySymbol(currency) }}</template>
        </va-input>
        <va-input :id="'standard-price-id-' + currency"
          v-model="form.prices.standard[currency].price_id"
          :label="$t('admin.plans.productID') + ' (' + currency + ')'"
          :messages="$t('admin.plans.productIDCaption')"
          class="full-width"
        />
      </div>
    </settings-section>

    <settings-section icon="person_outline" :title="$t('admin.plans.basicUsers')">
      <div v-for="currency in enabled_currencies" :key="currency" class="settings-section__row">
        <va-input
          :id="'basic-price-' + currency"
          type="number"
          v-model="form.prices.basic[currency].amount"
          :label="$t('admin.plans.price') + ' (' + currency + ')'"
          :messages="$t('admin.plans.basicUserPriceCaption')"
          class="full-width"
          immediateValidation
          min="0"
          step=".01"
        >
          <template #prependInner>{{ currencySymbol(currency) }}</template>
        </va-input>
        <va-input :id="'basic-price-id-' + currency"
          v-model="form.prices.basic[currency].price_id"
          :label="$t('admin.plans.productID') + ' (' + currency + ')'"
          :messages="$t('admin.plans.productIDCaption')"
          class="full-width"
        />
      </div>
      <va-input
        v-model="form.basic.amount"
        class="full-width"
        :label="$t('admin.plans.usersPerPriceCaption')"
        :messages="$t('admin.plans.usersPerPriceCaption')"
        id="basicAmount"
        immediateValidation
        type="number"
        min="0"
        step="1"
      >
        <template #appendInner>
          {{ $t('admin.plans.gb') }}
        </template>
      </va-input>
    </settings-section>

    <settings-section v-if="app.can.additional_user_storage" icon="storage" :title="$t('admin.plans.additionalStorage')">
      <div v-for="currency in enabled_currencies" :key="currency" class="settings-section__row">
        <va-input
          :id="'storage-price-' + currency"
          type="number"
          v-model="form.prices.storage[currency].amount"
          :label="$t('admin.plans.price') + ' (' + currency + ')'"
          :messages="$t('admin.plans.additionalStoragePriceCaption')"
          class="full-width"
          immediateValidation
          min="0"
          step=".01"
        >
          <template #prependInner>{{ currencySymbol(currency) }}</template>
        </va-input>
        <va-input :id="'storage-price-id-' + currency"
          v-model="form.prices.storage[currency].price_id"
          :label="$t('admin.plans.productID') + ' (' + currency + ')'"
          :messages="$t('admin.plans.productIDCaption')"
          class="full-width"
        />
      </div>
      <va-input
        v-model="form.storage.amount"
        class="full-width"
        :label="$t('admin.plans.quantity')"
        :messages="$t('admin.plans.additionalStorageQuantityCaption')"
        id="storageAmount"
        immediateValidation
        type="number"
        min="0"
        step="1"
      >
        <template #appendInner>
          {{ $t('admin.plans.gb') }}
        </template>
      </va-input>
    </settings-section>

    <settings-footer>
      <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
    </settings-footer>
  </form>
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
    enabled_currencies: {
      type: Array,
      default: () => ['USD']
    }
  },
  data () {
    // Every component gets a price for every enabled currency, from its saved prices
    // (or the single price older plans have, for the first currency)
    const buildCurrencyPrices = (component) => {
      const result = {}
      for (const currency of this.enabled_currencies) {
        const perCurrency = this.plan.settings?.[component]?.prices?.[currency]
        result[currency] = {
          amount: perCurrency?.amount ?? this.plan.settings?.[component]?.price ?? null,
          price_id: perCurrency?.price_id ?? (currency === this.enabled_currencies[0] ? (this.plan.settings?.[component]?.price_id ?? '') : '')
        }
      }
      return result
    }

    return {
      form: useForm({
        payment_enabled: this.plan.payment_enabled,
        displayed_features: [...(this.plan.features ?? [])],
        expires_after: this.plan.expires_after,
        trial_for: this.plan.trial_for,
        basic: {
          amount: this.plan.settings.basic.amount
        },
        storage: {
          amount: this.plan.settings.storage.amount
        },
        prices: {
          base: buildCurrencyPrices('base'),
          standard: buildCurrencyPrices('standard'),
          basic: buildCurrencyPrices('basic'),
          storage: buildCurrencyPrices('storage')
        }
      })
    }
  },
  methods: {
    addNewFeature () {
      this.form.displayed_features.push({
        name: '',
        description: ''
      })
    },
    removeFeature (index) {
      this.form.displayed_features.splice(index, 1)
    },
    currencySymbol (code) {
      return currencyByCode(code)?.symbol ?? code
    }
  }
}
</script>
