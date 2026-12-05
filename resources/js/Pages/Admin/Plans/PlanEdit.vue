<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm, Link } from '@inertiajs/vue3'
import { currencyByCode } from '@/constants/currencies'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.editPlan') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="$t('admin.plans.editPlanTitle', { name: plan.name })" icon="inventory_2">
      <template #actions>
        <Link v-if="!plan.archived" :href="'/admin/service/plans/'+plan.id+'/archive'"><va-button id="createUser" preset="secondary">{{ $t('admin.plans.archivePlan') }}</va-button></Link>
        <Link v-else :href="'/admin/service/plans/'+plan.id+'/unarchive'"><va-button id="createUser">{{ $t('admin.plans.makePublic') }}</va-button></Link>
      </template>
    </settings-header>
    <va-card-content>
      <form @submit.prevent="form.post('/admin/service/plans/'+plan.id)">
      <settings-section icon="tune" :title="$t('admin.plans.generalSettings')">
        <va-input id="planName" v-model="form.name"
          :label="$t('admin.plans.name')"
          class="full-width"
          required-mark
          immediateValidation
          :error="$page.props.errors.name"
          :error-messages="$page.props.errors.name"
          />
        <va-checkbox v-model="form.default"
          :label="$t('admin.plans.default')"
          :messages="$t('admin.plans.defaultPlanCaption')"
          immediateValidation
          :error="$page.props.errors.default"
          :error-messages="$page.props.errors.default"
          />
        <va-checkbox v-model="form.status"
          :label="$t('admin.plans.available')"
          :messages="$t('admin.plans.availableCaption')"
          :error="$page.props.errors.status"
          :error-messages="$page.props.errors.status"
          />
        <va-select
          id="planType"
          v-model="form.type"
          :label="$t('admin.plans.planType')"
          class="full-width"
          value-by="value"
          text-by="text"
          immediateValidation
          :options="planTypes"
          :error="$page.props.errors.type"
          :error-messages="$page.props.errors.type"
        />
        <va-alert
          v-if="typeChanged"
          id="planTypeChangeWarning"
          color="warning"
        >
          {{ $t('admin.plans.planTypeChangeWarning') }}
        </va-alert>
        <va-input v-model="form.description"
          :label="$t('admin.plans.description')"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.description"
          :error-messages="$page.props.errors.description"
          />
        <va-select class="full-width"
          v-model="form.org_type"
          :label="$t('admin.plans.organizationType')"
          value-by="value"
          text-by="name"
          immediateValidation
          :options="org_types"
          :error="$page.props.errors.org_type"
          :error-messages="$page.props.errors.org_type"
        />
        <va-checkbox v-model="form.payment_enabled"
          :label="$t('admin.plans.enablePayment')"
          immediateValidation
          :error="$page.props.errors.payment_enabled"
          :error-messages="$page.props.errors.payment_enabled"
          />
        <va-checkbox v-if="$page.props.flags.subOrganizations"
          v-model="form.suborganizations.enabled"
          :label="$t('admin.plans.enableSuborganizations')"
          immediateValidation
          :error="$page.props.errors.suborganizations_enabled"
          :error-messages="$page.props.errors.suborganizations_enabled"
          />
      </settings-section>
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
      <template v-if="form.type === 'package'">
        <settings-section icon="payments" :title="$t('admin.plans.basePricing')" :description="$t('admin.plans.basePricingDescription')">
          <template v-for="currency in enabled_currencies" :key="currency">
            <div class="settings-section__row">
              <va-input
                :id="'base-price-' + currency"
                type="number"
                v-model="form.prices.base[currency].amount"
                :label="$t('admin.plans.price') + ' (' + currency + ')'"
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
                class="full-width"
              />
            </div>
          </template>
        </settings-section>
      </template>
      <settings-section icon="label" :title="$t('admin.plans.accessTypeLabels')" :description="$t('admin.plans.accessTypeLabelsDescription')">
        <va-input
          id="standard-label"
          v-model="form.base.standard_label"
          :label="$t('admin.plans.standardUserLabel')"
          :messages="$t('admin.plans.standardUserLabelCaption')"
          :error="!!$page.props.errors['base.standard_label']"
          :error-messages="$page.props.errors['base.standard_label']"
          class="full-width"
        />
        <va-input
          id="basic-label"
          v-model="form.basic.name"
          :label="$t('admin.plans.basicUserLabel')"
          :messages="$t('admin.plans.basicUserLabelCaption')"
          class="full-width"
        />
        <va-input
          id="minimal-label"
          v-model="form.base.minimal_label"
          :label="$t('admin.plans.minimalUserLabel')"
          :messages="$t('admin.plans.minimalUserLabelCaption') + ' ' + $t('admin.plans.minimalUserLabelDefault')"
          class="full-width"
        />
        <va-checkbox
          id="minimal-enabled"
          v-model="form.base.minimal_enabled"
          :label="$t('admin.plans.enableMinimalUsers')"
          :messages="$t('admin.plans.enableMinimalUsersCaption')"
        />
      </settings-section>
      <template v-if="form.type === 'package'">
        <settings-section icon="person" :title="$t('admin.plans.standardUserOptions')" :description="$t('admin.plans.standardUserOptionsDescription')">
          <template v-for="currency in enabled_currencies" :key="currency">
            <div class="settings-section__row">
              <va-input
                :id="'standard-price-' + currency"
                type="number"
                v-model="form.prices.standard[currency].amount"
                :label="$t('admin.plans.price') + ' (' + currency + ')'"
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
                class="full-width"
              />
            </div>
          </template>
          <va-input
            type="number"
            v-model="form.standard.max"
            :label="$t('admin.plans.maxUsers')"
            class="full-width"
            :messages="$t('admin.plans.maxUsersCaption')"
            immediateValidation
            step="1"
          >
            <template #appendInner>
              {{ $t('admin.plans.users') }}
            </template>
          </va-input>
          <va-input v-model="form.standard.storage"
            :label="$t('admin.plans.baseStorage')"
            class="full-width"
            :messages="$t('admin.plans.standardUserStorageCaption')"
            type="number"
            immediateValidation
            min="0"
            step="1"
          >
            <template #appendInner>
              GB
            </template>
          </va-input>
        </settings-section>
        <settings-section icon="person_outline" :title="$t('admin.plans.basicUserOptions')" :description="$t('admin.plans.basicUserOptionsDescription')">
          <va-checkbox
            id="basic-enabled"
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
                class="full-width"
              />
            </div>
          </template>
          <va-input
            type="number"
            v-model="form.basic.max"
            :label="$t('admin.plans.maxUsers')"
            :messages="$t('admin.plans.maxBasicUsersCaption')"
            class="full-width"
            immediateValidation
            step="1"
          >
            <template #appendInner>
              {{ $t('admin.plans.users') }}
            </template>
          </va-input>
          <va-input v-model="form.basic.storage"
            :label="$t('admin.plans.baseStorage')"
            :messages="$t('admin.plans.basicUserStorageCaption')"
            class="full-width"
            immediateValidation
            type="number"
            min="0"
            step="1"
          >
            <template #appendInner>
              GB
            </template>
          </va-input>
          <va-input v-model="form.basic.amount"
            :label="$t('admin.plans.usersPerPriceCaption')"
            :messages="$t('admin.plans.usersPerPriceCaption')"
            class="full-width"
            immediateValidation
            type="number"
            min="0"
            step="1"
          >
            <template #appendInner>
              users
            </template>
          </va-input>
        </settings-section>
        <settings-section icon="storage" :title="$t('admin.plans.additionalStorageOptions')">
          <template v-for="currency in enabled_currencies" :key="currency">
            <div class="settings-section__row">
              <va-input
                :id="'storage-price-' + currency"
                type="number"
                v-model="form.prices.storage[currency].amount"
                :label="$t('admin.plans.price') + ' (' + currency + ')'"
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
                class="full-width"
              />
            </div>
          </template>
          <va-input
            type="number"
            min="0"
            step="1"
            v-model="form.storage.max"
            :label="$t('admin.plans.maxAdditionalStorage')"
            :messages="$t('admin.plans.maxAdditionalStorageCaption')"
            class="full-width"
            immediateValidation
          >
            <template #appendInner>
              GB
            </template>
          </va-input>
          <va-input v-model="form.storage.amount"
            :label="$t('admin.plans.quantity')"
            :messages="$t('admin.plans.additionalStorageQuantityCaption')"
            class="full-width"
            immediateValidation
            type="number"
            min="0"
            step="1"
          >
            <template #appendInner>
              GB
            </template>
          </va-input>
        </settings-section>
      </template>
      <settings-section v-if="$page.props.flags.emails" icon="email" :title="$t('admin.plans.emailOptions')">
        <va-alert v-if="email_servers.length === 0" id="no-email-servers" color="info" outline class="full-width">
          <div class="flex items-center justify-between flex-wrap gap-2">
            <span>{{ $t('admin.plans.noEmailServers') }}</span>
            <Link href="/admin/server/servers">
              <va-button id="add-email-server" size="small">{{ $t('admin.plans.addEmailServer') }}</va-button>
            </Link>
          </div>
        </va-alert>
        <template v-else>
          <va-checkbox v-model="form.email_enabled"
          :label="$t('admin.plans.enableEmail')"
          immediateValidation
          :error="$page.props.errors.email_enabled"
          :error-messages="$page.props.errors.email_enabled"
          />
        <va-select
          v-model="form.email_server"
          :label="$t('admin.plans.emailServer')"
          class="full-width"
          value-by="value"
          text-by="text"
          immediateValidation
          :options="email_servers"
          :error="$page.props.errors.email_server"
          :error-messages="$page.props.errors.email_server"
        />
        <template v-for="currency in enabled_currencies" :key="currency">
          <div class="settings-section__row">
            <va-input
              :id="'email-price-' + currency"
              type="number"
              v-model="form.prices.email[currency].amount"
              :label="$t('admin.plans.price') + ' (' + currency + ')'"
              class="full-width"
              immediateValidation
              min="0"
              step=".01"
            >
              <template #prependInner>{{ currencySymbol(currency) }}</template>
            </va-input>
            <va-input :id="'email-price-id-' + currency"
              v-model="form.prices.email[currency].price_id"
              :label="$t('admin.plans.productID') + ' (' + currency + ')'"
              class="full-width"
            />
          </div>
        </template>
        <va-input
          type="number"
          min="0"
          step="1"
          v-model="form.email.max"
          :label="$t('admin.plans.maxEmails')"
          class="full-width"
          immediateValidation
        >
          <template #appendInner>
            {{ $t('admin.plans.users') }}
          </template>
        </va-input>
        <va-input v-model="form.email.storage"
          :label="$t('admin.plans.baseStorage')"
          :messages="$t('admin.plans.emailStorageCaption')"
          class="full-width"
          immediateValidation
          type="number"
          min="0"
          step="1"
        >
          <template #appendInner>
            GB
          </template>
        </va-input>
        </template>
      </settings-section>
      <settings-section icon="language" :title="$t('admin.plans.domains')">
        <va-checkbox v-model="form.domain_enabled"
          :label="$t('admin.plans.enableDomains')"
          :messages="$t('admin.plans.enableDomainsMessage')"
          immediateValidation
          :error="$page.props.errors.domain_enabled"
          :error-messages="$page.props.errors.domain_enabled"
          />
        <template v-if="form.domain_enabled === true">
          <va-checkbox v-model="form.domains.connect"
            :label="$t('admin.plans.connectDomains')"
            :messages="$t('admin.plans.connectDomainsMessage')"
            immediateValidation
            />
          <template v-if="$page.props.flags.domainRegistrar">
            <va-checkbox v-model="form.domains.register"
              :label="$t('admin.plans.registerDomains')"
              :messages="$t('admin.plans.registerDomainsMessage')"
              immediateValidation
              />
            <va-checkbox v-model="form.domains.transfer"
              :label="$t('admin.plans.transferDomains')"
              :messages="$t('admin.plans.transferDomainsMessage')"
              immediateValidation
              />
          </template>
          <va-input
            type="number"
            :label="$t('admin.plans.maxDomains')"
            class="full-width"
            min="0"
            v-model="form.domain_max"
            immediateValidation
            :error="$page.props.errors.domain_max"
            :error-messages="$page.props.errors.domain_max"
            />
        </template>
      </settings-section>
      <settings-section icon="apps" :title="$t('admin.plans.enabledApps')" :description="$t('admin.plans.enabledAppsDescription')" stacked>
        <template #actions>
          <va-button id="addApp" icon="add" :disabled="availableApps.length === 0" @click="openAddApp()">{{ $t('admin.plans.addApp') }}</va-button>
        </template>
        <div v-if="addedApps.length === 0" id="noApps" class="data-table-empty">
          <va-icon name="apps" size="2rem" />
          <div>{{ $t('admin.plans.noAppsAdded') }}</div>
        </div>
        <va-scroll-container v-else class="data-table-box" horizontal>
          <table class="data-table">
            <thead>
              <tr>
                <th>{{ $t('admin.plans.app') }}</th>
                <th>{{ isPayPerApp ? $t('admin.plans.appPlans') : $t('admin.plans.appPlan') }}</th>
                <th class="data-table__number">{{ $t('admin.plans.maxActivations') }}</th>
                <th class="data-table__shrink"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="app in addedApps" :key="app.slug" :id="'app-row-' + app.slug">
                <td>{{ app.name }}</td>
                <td>{{ appPlanNames(app.slug) }}</td>
                <td class="data-table__number">{{ form.app_plans[app.slug].max ?? 0 }}</td>
                <td class="data-table__shrink">
                  <div class="data-table__actions">
                    <va-button :id="'edit-app-' + app.slug" preset="secondary" size="small" @click="openEditApp(app)">{{ $t('common.edit') }}</va-button>
                    <va-button :id="'remove-app-' + app.slug" preset="secondary" color="danger" size="small" @click="removeApp(app.slug)">{{ $t('common.remove') }}</va-button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>

      <settings-footer>
        <va-button id="submit" type="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
      </settings-footer>
      </form>
    </va-card-content>
  </va-card>
  <va-modal v-model="showAppModal"
    hide-default-actions
    no-padding
    class="p-0"
  >
    <template #content="{ ok }">
      <va-card-title class="m-0">{{ editingSlug ? $t('admin.plans.editApp') : $t('admin.plans.addApp') }}</va-card-title>
      <va-card-content class="m-0">
        <va-select
          id="appModalApp"
          v-model="draft.slug"
          :label="$t('admin.plans.app')"
          :options="editingSlug ? addedApps : availableApps"
          value-by="slug"
          text-by="name"
          class="my-2"
          :disabled="editingSlug !== null"
          required-mark
          @update:model-value="draft.plans = isPayPerApp ? [] : null"
        />
        <va-select
          id="appModalPlan"
          v-model="draft.plans"
          :label="isPayPerApp ? $t('admin.plans.appPlans') : $t('admin.plans.appPlan')"
          :options="draft.slug ? app_plans[draft.slug] : []"
          value-by="value"
          text-by="text"
          class="my-2"
          :multiple="isPayPerApp"
          :disabled="!draft.slug"
          required-mark
          :messages="isPayPerApp ? $t('admin.plans.appPlansMultipleCaption') : $t('admin.plans.appPlanCaption')"
        />
        <va-input
          id="appModalMax"
          v-model="draft.max"
          :label="$t('admin.plans.maxActivations')"
          type="number"
          min="0"
          class="my-2"
          :disabled="!draft.slug"
          :messages="$t('admin.plans.maxActivationsCaption')"
        />
      </va-card-content>
      <va-card-actions align="right">
        <va-button color="textInverted" @click="ok">{{ $t('common.cancel') }}</va-button>
        <va-button id="saveApp" class="mr-2" :disabled="!draft.slug || !hasDraftPlans" @click="saveApp(ok)">{{ $t('common.save') }}</va-button>
      </va-card-actions>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    plan: Object,
    errors: Object,
    email_servers: Object,
    apps: Object,
    org_types: Array,
    control_panel: Object,
    enabled_currencies: {
      type: Array,
      default: () => ['USD']
    }
  },
  data () {
    const appPlans = {}

    Object.values(this.apps).forEach((app) => {
      appPlans[app.slug] = []
      Object.values(app.plans).forEach((plan) => {
        appPlans[app.slug].push({ value: plan.id, text: plan.name })
      })
    })

    const buildCurrencyPrices = (component) => {
      const result = {}
      for (const currency of this.enabled_currencies) {
        const perCurrency = this.plan.settings?.[component]?.prices?.[currency]
        result[currency] = {
          amount: perCurrency?.amount ?? this.plan.settings?.[component]?.price ?? null,
          price_id: perCurrency?.price_id ?? (currency === this.enabled_currencies[0] ? (this.plan.settings?.[component]?.price_id ?? '') : ''),
        }
      }
      return result
    }

    return {
      originalType: this.plan.type,
      features: this.plan.features,
      showAppModal: false,
      editingSlug: null,
      draft: { slug: null, plans: null, max: 1 },
      app_plans: appPlans,
      planTypes: [
        {
          text: this.$t('admin.plans.package'),
          value: 'package'
        },
        {
          text: this.$t('admin.plans.payPerApp'),
          value: 'app'
        }
      ],
      form: useForm({
        name: this.plan.name,
        description: this.plan.description,
        payment_enabled: this.plan.payment_enabled,
        type: this.plan.type,
        displayed_features: this.plan.features,
        default: this.plan.is_default,
        status: this.plan.status === 'available',
        domain_enabled: this.plan.domain_enabled,
        domain_max: this.plan.domain_max,
        email_enabled: this.plan.email_enabled,
        email_server: this.plan.email_server,
        org_type: this.plan.org_type,
        domains: {
          connect: this.plan.domains.connect,
          register: this.plan.domains.register,
          transfer: this.plan.domains.transfer
        },
        suborganizations: {
          enabled: this.plan.settings.suborganizations?.enabled || false
        },
        base: {
          standard_label: this.plan.settings.base?.standard_label,
          minimal_label: this.plan.settings.base?.minimal_label,
          // Plans saved before these were set apart from the names are on when they have one
          minimal_enabled: this.plan.settings.base?.minimal_enabled ?? !!this.plan.settings.base?.minimal_label
        },
        standard: {
          storage: this.plan.settings.standard?.storage,
          max: this.plan.settings.standard?.max
        },
        basic: {
          storage: this.plan.settings.basic?.storage,
          max: this.plan.settings.basic?.max,
          name: this.plan.settings.basic?.name,
          enabled: this.plan.settings.basic?.enabled ?? !!this.plan.settings.basic?.name,
          amount: this.plan.settings.basic?.amount
        },
        storage: {
          amount: this.plan.settings.storage?.amount,
          max: this.plan.settings.storage?.max
        },
        email: {
          storage: this.plan.settings.email?.storage,
          max: this.plan.settings.email?.max
        },
        prices: {
          base: buildCurrencyPrices('base'),
          standard: buildCurrencyPrices('standard'),
          basic: buildCurrencyPrices('basic'),
          storage: buildCurrencyPrices('storage'),
          application: buildCurrencyPrices('application'),
          email: buildCurrencyPrices('email'),
        },
        web_server: this.plan.web_server,
        app_plans: this.plan.app_plans
      })
    }
  },
  computed: {
    typeChanged () {
      return this.originalType !== null && this.form.type !== this.originalType
    },
    // Pay per app plans can offer several app plans per app, packaged plans only one
    isPayPerApp () {
      return this.form.type === 'app'
    },
    hasDraftPlans () {
      return Array.isArray(this.draft.plans) ? this.draft.plans.length > 0 : !!this.draft.plans
    },
    // Apps with at least one app plan selected are the ones offered to users
    addedApps () {
      return Object.values(this.apps).filter((app) => this.selectedPlanIds(app.slug).length > 0)
    },
    availableApps () {
      return Object.values(this.apps).filter((app) => this.selectedPlanIds(app.slug).length === 0)
    }
  },
  methods: {
    selectedPlanIds (slug) {
      const selected = this.form.app_plans[slug]?.plans
      if (Array.isArray(selected)) return selected
      return selected ? [selected] : []
    },
    appPlanNames (slug) {
      return this.selectedPlanIds(slug)
        .map((id) => this.app_plans[slug]?.find((plan) => plan.value === id)?.text ?? id)
        .join(', ')
    },
    emptyDraftPlans () {
      return this.isPayPerApp ? [] : null
    },
    openAddApp () {
      this.editingSlug = null
      this.draft = { slug: null, plans: this.emptyDraftPlans(), max: 1 }
      this.showAppModal = true
    },
    openEditApp (app) {
      this.editingSlug = app.slug
      const ids = this.selectedPlanIds(app.slug)
      this.draft = {
        slug: app.slug,
        plans: this.isPayPerApp ? [...ids] : (ids[0] ?? null),
        max: this.form.app_plans[app.slug].max ?? 0
      }
      this.showAppModal = true
    },
    saveApp (close) {
      this.form.app_plans[this.draft.slug] = {
        plans: Array.isArray(this.draft.plans) ? this.draft.plans : [this.draft.plans],
        max: this.draft.max
      }
      close()
    },
    removeApp (slug) {
      this.form.app_plans[slug] = { plans: [], max: 0 }
    },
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

<style>
</style>
