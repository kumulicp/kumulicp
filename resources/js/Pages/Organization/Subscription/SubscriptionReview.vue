<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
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
    <title>{{ $t('organization.subscription.planReview') }} - Control Panel</title>
  </Head>
  <div class="aside-layout">
    <va-card>
      <settings-header :title="$t('organization.subscription.planReview')" :subtitle="plan.name" icon="shopping_cart" />
      <va-card-content>
        <settings-section
          v-if="plan.payment_enabled"
          icon="credit_card"
          :title="$t('organization.subscription.paymentMethod')"
          :description="$t('organization.subscription.paymentMethodDescription')"
          stacked
        >
          <credit-card v-model:hasDefaultPaymentMethod="hasDefaultPaymentMethod" :driver="driver" />
        </settings-section>
        <div v-else class="data-table-empty">
          <va-icon name="thumb_up" size="2rem" />
          <div>{{ $t('organization.subscription.nothingLeft') }}</div>
        </div>
        <settings-footer v-if="!plan.payment_enabled || hasDefaultPaymentMethod">
          <va-button id="subscribe" :disabled="form.processing" @click="form.post('/subscription/'+organization.id+'/plans/'+plan.id)">{{ $t('organization.subscription.subscribe') }}</va-button>
        </settings-footer>
      </va-card-content>
    </va-card>

    <div class="aside-layout__aside">
      <pricing-card :prices="prices" :total="total" :perApp="plan.type === 'app'" />
      <plan-card :plan="plan" />
    </div>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    organization: Object,
    plan: Object,
    prices: Object,
    total: Number,
    driver: String,
    has_payment_method: Boolean
  },
  data () {
    console.log(this.driver)
    return {
      hasDefaultPaymentMethod: this.has_payment_method,
      form: useForm({
      })
    }
  }
}
</script>
