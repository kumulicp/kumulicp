<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BillingSyncNotice from '@/components/BillingSyncNotice.vue'
import OrganizationFilterControl from '@/components/OrganizationFilterControl.vue'
import PricingCard from '@/components/cards/PricingCard.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import PlanTable from '@/components/Subscription/PlanTable.vue'
import { useForm } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('organization.subscription.plansTitle') }} - Control Panel</title>
  </Head>
  <BillingSyncNotice />
  <div class="row">
    <div class="flex flex-col xs12 lg8">
      <va-card class="mb-4">
        <settings-header
          :title="$t('organization.subscription.plansTitle')"
          :subtitle="$t('organization.subscription.plansDescription')"
          icon="workspace_premium"
        >
          <template #actions>
            <organization-filter-control :selected="organization_filter" />
          </template>
        </settings-header>

        <va-card-content>
          <settings-section
            v-if="show_organization"
            stacked
            icon="business"
            :title="organization.name"
            :description="$t('organization.subscription.planCount', plans.length)"
          >
            <plan-table
              :plans="plans"
              @unsubscribe="unsubscribe($event, organization)"
              @resubscribe="resubscribe($event, organization)"
              @deactivate="deactivate($event, organization)"
              @reactivate="reactivate($event, organization)"
            />
          </settings-section>

          <settings-section
            v-for="suborg in suborgs"
            :key="suborg.id"
            stacked
            icon="account_tree"
            :title="suborg.name"
            :description="$t('organization.subscription.planCount', suborg.plans.length)"
          >
            <plan-table
              :plans="suborg.plans"
              @unsubscribe="unsubscribe($event, suborg)"
              @resubscribe="resubscribe($event, suborg)"
              @deactivate="deactivate($event, suborg)"
              @reactivate="reactivate($event, suborg)"
            />
          </settings-section>
        </va-card-content>
      </va-card>
      <va-modal v-model="showUnsubscribeModal" hide-default-actions :title="$t('organization.subscription.cancelSubscriptionTitle')"
        :message="$t('messages.unsubscribe', {plan: plan.name})">
        <template #footer>
          <va-button color="backgroundSecondary" @click="showUnsubscribeModal = false">
            {{ $t('common.cancel') }}
          </va-button>
          <va-button id="delete" color="danger"
            @click="cancel.delete('/subscription/'+selectedOrganization.id); showUnsubscribeModal = !showUnsubscribeModal">{{ $t('plan.unsubscribe') }}</va-button>
        </template>
      </va-modal>
      <va-modal v-model="showResubscribeModal" hide-default-actions :title="$t('organization.subscription.cancelUnsubscribeTitle')"
        :message="$t('messages.resubscribe', {app: plan.entity.name})">
        <template #footer>
          <va-button color="backgroundSecondary" @click="showResubscribeModal = false">
            {{ $t('common.cancel') }}
          </va-button>
          <va-button id="delete" color="success"
            @click="cancel.post('/subscription/'+selectedOrganization.id+'/resubscribe'); showResubscribeModal = !showResubscribeModal">{{ $t('plan.resubscribe') }}</va-button>
        </template>
      </va-modal>
      <va-modal v-model="showDeactivateModal" hide-default-actions :title="$t('organization.subscription.deactivateAppTitle')"
        :message="$t('messages.deactivate', {app: plan.entity.name})">
        <template #footer>
          <va-button color="backgroundSecondary" @click="showDeactivateModal = false">
            {{ $t('common.cancel') }}
          </va-button>
          <va-button id="delete" color="danger"
            @click="cancel.delete('/apps/'+plan.entity.id); showDeactivateModal = !showDeactivateModal">{{ $t('plan.deactivate') }}</va-button>
        </template>
      </va-modal>
      <va-modal v-model="showReactivateModal" hide-default-actions :title="$t('organization.subscription.cancelDeactivatingTitle')"
        :message="$t('messages.reactivate', {app: plan.entity.name})">
        <template #footer>
          <va-button color="backgroundSecondary" @click="showReactivateModal = false">
            {{ $t('common.cancel') }}
          </va-button>
          <va-button id="delete" color="success"
            @click="cancel.post('/apps/'+plan.entity.id+'/reactivate'); showReactivateModal = !showReactivateModal">{{ $t('plan.reactivate') }}</va-button>
        </template>
      </va-modal>
    </div>
    <div v-if="prices.length > 0" class="flex flex-col xs12 lg4">
      <pricing-card :prices="prices" />
    </div>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    organization: Object,
    show_organization: Boolean,
    organization_filter: Number,
    plans: Object,
    prices: Object,
    suborgs: Object
  },
  data () {
    return {
      showUnsubscribeModal: false,
      showResubscribeModal: false,
      showDeactivateModal: false,
      showReactivateModal: false,
      plan: {
        entity: {}
      },
      cancel: useForm({}),
      selectedOrganization: {}
    }
  },
  methods: {
    unsubscribe (plan, org) {
      this.showUnsubscribeModal = true
      this.plan = plan
      this.selectedOrganization = org
    },
    resubscribe (plan, org) {
      this.showResubscribeModal = true
      this.plan = plan
      this.selectedOrganization = org
    },
    deactivate (plan, org) {
      this.showDeactivateModal = true
      this.plan = plan
      this.selectedOrganization = org
    },
    reactivate (plan, org) {
      this.showReactivateModal = true
      this.plan = plan
      this.selectedOrganization = org
    }
  }
}
</script>
