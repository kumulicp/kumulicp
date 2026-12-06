<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppCustomizations from '@/components/App/AppCustomizations.vue'
import CreditCard from '@/components/CreditCard.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import PlanCard from '@/components/cards/PlanCard.vue'
import PricingCard from '@/components/cards/PricingCard.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ app.label }} - Control Panel</title>
  </Head>
  <div class="aside-layout">
    <va-card>
      <settings-header
        :title="$t('organization.apps.planSettings', { label: app.label })"
        :subtitle="plan.name"
        icon="apps"
      />
      <va-card-content>
        <form @submit.prevent="form.put('/apps/'+app.id+'/plans/'+plan.id+'/select')">
          <settings-section
            v-if="plan.payment_enabled"
            icon="credit_card"
            :title="$t('organization.subscription.paymentMethod')"
            :description="$t('organization.subscription.paymentMethodDescription')"
            stacked
          >
            <credit-card v-model:hasDefaultPaymentMethod="hasDefaultPaymentMethod" :driver="driver" />
          </settings-section>
          <settings-section
            v-if="customizations && Object.keys(customizations).length"
            icon="tune"
            :title="$t('organization.discover.customizations')"
            stacked
          >
            <app-customizations :customizations="customizations" :customizations_form="form.customizations" @update:customizations="updateCustomizations($event)" />
          </settings-section>
          <settings-footer>
            <va-button type="submit" :disabled="form.processing">{{ $t('plan.change') }}</va-button>
          </settings-footer>
        </form>
      </va-card-content>
    </va-card>

    <div class="aside-layout__aside">
      <plan-card :plan="plan" :app="app" />
      <pricing-card :prices="prices" :total="total" />
    </div>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    app: Object,
    plan: Object,
    customizations: Object,
    prices: Object,
    total: Number,
    driver: String,
    has_payment_method: Boolean
  },
  data () {
    const customizationsForm = {}
    Object.keys(this.customizations).forEach((name) => {
      customizationsForm[name] = false
    })

    return {
      hasDefaultPaymentMethod: this.has_payment_method,
      form: useForm({
        customizations: customizationsForm
      })
    }
  },
  methods: {
    updateCustomizations (event) {
      this.form.customizations = event
    }
  }
}
</script>
