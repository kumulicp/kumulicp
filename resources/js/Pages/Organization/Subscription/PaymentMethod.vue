<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BillingSyncNotice from '@/components/BillingSyncNotice.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.subscription.paymentMethod') }} - Control Panel</title>
  </Head>
  <BillingSyncNotice />
  <va-card class="mb-4">
    <settings-header :title="$t('organization.settings.billing')" icon="credit_card" />

    <va-card-content>
      <settings-section
        icon="credit_card"
        :title="$t('organization.subscription.paymentMethod')"
        :description="$t('organization.subscription.paymentMethodDescription')"
      >
        <!-- Mounted by the billing driver's own widget, outside this page's Vue app -->
        <div class="payment-method-box">
          <div id="paymentMethodWidget"></div>
        </div>
      </settings-section>

      <settings-section
        icon="manage_accounts"
        :title="$t('organization.subscription.billingManagers')"
        :description="$t('organization.subscription.billingManagersNote')"
      >
        <template #actions>
          <div>
            <va-button id="addBillingManager" size="small" icon="person_add" @click="showAddBillingManager = true">
              {{ $t('organization.subscription.addBillingManager') }}
            </va-button>
          </div>
        </template>

        <ul v-if="managers.length > 0" class="billing-managers">
          <li v-for="manager in managers" :key="manager.id" class="billing-managers__item">
            <div class="billing-managers__avatar" aria-hidden="true">{{ initials(manager.name) }}</div>
            <div class="billing-managers__text">
              <Link :href="'/users/'+manager.id" class="billing-managers__name">{{ manager.name }}</Link>
              <div v-if="manager.email" class="billing-managers__email">{{ manager.email }}</div>
            </div>
            <va-button
              :id="'remove'+manager.id"
              preset="plain"
              color="danger"
              icon="person_remove"
              :title="$t('organization.subscription.removeBillingManagerName', { name: manager.name })"
              :aria-label="$t('organization.subscription.removeBillingManagerName', { name: manager.name })"
              @click="removeBillingManager(manager)"
            />
          </li>
        </ul>
        <div v-else class="data-table-empty">
          <va-icon name="person_off" size="2rem" />
          <div>{{ $t('organization.subscription.noBillingManagers') }}</div>
        </div>
      </settings-section>
    </va-card-content>
  </va-card>

  <va-modal
    v-model="showRemoveBillingManager"
    no-padding
  >
    <template #content>
      <va-card-title> {{ $t('organization.subscription.removeBillingManager') }} </va-card-title>
      <va-card-content>
        {{ $t('organization.subscription.confirmRemoveBillingManager', { name: removeForm.billing_manager.name }) }}
      </va-card-content>
      <va-card-actions align="right">
        <va-button
          color="backgroundSecondary"
          @click="showRemoveBillingManager = false"
        >
          {{ $t('common.cancel') }}
        </va-button>
        <va-button
          id="remove"
          color="danger"
          :disabled="removeForm.processing"
          @click="removeForm.delete('/subscription/billing/managers/'+removeForm.billing_manager.id, {
            preserveScroll: true,
            onSuccess: () => { showRemoveBillingManager = false },
          })"
        >
          {{ $t('organization.subscription.removeBillingManager') }}
        </va-button>
      </va-card-actions>
    </template>
  </va-modal>

  <va-modal
    v-model="showAddBillingManager"
    no-padding
  >
    <template #content="{ cancel }">
      <va-card-title> {{ $t('organization.subscription.addBillingManager') }} </va-card-title>
      <va-card-content>
        <va-select
          v-model="addForm.user_id"
          id="billingManager"
          :label="$t('organization.subscription.user')"
          text-by="text"
          value-by="value"
          searchable
          immediateValidation
          :options="users"
        />
      </va-card-content>
      <va-card-actions align="right">
        <va-button
          color="backgroundSecondary"
          @click="cancel"
        >
          {{ $t('common.cancel') }}
        </va-button>
        <va-button
          color="primary"
          id="add"
          :disabled="addForm.processing"
          @click="addForm.post('/subscription/billing/managers', {
            preserveScroll: true,
            onSuccess: () => { showAddBillingManager = false },
          })"
        >
          {{ $t('organization.subscription.addBillingManager') }}
        </va-button>
      </va-card-actions>
    </template>
  </va-modal>
</template>
<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    managers: Object,
    users: Object,
    errors: Object,
    hasDefaultPaymentMethod: Boolean,
    driver: String
  },
  data () {
    return {
      showAddBillingManager: false,
      showRemoveBillingManager: false,
      addForm: useForm({
        user_id: ''
      }),
      removeForm: useForm({
        billing_manager: {}
      }),
      paymentMethodWidget: new Map()
    }
  },
  mounted () {
    const el = document.getElementById('paymentMethodWidget')
    this.loadPaymentMethodComponent(this.driver, el, {
      hasDefaultPaymentMethod: this.hasDefaultPaymentMethod,
      csrf_token: this.$page.props.csrf_token,
      locale: this.$i18n.locale
    })
  },
  unmounted () {
    const el = document.getElementById('paymentMethodWidget')
    const app = this.paymentMethodWidget.get(el)

    if (app) {
      app.unmount()
      this.paymentMethodWidget.delete(el)
    }
  },
  methods: {
    // Up to two letters for the avatar: first and last name, or the first two letters of a single one
    initials (name) {
      const words = (name ?? '').trim().split(/\s+/).filter(Boolean)
      if (words.length === 0) {
        return '?'
      }

      return (words.length > 1 ? words[0][0] + words[words.length - 1][0] : words[0].slice(0, 2)).toUpperCase()
    },
    removeBillingManager (manager) {
      this.removeForm.billing_manager = manager
      this.showRemoveBillingManager = true
    },
    async loadPaymentMethodComponent (component, el, props = {}) {
      const module = await import('/widgets/' + component + '.js')
      const mount =
        module.mount ||
        module.default?.mount ||
        module.default

      if (typeof mount !== 'function') {
        throw new Error(`Widget "${component}" does not export a mount() function`)
      }

      const app = mount(el, props)

      this.paymentMethodWidget.set(el, app)
    }
  }
}
</script>

<style lang="scss">
  .payment-method-box {
    padding: 0.5rem 1rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;
  }

  .billing-managers {
    margin: 0;
    padding: 0;
    list-style: none;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;

    &__item {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      padding: 0.75rem 1rem;

      & + & {
        border-top: 1px solid var(--va-background-border);
      }
    }

    &__avatar {
      display: flex;
      flex-shrink: 0;
      align-items: center;
      justify-content: center;
      width: 2.5rem;
      height: 2.5rem;
      border-radius: 50%;
      background: color-mix(in srgb, var(--va-primary) 12%, transparent);
      color: var(--va-primary);
      font-size: 0.875rem;
      font-weight: 700;
    }

    &__text {
      flex: 1;
      min-width: 0;
    }

    &__name {
      font-weight: 600;
    }

    &__email {
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      font-size: 0.875rem;
      color: var(--va-text-secondary);
    }
  }
</style>
