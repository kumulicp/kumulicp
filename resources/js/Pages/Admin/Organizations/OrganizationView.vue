<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import OrganizationLayout from './OrganizationLayout.vue'
import ChangeSummary from '@/components/updates/ChangeSummary.vue'
import SettingsSection from '@/components/SettingsSection.vue'

</script>

<template>
  <Head>
    <title>{{ $t('admin.organizations.organizationOverview') }} - Control Panel</title>
  </Head>
  <va-alert v-if="subscription_updates.length > 0" id="subscriptionOutOfDate" color="warning" icon="warning" class="mb-4">
    <div>{{ $t('admin.updates.subscriptionOutOfDate', { aspects: subscription_updates.map(update => update.label).join(', ') }) }}</div>
    <div v-for="change in subscriptionChanges" :key="change ? change.id : 'none'">
      <ChangeSummary :change="change" />
    </div>
    <va-button id="updateSubscription" class="mt-2" size="small" @click="updateSubscription">{{ $t('admin.updates.update') }}</va-button>
  </va-alert>
  <div class="organization-view">
    <div class="organization-view__sections">
      <settings-section icon="info" :title="$t('admin.organizations.details')" :description="$t('admin.organizations.detailsDescription')">
        <dl class="settings-facts">
          <template v-if="organization.description">
            <dt>{{ $t('admin.organizations.description') }}</dt>
            <dd id="organizationDescription">{{ organization.description }}</dd>
          </template>
          <dt>{{ $t('admin.organizations.address') }}</dt>
          <dd id="organizationAddress">
            <div v-if="organization.street">{{ organization.street }}</div>
            <div>{{ [organization.city, organization.state, organization.zipcode].filter(Boolean).join(', ') }}</div>
            <div v-if="organization.country">{{ organization.country }}</div>
          </dd>
          <dt>{{ $t('admin.organizations.primaryContact') }}</dt>
          <dd id="organizationContact">
            <div>{{ organization.contact_name }}</div>
            <a v-if="organization.contact_email" :href="'mailto:' + organization.contact_email">{{ organization.contact_email }}</a>
            <div v-if="organization.contact_phone_number">{{ organization.contact_phone_number }}</div>
          </dd>
        </dl>
      </settings-section>

      <settings-section stacked icon="apps" :title="$t('admin.organizations.appsAndPlans')" :description="$t('admin.organizations.appsAndPlansDescription')">
        <div class="data-table-box">
          <table class="data-table" id="appsAndPlans">
            <thead>
              <tr>
                <th>{{ $t('admin.organizations.app') }}</th>
                <th>{{ $t('admin.organizations.plan') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr id="basePlan">
                <td class="data-table__muted">{{ $t('admin.organizations.basePlan') }}</td>
                <td><Link :href="'/admin/service/plans/'+base_plan.id">{{ base_plan.name }}</Link></td>
              </tr>
              <tr v-for="app in apps" :key="app.id" :id="'app-' + app.id">
                <td>
                  <div class="data-table__chips">
                    <Link :href="'/admin/organizations/'+organization.id+'/apps/'+app.id" class="data-table__name">{{ app.name }}</Link>
                    <va-chip
                      v-for="update in app.updates"
                      :key="update.key"
                      size="small"
                      color="warning"
                      class="out-of-date"
                    >{{ update.label }}</va-chip>
                  </div>
                </td>
                <td><Link :href="'/admin/apps/'+app.app_slug+'/plans/'+app.plan.id">{{ app.plan.name }}</Link></td>
              </tr>
            </tbody>
          </table>
        </div>
      </settings-section>

      <settings-section
        v-if="subscription_stats.length > 0 || !$page.props.tenancy.single"
        stacked
        icon="receipt_long"
        :title="$t('admin.organizations.subscription')"
        :description="$t('admin.organizations.subscriptionDescription')"
      >
        <template v-if="!$page.props.tenancy.single" #actions>
          <va-button preset="secondary" icon="swap_horiz" id="changePlan" @click="openChangePlan">{{ $t('admin.organizations.changePlan') }}</va-button>
          <va-button v-if="subscription_stats.length > 0" preset="secondary" icon="sell" id="discountCodeButton" @click="openDiscountCode">
            {{ base_plan.discount_id ? $t('admin.organizations.editDiscountCode') : $t('admin.organizations.addDiscountCode') }}
          </va-button>
          <va-button preset="secondary" icon="sync" id="forceUpdateSubscription" :loading="forcingUpdate" @click="forceUpdateSubscription">
            {{ $t('admin.organizations.forceUpdateSubscription') }}
          </va-button>
        </template>
        <div v-for="(item, index) in subscription_stats" :key="index" class="subscription-stats">
          <div>
            <h3 class="subscription-stats__title">{{ item.name }}</h3>
            <p v-if="item.notice" class="trial-notice">{{ item.notice }}</p>
          </div>
          <div class="data-table-box">
            <table class="data-table">
              <thead>
                <tr>
                  <th>{{ $t('organization.subscription.description') }}</th>
                  <th class="data-table__number">{{ $t('organization.subscription.quantity') }}</th>
                  <th class="data-table__number">{{ $t('admin.plans.price') }}</th>
                  <th>{{ $t('organization.subscription.forEvery') }}</th>
                  <th class="data-table__number">{{ $t('organization.subscription.total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(stat, statIndex) in item.stats" :key="statIndex">
                  <td>{{ stat.label }}</td>
                  <td class="data-table__number">{{ stat.quantity }}</td>
                  <td class="data-table__number"><span v-if="stat.price">$</span>{{ stat.price }}</td>
                  <td class="data-table__muted">{{ stat.unit }}</td>
                  <td class="data-table__number">${{ stat.total_price }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <p v-if="subscription_stats.length === 0" class="data-table-empty">{{ $t('admin.organizations.noSubscription') }}</p>
      </settings-section>

      <settings-section
        v-if="!$page.props.tenancy.single"
        icon="delete_forever"
        :title="$t('admin.organizations.deactivation')"
        :description="$t('admin.organizations.deactivationDescription')"
      >
        <va-alert
          v-if="organization.deletion_scheduled_at"
          id="deletionScheduled"
          class="w-full"
          color="danger"
          border="left"
        >
          {{ $t('admin.organizations.deletionScheduledFor', { date: formatDate(organization.deletion_scheduled_at) }) }}
          <template v-if="organization.deactivation_reason_text">
            <br />
            {{ $t('admin.organizations.deactivatedReason', { reason: organization.deactivation_reason_text }) }}
          </template>
        </va-alert>
        <p v-else class="va-text-secondary">{{ $t('admin.organizations.notScheduled') }}</p>
        <div class="organization-view__buttons">
          <template v-if="organization.deletion_scheduled_at">
            <va-button preset="secondary" color="danger" icon="event" id="editDeletionDate" @click="openDeactivate">{{ $t('admin.organizations.editDeletionDate') }}</va-button>
            <va-button preset="secondary" icon="mail" id="notifyAdmins" :loading="notifyForm.processing" @click="notifyAdmins">{{ $t('admin.organizations.notifyAdmins') }}</va-button>
            <va-button preset="secondary" icon="undo" id="cancelDeletion" @click="cancelDeletion">{{ $t('admin.organizations.cancelDeletion') }}</va-button>
          </template>
          <va-button v-else preset="secondary" color="danger" icon="block" id="deactivateOrganization" @click="openDeactivate">{{ $t('admin.organizations.deactivateOrganization') }}</va-button>
          <va-button
            v-if="subscription_stats.length > 0 && organization.status === 'deactivated'"
            color="danger"
            icon="delete_forever"
            id="permanentlyDelete"
            :loading="destroy.processing"
            @click="destroy.delete('/admin/organizations/'+organization.id)"
          >{{ $t('admin.organizations.permanentlyDelete') }}</va-button>
        </div>
      </settings-section>
    </div>

    <va-modal
      v-model="showDiscountCode"
      :title="base_plan.discount_id ? $t('admin.organizations.editDiscountCode') : $t('admin.organizations.addDiscountCode')"
      :ok-text="$t('admin.organizations.updateSubscription')"
      size="small"
      @ok="submitDiscountCode"
    >
      <p class="plan-modal__intro">{{ $t('admin.organizations.discountCodeDescription', { name: organization.name }) }}</p>
      <va-input
        v-model="subscription.discount_code"
        id="discount_code"
        :label="$t('admin.organizations.discountCode')"
        immediateValidation
        :error="!!$page.props.errors.discount_code"
        :error-messages="$page.props.errors.discount_code"
      />
    </va-modal>

    <va-modal
      v-model="showChangePlan"
      :title="$t('admin.organizations.changePlan')"
      :ok-text="$t('admin.organizations.changePlan')"
      :ok-disabled="!planForm.plan_id"
      size="small"
      @ok="submitChangePlan"
    >
      <p class="plan-modal__intro">{{ $t('admin.organizations.changePlanDescription', { name: organization.name }) }}</p>
      <div class="plan-list" id="availablePlans" role="radiogroup">
        <label
          v-for="plan in available_plans"
          :key="plan.id"
          class="plan-option"
          :class="{
            'plan-option--selected': planForm.plan_id === plan.id,
            'plan-option--disabled': plan.current || plan.disabled_reason
          }"
          :title="plan.disabled_reason || undefined"
        >
          <input
            type="radio"
            name="plan_id"
            class="plan-option__radio"
            :value="plan.id"
            :disabled="plan.current || !!plan.disabled_reason"
            v-model="planForm.plan_id"
          />
          <span class="plan-option__body">
            <span class="plan-option__header">
              <span class="plan-option__name">{{ plan.name }}</span>
              <va-chip v-if="plan.current" size="small" color="primary">{{ $t('admin.organizations.currentPlan') }}</va-chip>
              <va-chip v-if="plan.org_type !== organization.type" size="small" color="info">{{ plan.org_type }}</va-chip>
              <va-chip size="small" :color="visibilityColors[plan.visibility]">{{ $t('admin.organizations.planVisibility.' + plan.visibility) }}</va-chip>
            </span>
            <span v-if="plan.description" class="plan-option__description">{{ plan.description }}</span>
            <span v-if="plan.disabled_reason && !plan.current" class="plan-option__reason">
              <va-icon name="info" size="small" />
              {{ plan.disabled_reason }}
            </span>
          </span>
        </label>
      </div>
      <va-alert v-if="$page.props.errors.plan_id" color="danger" class="mt-4" border="left">
        {{ $page.props.errors.plan_id }}
      </va-alert>
    </va-modal>

    <va-modal
      v-model="showDeactivate"
      :title="$t('admin.organizations.deactivateOrganization')"
      :ok-text="$t('admin.organizations.scheduleDeletion')"
      :ok-disabled="!deactivateForm.date || !deactivateForm.reason"
      size="small"
      @ok="submitDeactivate"
    >
      <p class="plan-modal__intro">{{ $t('admin.organizations.deactivateOrganizationDescription', { name: organization.name }) }}</p>
      <va-alert color="danger" border="left" class="mb-4" id="deletionWarning">
        <strong>{{ $t('admin.organizations.deletionWarningTitle') }}</strong><br />
        {{ $t('admin.organizations.deletionWarning', { name: organization.name }) }}
      </va-alert>
      <va-select
        v-model="deactivateForm.reason"
        id="deactivationReason"
        class="mb-4"
        :label="$t('admin.organizations.deactivationReason')"
        :options="deactivation_reasons"
        value-by="value"
        text-by="text"
        :clearable="false"
        :error="!!$page.props.errors.reason"
        :error-messages="$page.props.errors.reason"
      />
      <va-textarea
        v-if="deactivateForm.reason === 'custom'"
        v-model="deactivateForm.reason_note"
        id="deactivationReasonNote"
        class="mb-4 w-full"
        :label="$t('admin.organizations.customReason')"
        :max-length="500"
        :error="!!$page.props.errors.reason_note"
        :error-messages="$page.props.errors.reason_note"
      />
      <div class="flex items-end gap-2 mb-2">
        <va-date-input
          v-model="deactivateDate"
          id="deletionDate"
          :label="$t('admin.organizations.deletionDate')"
          :error="!!$page.props.errors.date"
          :error-messages="$page.props.errors.date"
          @update:modelValue="updateDeactivateDate"
        />
        <va-button preset="secondary" id="setDeletionNow" @click="setDeletionNow">{{ $t('admin.organizations.setToNow') }}</va-button>
      </div>
    </va-modal>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(OrganizationLayout, () => page))
  },
  props: {
    organization: Object,
    apps: Object,
    base_plan: Object,
    available_plans: Array,
    deactivation_reasons: Array,
    default_deactivation_reason: String,
    subscription_stats: Object,
    subscription_updates: {
      type: Array,
      default: () => []
    }
  },
  data () {
    return {
      subscription: useForm({
        discount_code: this.base_plan.discount_id
      }),
      destroy: useForm({}),
      forcingUpdate: false,
      showChangePlan: false,
      showDiscountCode: false,
      showDeactivate: false,
      deactivateDate: null,
      deactivateForm: useForm({
        date: null,
        now: false,
        reason: this.default_deactivation_reason,
        reason_note: ''
      }),
      notifyForm: useForm({}),
      planForm: useForm({
        plan_id: null
      }),
      visibilityColors: {
        public: 'success',
        hidden: 'warning',
        archived: 'textSecondary'
      }
    }
  },
  computed: {
    // Each edit once, however many things it put out of date
    subscriptionChanges () {
      const seen = new Map()
      this.subscription_updates.forEach(update => seen.set(update.change ? update.change.id : 'none', update.change))

      return [...seen.values()]
    }
  },
  methods: {
    updateSubscription () {
      router.post('/admin/server/updates/subscriptions/apply', { organization_ids: [this.organization.id] }, { preserveScroll: true })
    },
    // For when something is out of step that nothing noticed: it does all of the update, changed or not
    forceUpdateSubscription () {
      if (!window.confirm(this.$t('admin.organizations.confirmForceUpdateSubscription', { name: this.organization.name }))) {
        return
      }

      router.post('/admin/organizations/' + this.organization.id + '/force_update_subscription', {}, {
        preserveScroll: true,
        onStart: () => { this.forcingUpdate = true },
        onFinish: () => { this.forcingUpdate = false }
      })
    },
    openDiscountCode () {
      this.subscription.reset()
      this.subscription.clearErrors()
      this.showDiscountCode = true
    },
    submitDiscountCode () {
      this.subscription.post('/admin/organizations/' + this.organization.id + '/update_subscription', {
        preserveScroll: true,
        onSuccess: () => {
          this.showDiscountCode = false
        },
        onError: () => {
          // Keep the modal open so the reason is visible
          this.showDiscountCode = true
        }
      })
    },
    openChangePlan () {
      this.planForm.reset()
      this.planForm.clearErrors()
      this.showChangePlan = true
    },
    formatDate (value) {
      return new Date(value).toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })
    },
    defaultDeletionDate () {
      const date = new Date()
      date.setDate(date.getDate() + 30)
      return date
    },
    openDeactivate () {
      this.deactivateForm.clearErrors()
      this.deactivateForm.reason = this.organization.deactivation_reason || this.default_deactivation_reason
      this.deactivateForm.reason_note = this.organization.deactivation_reason_note || ''
      this.setDeletionDate(this.organization.deletion_scheduled_at
        ? new Date(this.organization.deletion_scheduled_at)
        : this.defaultDeletionDate())
      this.showDeactivate = true
    },
    setDeletionDate (date) {
      this.deactivateDate = date
      this.deactivateForm.date = date.toISOString()
      this.deactivateForm.now = false
    },
    setDeletionNow () {
      // The server works out the moment: it starts when this is confirmed, not now
      this.setDeletionDate(new Date())
      this.deactivateForm.now = true
    },
    updateDeactivateDate (date) {
      this.deactivateForm.now = false
      this.deactivateForm.date = date ? new Date(date).toISOString() : null
    },
    submitDeactivate () {
      this.deactivateForm.post('/admin/organizations/' + this.organization.id + '/schedule_deletion', {
        preserveScroll: true,
        onSuccess: () => {
          this.showDeactivate = false
        },
        onError: () => {
          this.showDeactivate = true
        }
      })
    },
    notifyAdmins () {
      this.notifyForm.post('/admin/organizations/' + this.organization.id + '/notify_deletion', {
        preserveScroll: true
      })
    },
    cancelDeletion () {
      this.notifyForm.delete('/admin/organizations/' + this.organization.id + '/schedule_deletion', {
        preserveScroll: true
      })
    },
    submitChangePlan () {
      this.planForm.post('/admin/organizations/' + this.organization.id + '/change_plan', {
        preserveScroll: true,
        onSuccess: () => {
          this.showChangePlan = false
        },
        onError: () => {
          // Keep the modal open so the reason is visible
          this.showChangePlan = true
        }
      })
    }
  }
}
</script>

