<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import PlanCard from '@/components/cards/PlanCard.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'

</script>
<template>
  <Head>
    <title>{{ $t('organization.subscription.plansTitle') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="$t('organization.subscription.organizationPlans', { name: organization.name })" icon="workspace_premium" />
    <va-card-content>
      <div class="plan-grid">
        <plan-card
          v-for="(plan, index) in plans"
          :key="index"
          :plan="plan"
          :select="!plan.current"
          :current="plan.current"
          :unavailable="plan.unavailable"
          :unavailable-reason="plan.unavailable_reason"
          fullHeight
        />
      </div>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    organization: Object,
    plans: Object
  }
}
</script>

<style lang="scss"></style>
