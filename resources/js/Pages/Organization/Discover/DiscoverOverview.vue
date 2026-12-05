<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppCustomizations from '@/components/App/AppCustomizations.vue'
import AppSettings from '@/components/App/AppSettings.vue'
import CreditCard from '@/components/CreditCard.vue'
import PlanCard from '@/components/cards/PlanCard.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.discover.appPlanOverview') }} - Control Panel</title>
  </Head>
  <div class="aside-layout">
    <va-card>
      <settings-header
        :title="$t('organization.apps.labelSettings', { label: app.name })"
        :subtitle="organization.is_suborganization ? $t('organization.discover.activatingFor', { name: organization.name }) : plan.name"
        :image="'/images/'+app.slug+'.png'"
        icon="apps"
      />
      <va-card-content>
        <settings-section
          v-if="plan.payment_enabled && !hasDefaultPaymentMethod"
          icon="credit_card"
          :title="$t('organization.subscription.paymentMethod')"
          :description="$t('organization.subscription.paymentMethodDescription')"
          stacked
        >
          <credit-card v-model:hasDefaultPaymentMethod="hasDefaultPaymentMethod" :driver="driver" />
        </settings-section>
        <form @submit.prevent="form.post('/discover/'+app.slug+'/plans/'+plan.id+'/activate')">
          <va-alert
            v-if="$page.props.errors.organization"
            color="danger"
            icon="error"
            class="w-full mb-4"
          >
            {{ $page.props.errors.organization }}
          </va-alert>

          <settings-section icon="label" :title="$t('organization.apps.appLabel')" :description="$t('organization.discover.labelMessage')">
            <template v-if="app.parent_app">
              <va-alert v-if="parent_apps.length == 0" color="info" icon="info" class="w-full">
                {{ $t('organization.discover.autoActivatedWith', { name: app.name }) }}
              </va-alert>
              <va-alert v-else-if="parent_apps.length == 1" color="info" icon="info" class="w-full">
                {{ $t('organization.discover.addonTo', { name: parent_apps[0]['text'] }) }}
              </va-alert>
              <va-select v-else
                v-model="form.parent_app"
                class="full-width"
                :label="$t('organization.discover.addToApp')"
                :options="parent_apps"
                value-by="value"
                text-by="text"
                immediateValidation
                auto-select-first-option
              />
            </template>
            <va-input v-model="form.label"
              id="label"
              class="full-width"
              :label="$t('organization.apps.appLabel')"
              immediateValidation
              :error="$page.props.errors.label"
              :error-messages="$page.props.errors.label"
            />
          </settings-section>

          <settings-section v-if="domains.length > 1 || form.domain === 'new'" icon="language" :title="$t('organization.apps.domainLabel')">
            <va-select v-if="domains.length > 1"
              v-model="form.domain"
              class="full-width"
              :label="$t('organization.apps.domainLabel')"
              :options="sortedDomains.sort((a,b) => a.value - b.value)"
              text-by="text"
              value-by="value"
              placement="auto"
              immediateValidation
              :error="$page.props.errors.domain"
              :error-messages="$page.props.errors.domain"
            />
            <va-input
              v-if="form.domain === 'new'"
              class="full-width"
              v-model="form.subdomain"
              :label="$t('organization.discover.addSubdomain')"
              :messages="form.subdomain+'.'+listedParentDomains[form.parent_domain]"
              immediateValidation
              :error="$page.props.errors.subdomain"
              :error-messages="$page.props.errors.subdomain"
              :placeholder="$t('organization.apps.subdomainPlaceholder')"
            >
              <template #append>
                <va-select
                  v-model="form.parent_domain"
                  :options="parent_domains"
                  text-by="text"
                  value-by="value"
                  :error="$page.props.errors.parent_domain"
                  :error-messages="$page.props.errors.parent_domain"
                  :placeholder="$t('organization.apps.choosePrimaryDomain')"
                  auto-select-first-option
                  immediateValidation
                >
                  <template #prepend>
                    <div class="mx-1">.</div>
                  </template>
                </va-select>
              </template>
            </va-input>
          </settings-section>

          <settings-section v-if="Object.keys(customizations).length > 0" icon="tune" :title="$t('organization.discover.customizations')" stacked>
            <app-customizations :customizations="customizations" :customizations_form="form.customizations" @update:customizations="updateCustomizations($event)" />
          </settings-section>

          <settings-section v-if="settings.length > 0" icon="settings" :title="$t('organization.apps.settingsTitle')">
            <app-settings :settings="settings" :settings_form="form.configurations" @update:settings="updateSettings($event)" />
          </settings-section>

          <div v-if="domains.length === 0 && parent_apps.length === 0 && (!plan.payment_enabled || hasDefaultPaymentMethod) && customizations.length === 0" class="data-table-empty mt-4">
            <va-icon name="thumb_up" size="2rem" />
            <div>{{ $t('organization.discover.nothingLeftActivate') }}</div>
          </div>

          <settings-footer>
            <va-button id="activate" :disabled="plan.payment_enabled && ! hasDefaultPaymentMethod" type="submit">{{ $t('organization.discover.activate') }}</va-button>
          </settings-footer>
        </form>
      </va-card-content>
    </va-card>

    <div class="aside-layout__aside">
      <plan-card :plan="plan" :app="app" />
    </div>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    stripe: Object,
    app: Object,
    plan: Object,
    customizations: Object,
    has_payment_method: Boolean,
    parent_apps: Object,
    parent_domains: Object,
    domains: Object,
    default_label: String,
    organization: Object,
    settings: Object,
    subdomain_required: Boolean,
    driver: String
  },
  data () {
    let parentApp = null
    if (Object.keys(this.parent_apps).length === 1) {
      parentApp = this.parent_apps[0].value
    }
    const customizationsForm = {}
    Object.keys(this.customizations).forEach((name) => {
      customizationsForm[name] = false
    })

    const parentDomains = {}

    for (const domain of Object.values(this.parent_domains)) {
      parentDomains[domain.value] = domain.text
    }

    let processed_domain = null
    if (this.domains.length === 1) {
      processed_domain = this.domains[0].value
    } else if (this.domains.length === 0) {
      processed_domain = 'none'
    }

    const settings = {}
    for (const setting of Object.values(this.settings)) {
      settings[setting.name] = setting.value
    }

    return {
      hasDefaultPaymentMethod: this.has_payment_method,
      sortedDomains: this.domains,
      listedParentDomains: parentDomains,
      form: useForm({
        label: this.default_label,
        organization: this.organization.id,
        parent_app: parentApp,
        domain: processed_domain,
        parent_domain: null,
        subdomain: '',
        customizations: customizationsForm,
        configurations: settings
      })
    }
  },
  computed: {
    // An organization that can't take the app is shown with the reason beside its name
    organizationOptions () {
      return Object.values(this.organizations).map((organization) => ({
        ...organization,
        label: organization.note ? `${organization.name} - ${organization.note}` : organization.name
      }))
    }
  },
  methods: {
    updateCustomizations (event) {
      this.form.customizations = event
    },
    updateSettings (event) {
      this.form.configurations = event
    }
  }
}
</script>

<style lang="scss">
.va-input-wrapper__size-keeper {
  height: auto
}
</style>