<style>
  .trial-notice {
    margin: 0.25rem 0 0;
    color: var(--va-text-secondary);
    font-size: 0.85rem;
    white-space: pre-line;
  }

  .organization-view__buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
  }

  .subscription-stats {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .subscription-stats__title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 600;
  }

  .plan-modal__intro {
    margin-bottom: 1rem;
    color: var(--va-text-secondary);
  }

  .plan-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    max-height: 50vh;
    overflow-y: auto;
    padding: 2px;
  }

  .plan-option {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.5rem;
    cursor: pointer;
    transition: border-color 0.15s, background-color 0.15s;
  }

  .plan-option:hover:not(.plan-option--disabled) {
    border-color: var(--va-primary);
  }

  .plan-option--selected {
    border-color: var(--va-primary);
    background-color: color-mix(in srgb, var(--va-primary) 8%, transparent);
    box-shadow: 0 0 0 1px var(--va-primary);
  }

  .plan-option--disabled {
    cursor: not-allowed;
    opacity: 0.6;
    background-color: var(--va-background-element);
  }

  .plan-option__radio {
    margin-top: 0.3rem;
    accent-color: var(--va-primary);
  }

  .plan-option__body {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
  }

  .plan-option__header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
  }

  .plan-option__name {
    font-weight: 600;
  }

  .plan-option__description {
    font-size: 0.875rem;
    color: var(--va-text-secondary);
  }

  .plan-option__reason {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.8125rem;
    color: var(--va-danger);
  }
</style>
