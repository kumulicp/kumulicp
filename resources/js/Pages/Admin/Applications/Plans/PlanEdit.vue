<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import PlanLayout from './PlanLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm, Link } from '@inertiajs/vue3'
import { currencyByCode } from '@/constants/currencies'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.editPlan') }} - Control Panel</title>
  </Head>
  <!-- A shared app's plan is its own, hidden from organizations: nothing about subscribing to it applies -->
  <div v-if="!plan.hidden" class="plan-edit__archive">
    <Link v-if="!plan.archived" :href="'/admin/apps/'+app.slug+'/plans/'+plan.id+'/archive'"><va-button id="createUser" preset="secondary">{{ $t('admin.plans.archivePlan') }}</va-button></Link>
    <Link v-else :href="'/admin/apps/'+app.slug+'/plans/'+plan.id+'/unarchive'"><va-button id="createUser">{{ $t('admin.plans.makePublic') }}</va-button></Link>
  </div>
  <form @submit.prevent="form.post('/admin/apps/'+app.slug+'/plans/'+plan.id)">
    <!-- A shared app's plan only has its servers to edit -->
    <template v-if="!plan.hidden">
    <settings-section icon="tune" :title="$t('admin.plans.generalSettings')">
      <va-input v-model="form.name"
        id="name"
        class="full-width"
        :label="$t('admin.plans.name')"
        required-mark
        immediateValidation
        :error="$page.props.errors.name"
        :error-messages="$page.props.errors.name"
        />
      <va-checkbox
        v-model="form.default"
        :label="$t('admin.plans.defaultPlan') "
        :messages="$t('admin.plans.defaultPlanCaption')"
        immediateValidation
        :error="$page.props.errors.default"
        :error-messages="$page.props.errors.default"
      />
      <va-input v-model="form.description"
        class="full-width"
        id="description"
        :label="$t('admin.plans.description')"
        immediateValidation
        :error="$page.props.errors.description"
        :error-messages="$page.props.errors.description"
        />
      <va-checkbox v-model="form.payment_enabled"
        :label="$t('admin.plans.enablePayment')"
        immediateValidation
        :error="$page.props.errors.payment_enabled"
        :error-messages="$page.props.errors.payment_enabled"
      />
      <va-checkbox v-model="form.admin_access"
        :label="$t('admin.plans.adminAccess')"
        :messages="$t('admin.plans.adminAccessCaption')"
        immediateValidation
        :error="$page.props.errors.admin_access"
        :error-messages="$page.props.errors.admin_access"
      />
      <va-checkbox v-model="form.self_registration_enabled"
        :label="$t('admin.plans.selfRegistration')"
        :messages="$t('admin.plans.selfRegistrationCaption')"
        immediateValidation
        :error="$page.props.errors.self_registration_enabled"
        :error-messages="$page.props.errors.self_registration_enabled"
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
      <va-checkbox
        v-model="form.domain_enabled"
        :label="$t('admin.plans.enableDomains')"
        :messages="$t('admin.plans.enableDomainsCaption')"
        immediateValidation
        :error="$page.props.errors.domain_enabled"
        :error-messages="$page.props.errors.domain_enabled"
      />
      <va-input
        type="number"
        class="full-width"
        min="0"
        v-model="form.domain_max"
        id="domainMax"
        :label="$t('admin.plans.maxDomains')"
        immediateValidation
        :error="$page.props.errors.domain_max"
        :error-messages="$page.props.errors.domain_max"
      />
    </settings-section>
    </template>
    <settings-section icon="language" :title="$t('admin.plans.domainSettings')">
      <va-checkbox v-model="form.can_update_domain"
        id="canUpdateDomain"
        :label="$t('admin.plans.canUpdateDomain')"
        :messages="$t('admin.plans.canUpdateDomainMessage')"
        immediateValidation
        :error="$page.props.errors.can_update_domain"
        :error-messages="$page.props.errors.can_update_domain"
      />
      <va-select v-model="form.domain_option"
        :label="$t('admin.plans.domainTypeAllowed')"
        :messages="$t('admin.plans.domainTypeAllowedMessage')"
        class="full-width"
        id="domainOption"
        multiple
        immediateValidation
        :options="domain_options"
        value-by="value"
        text-by="text"
        :error="$page.props.errors.domain_option"
        :error-messages="$page.props.errors.domain_option"
      />
      <!-- A shared app's plan is never an addon to another app -->
      <va-select
        v-if="!plan.hidden"
        v-model="form.parent_app"
        :label="$t('admin.plans.parentApp')"
        :messages="$t('admin.plans.parentAppMessage')"
        immediateValidation
        id="parentApp"
        class="full-width"
        :options="apps"
        text-by="text"
        value-by="value"
        :placeholder="$t('admin.versions.none')"
        clearable
        :error="$page.props.errors.parent_app"
        :error-messages="$page.props.errors.parent_app"
      />
    </settings-section>
    <settings-section icon="dns" :title="$t('admin.plans.serverSettings')">
      <p v-if="!plan.full_settings" class="va-text-secondary m-0">
        {{ $t('admin.plans.independentlyInstalled') }}
      </p>
      <template v-else>
        <va-input
          v-if="!plan.hidden && app.can.shareable"
          :model-value="serverTypeLabel"
          id="serverType"
          class="full-width"
          readonly
          :label="$t('admin.plans.serverType')"
          :messages="$t('admin.plans.serverTypeFixedCaption')"
        />
        <va-select
          v-if="!plan.version_group_id && version_groups.length > 1"
          v-model="form.version_group_id"
          id="versionGroup"
          class="full-width"
          clearable
          value-by="value"
          text-by="text"
          :label="$t('admin.plans.versionGroup')"
          :messages="$t('admin.plans.versionGroupCaption')"
          :placeholder="$t('admin.plans.versionGroupDefault')"
          :options="version_groups"
          :error="!!$page.props.errors.version_group_id"
          :error-messages="$page.props.errors.version_group_id"
        />
        <va-input
          v-else-if="plan.version_group"
          :model-value="plan.version_group"
          id="versionGroup"
          class="full-width"
          readonly
          :label="$t('admin.plans.versionGroup')"
          :messages="$t('admin.plans.versionGroupFixedCaption')"
        />
        <template v-if="form.server_type == 'shared'">
          <va-select
            v-if="app.can.shareable && $page.props.flags.sharedApps"
            v-model="form.shared_app"
            class="full-width"
            :label="$t('admin.plans.sharedApp')"
            :messages="$t('admin.plans.sharedAppCaption')"
            immediateValidation
            value-by="id"
            text-by="name"
            :options="shared_apps"
            :error="$page.props.errors.shared_app"
            :error-messages="$page.props.errors.shared_app"
          />
        </template>
        <template v-else>
          <va-select
            v-model="form.web_server"
            class="full-width"
            :label="$t('admin.plans.webServer')"
            immediateValidation
            clearable
            value-by="value"
            text-by="text"
            :options="web_servers"
            :error="$page.props.errors.web_server"
            :error-messages="$page.props.errors.web_server"
          />
          <va-select
            v-model="form.database_server"
            class="full-width"
            :label="$t('admin.plans.databaseServer')"
            immediateValidation
            clearable
            value-by="value"
            text-by="text"
            :options="database_servers"
            :error="$page.props.errors.database_server"
            :error-messages="$page.props.errors.database_server"
          />
          <va-select
            v-if="app.can.sso"
            v-model="form.sso_server"
            class="full-width"
            :label="$t('admin.plans.ssoServer')"
            immediateValidation
            clearable
            value-by="value"
            text-by="text"
            :options="sso_servers"
            :error="$page.props.errors.sso_server"
            :error-messages="$page.props.errors.sso_server"
          />
        </template>
      </template>
    </settings-section>
    <!-- What organizations see and pay for, and how many users and how much storage they get -->
    <template v-if="!plan.hidden">
    <settings-section icon="checklist" :title="$t('admin.plans.displayedFeatures')" :description="$t('admin.plans.displayedFeaturesDescription')">
      <template v-for="(feature, index) in plan.features" :key="index">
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
    <settings-section icon="payments" :title="$t('admin.plans.baseOptions')">
      <template v-for="currency in enabled_currencies" :key="currency">
        <div class="settings-section__row">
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
      </template>
      <va-input class="full-width" v-model="form.base.storage"
        :label="$t('admin.plans.baseStorage')"
        :messages="$t('admin.plans.baseStorageCaption')"
        id="baseStorage"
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
    <settings-section icon="person" :title="$t('admin.plans.standardUsers')">
      <template v-for="currency in enabled_currencies" :key="currency">
        <div class="settings-section__row">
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
      </template>
      <va-input
        type="number"
        class="full-width"
        v-model="form.standard.max"
        :label="$t('admin.plans.maxUsers')"
        :messages="$t('admin.plans.maxUsersCaption')"
        immediateValidation
        id="standardMax"
        step="1"
      >
        <template #appendInner>
          {{ $t('admin.plans.users') }}
        </template>
      </va-input>
      <va-input
        v-if="app.can.additional_user_storage"
        v-model="form.standard.storage"
        class="full-width"
        :label="$t('admin.plans.standardUserStorage')"
        :messages="$t('admin.plans.standardUserStorageCaption')"
        id="standardStorage"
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
    <settings-section icon="person_outline" :title="$t('admin.plans.basicUsers')">
      <va-checkbox
        id="basicEnabled"
        v-model="form.basic.enabled"
        :label="$t('admin.plans.enableBasicUsers')"
        :messages="$t('admin.plans.enableBasicUsersCaption')"
      />
      <template v-for="currency in enabled_currencies" :key="currency">
        <div class="settings-section__row">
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
      </template>
      <va-input
        type="number"
        class="full-width"
        v-model="form.basic.max"
        :label="$t('admin.plans.maxUsers')"
        :messages="$t('admin.plans.maxBasicUsersCaption')"
        immediateValidation
        id="basicMax"
        step="1"
      >
        <template #appendInner>
          {{ $t('admin.plans.users') }}
        </template>
      </va-input>
      <va-input
        v-if="app.can.additional_user_storage"
        v-model="form.basic.storage"
        class="full-width"
        :label="$t('admin.plans.baseStorage')"
        :messages="$t('admin.plans.basicUserStorageCaption')"
        id="basicStorage"
        immediateValidation
        type="number"
        min="0"
        step="1"
      >
        <template #appendInner>
          {{ $t('admin.plans.gb') }}
        </template>
      </va-input>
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
      <template v-for="currency in enabled_currencies" :key="currency">
        <div class="settings-section__row">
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
      </template>
      <va-input
        type="number"
        class="full-width"
        min="0"
        step="1"
        v-model="form.storage.max"
        :label="$t('admin.plans.maxAdditionalStorage')"
        :messages="$t('admin.plans.maxAdditionalStorageCaption')"
        immediateValidation
        id="storageMax"
      >
        <template #appendInner>
          {{ $t('admin.plans.gb') }}
        </template>
      </va-input>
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
    </template>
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
    web_servers: Object,
    version_groups: {
      type: Array,
      default: () => []
    },
    database_servers: Object,
    sso_servers: Object,
    shared_apps: Object,
    apps: Object,
    enabled_currencies: {
      type: Array,
      default: () => ['USD']
    }
  },
  computed: {
    // Chosen when the plan is created, so it's only shown here
    serverTypeLabel () {
      return this.serverTypes.find(type => type.value === this.form.server_type)?.text ?? this.serverTypes[0].text
    }
  },
  data () {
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
      features: this.plan.features,
      feature_options: [
        { text: this.$t('status.disabled'), value: 'disabled' },
        { text: this.$t('status.enabled'), value: 'enabled' },
        { text: this.$t('status.optional'), value: 'optional' }
      ],
      featurePaymentTypes: [
        { text: this.$t('admin.plans.perUser'), value: 'user' },
        { text: this.$t('admin.plans.addToBill'), value: 'addon' }
      ],
      domain_options: [
        { value: 'subdomains', text: this.$t('admin.plans.domainOptionSubdomains') },
        { value: 'primary', text: this.$t('admin.plans.domainOptionPrimary') },
        { value: 'base', text: this.$t('admin.plans.domainOptionBase') },
        { value: 'parent', text: this.$t('admin.plans.domainOptionParent') }
      ],
      serverTypes: [
        { text: this.$t('admin.plans.serverTypeSeparate'), value: 'separate' },
        { text: this.$t('admin.plans.serverTypeShared'), value: 'shared' }
      ],
      form: useForm({
        name: this.plan.name,
        description: this.plan.description,
        payment_enabled: this.plan.payment_enabled,
        admin_access: this.plan.admin_access,
        self_registration_enabled: this.plan.self_registration_enabled,
        displayed_features: this.plan.features,
        default: this.plan.is_default,
        domain_enabled: this.plan.domain_enabled,
        domain_max: this.plan.domain_max,
        can_update_domain: this.plan.can_update_domain,
        domain_option: this.plan.domain_option ?? [],
        parent_app: this.plan.parent_app,
        base: {
          storage: this.plan.settings.base.storage,
          max: this.plan.settings.base.max
        },
        standard: {
          storage: this.plan.settings.standard.storage,
          max: this.plan.settings.standard.max
        },
        basic: {
          storage: this.plan.settings.basic.storage,
          max: this.plan.settings.basic.max,
          // Plans saved before this was set apart from a name are on when they have one
          enabled: this.plan.settings.basic.enabled ?? !!this.plan.settings.basic.name,
          amount: this.plan.settings.basic.amount
        },
        storage: {
          amount: this.plan.settings.storage.amount,
          max: this.plan.settings.storage.max
        },
        prices: {
          base: buildCurrencyPrices('base'),
          standard: buildCurrencyPrices('standard'),
          basic: buildCurrencyPrices('basic'),
          storage: buildCurrencyPrices('storage')
        },
        server_type: this.plan.settings.server_type,
        version_group_id: null,
        web_server: this.plan.web_server,
        database_server: this.plan.database_server,
        sso_server: this.plan.sso_server,
        shared_app: this.plan.shared_app,
        expires_after: this.plan.expires_after,
        trial_for: this.plan.trial_for
      })
    }
  },
  methods: {
    addNewFeature () {
      this.form.displayed_features.push({
        name: '',
        description: ''
      })
      this.features.push({
        name: '',
        description: ''
      })
    },
    removeFeature (index) {
      this.features.splice(index, 1)
      this.form.displayed_features.splice(index, 1)
    },
    currencySymbol (code) {
      return currencyByCode(code)?.symbol ?? code
    }
  }
}
</script>

<style lang="scss">
  .plan-edit__archive {
    display: flex;
    justify-content: flex-end;
    margin-bottom: 0.5rem;
  }
</style>
