<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import PlanCard from '@/components/cards/PlanCard.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.discover.appPlans') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header id="plans-app-name" :title="app.name" :subtitle="$t('organization.discover.appPlans')" :image="app.slug ? '/images/'+app.slug+'.png' : ''" icon="apps">
      <template #actions>
        <Link :href="'/discover/'+app.slug">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ app.name }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <va-alert v-if="has_suborganizations" id="plans-organization" color="info" icon="info" class="w-full mb-4">
        <div class="font-bold">{{ $t('organization.discover.choosingPlanFor', { name: organization.name }) }}</div>
        <div>{{ $t('organization.discover.choosingPlanForMessage') }}</div>
      </va-alert>
      <div class="plan-grid">
        <plan-card v-for="(plan, index) in plans" :key="index" :plan="plan" :app="app" select fullHeight />
      </div>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    plans: Object,
    app: Object,
    organization: Object,
    has_suborganizations: Boolean
  }
}
</script>
