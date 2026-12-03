<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppCustomizations from '@/components/App/AppCustomizations.vue'
import AppSettings from '@/components/App/AppSettings.vue'
import AppStatusIcon from '@/components/App/AppStatusIcon.vue'
import { useForm, Link } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('organization.apps.settingsTitle') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <va-card-title>
      <app-status-icon :status="app.status" :maintenance="app.maintenance" class="mr-2" />
      {{ $t('organization.apps.labelSettings', { label: app.label }) }}
    </va-card-title>
    <va-card-content>
      <div v-if="$page.props.flags?.tickets" class="mb-4 flex flex-wrap gap-2">
        <Link :href="`/support/tickets/create?app=${app.id}`"><va-button size="small" icon="support_agent">{{ $t('tickets.getHelp') }}</va-button></Link>
        <Link :href="`/support/tickets?assigned=all&status=all&app=${app.id}`"><va-button size="small" preset="secondary" border-color="primary">{{ $t('tickets.viewAppTickets') }}</va-button></Link>
      </div>
      <va-alert v-if="app.maintenance && app.status === 'active'" id="maintenanceMode" color="warning" icon="fa-screwdriver-wrench" class="mb-5">
        {{ $t('organization.apps.maintenanceNotice') }}
      </va-alert>
      <va-alert
        color="primary"
        border="top"
        border-color="primary"
        class="mb-5"
        v-if="tasks.length > 0"
      >
        <div v-for="(task, index) in tasks" :key="index">
          {{ task.description }} <a v-if="task.url" :href="task.url" class="ml-5">{{ $t('organization.apps.viewDocs') }}</a>
        </div>
      </va-alert>
      <form @submit.prevent="form.put('/apps/'+app.id, {onSuccess: () => appUpdated()})">
        <div v-if="app.organization" class="row">
          <div class="flex flex-col xs12 lg6">
            <div class="va-title va-text-left text-color-primary">
              {{ $t('organization.organization') }}
            </div>
            {{ app.organization.name }}
          </div>
        </div>
        <div v-if="app.admin_access" class="row">
          <div class="flex flex-col xs12 lg6">
            <va-input
                :model-value="app.admin_password"
                :type="isPasswordVisible ? 'text' : 'password'"
                :label="$t('organization.apps.loginPassword')"
                :messages="$t('organization.apps.recommendPasswordChange')"
                placeholder="#########"
                immediateValidation
                @click-append-inner="isPasswordVisible = !isPasswordVisible"
                readonly
            >
                <template #appendInner>
                <va-icon
                    :name="isPasswordVisible ? 'visibility_off' : 'visibility'"
                    size="small"
                    color="primary"
                />
                </template>
            </va-input>
          </div>
        </div>
        <div v-if="app.parent_app || app.inherited_domain" class="row">
          <div v-if="app.parent_app" id="addonTo" class="flex flex-col xs12 lg6">
            <div class="va-title va-text-left text-color-primary">
              {{ $t('organization.apps.addonTo') }}
            </div>
            <Link :href="'/apps/'+app.parent_app.id+'/edit'" target="_blank">{{ app.parent_app.name }}</Link>
          </div>
          <div v-if="app.inherited_domain" id="inheritedDomain" class="flex flex-col xs12 lg6">
            <div class="va-title va-text-left text-color-primary">
              {{ $t('organization.apps.domainLabel') }}
            </div>
            <a :href="app.inherited_domain.address" target="_blank">{{ app.inherited_domain.domain }}</a>
          </div>
        </div>
        <va-divider v-if="app.parent_app || app.inherited_domain || app.admin_access" class="my-2"/>
        <div class="row">
          <div class="flex flex-col xs12 lg6">
            <va-input
              id="label"
              v-model="form.label"
              :label="$t('organization.apps.appLabel')"
              immediateValidation
              :error="$page.props.errors.label"
              :error-messages="$page.props.errors.label"
            />
          </div>
        </div>
        <div class="row">
          <div v-if="domains.length > 0" id="domain" class="flex flex-col xs12 lg6 mb-2">
            <va-select
              v-model="form.domain"
              :label="$t('organization.apps.domainLabel')"
              :options="domains"
              text-by="text"
              value-by="value"
              placement="auto"
              immediateValidation
              :error="$page.props.errors.domain"
              :error-messages="$page.props.errors.domain"
            />
          </div>
          <div v-if="can.add_custom_subdomain && form.domain === 'connection'" class="flex flex-col xs12 lg6 mb-2">
            <va-input v-model="form.subdomain"
              id="subdomain"
              :label="$t('organization.apps.subdomain')"
              v-if="parent_domains.length > 0"
              :messages="form.parent_domain ? form.subdomain+'.'+listedParentDomains[form.parent_domain] : ''"
              immediateValidation
              :error="$page.props.errors.subdomain"
              :error-messages="$page.props.errors.subdomain"
              class="mb-3"
              :placeholder="$t('organization.apps.subdomainPlaceholder')"
            >
              <template #append>
                <va-select
                  id="parentDomain"
                  v-model="form.parent_domain"
                  :options="parent_domains"
                  text-by="text"
                  value-by="value"
                  immediateValidation
                  :error="$page.props.errors.parent_domain"
                  :error-messages="$page.props.errors.parent_domain"
                  :placeholder="$t('organization.apps.choosePrimaryDomain')"
                >
                  <template #prepend>
                    <div class="mx-1">.</div>
                  </template>
                </va-select>
              </template>
            </va-input>
            <p v-else class="text-color-danger">
              {{ $t('organization.apps.noDomainForSubdomain') }}
            </p>
          </div>
        </div>
        <app-customizations v-if="Object.keys(customizations).length > 0" :customizations="customizations" :customizations_form="form.customizations" @update:customizations="updateCustomizations($event)" />
        <h5 v-if="settings.length > 0" class="va-h5">{{ $t('admin.apps.appSettings') }}</h5>
        <app-settings :settings="settings" :settings_form="form.configurations" @update:settings="updateSettings($event)" />
        <template v-if="can_enable_self_registration">
          <va-divider class="my-2"/>
          <h6 class="va-h6 mb-2">{{ $t('organization.settings.registration') }}</h6>
          <div class="row">
            <div class="flex flex-col xs12 lg6 mb-2">
              <va-switch v-model="form.self_registration_enabled"
                id="self_registration_enabled"
                left-label
                immediateValidation
                :error="$page.props.errors.self_registration_enabled"
                :error-messages="$page.props.errors.self_registration_enabled"
              >
                {{ $t('organization.settings.selfRegistrationEnabled') }}
              </va-switch>
              <p class="va-text-secondary">{{ $t('organization.settings.selfRegistrationDescription') }}</p>
            </div>
            <div v-if="form.self_registration_enabled" class="flex flex-col xs12 lg6 mb-2">
              <va-input
                readonly
                :model-value="app.registration_url"
                :label="$t('organization.settings.selfRegistrationUrl')"
              >
                <template #appendInner>
                  <va-button size="small" preset="plain" @click="copyRegistrationUrl">
                    {{ copied ? $t('organization.settings.copied') : $t('common.copy') }}
                  </va-button>
                </template>
              </va-input>
            </div>
          </div>
          <div v-if="registrationApps.length > 0" id="registrationAccess" class="row">
            <div class="flex flex-col xs12 mb-2">
              <p class="mb-1">{{ $t('organization.settings.selfRegistrationAccess') }}</p>
              <p class="va-text-secondary mb-2">{{ $t('organization.settings.selfRegistrationAccessDescription') }}</p>
              <ul class="mb-0">
                <li v-for="registrationApp in registrationApps" :key="registrationApp.id" class="mb-2">
                  <strong>{{ registrationApp.name }}</strong><span v-if="registrationApp.description"> - {{ registrationApp.description }}</span>
                  <ul class="ml-4">
                    <li v-for="role in registrationApp.roles" :key="role.name">
                      {{ $t('organization.settings.selfRegistrationRole', { role: role.name }) }}<span v-if="role.description" class="va-text-secondary"> - {{ role.description }}</span>
                    </li>
                  </ul>
                </li>
              </ul>
            </div>
          </div>
        </template>
        <div class="row">
          <div class="flex flex-col xs12">
            <div>
              <va-button type="submit"
                id="submit"
                :disabled="form.processing || !can.update_app"
              >
                <template v-if="can.update_app">
                  {{ $t('common.update') }}
                </template>
                <template v-else>
                  {{ $t('organization.apps.unableToUpdate') }}
                </template>
              </va-button>
            </div>
          </div>
        </div>
      </form>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    app: Object,
    customizations: Object,
    domains: Object,
    tasks: Object,
    errors: Object,
    can: Object,
    parent_domains: Object,
    settings: Object,
    can_enable_self_registration: Boolean,
    registration_access: {
      type: Array,
      default: () => []
    }
  },
  computed: {
    // Every app the link hands out, with this one only while its switch is on, so the list shows what saving would do
    registrationApps () {
      return this.registration_access.filter((registrationApp) => registrationApp.id !== this.app.id || this.form.self_registration_enabled)
    }
  },
  data () {
    const customizationsForm = {}
    for (const [name, value] of Object.entries(this.customizations)) {
      customizationsForm[name] = value.status
    }

    const settings = {}
    for (const setting of Object.values(this.settings)) {
      settings[setting.name] = setting.value
    }

    const parentDomains = {}

    for (const domain of Object.values(this.parent_domains)) {
      parentDomains[domain.value] = domain.text
    }

    return {
      listedParentDomains: parentDomains,
      isPasswordVisible: false,
      copied: false,
      form: useForm({
        domain: this.app.domain,
        customizations: customizationsForm,
        label: this.app.label,
        parent_domain: null,
        subdomain: '',
        configurations: settings,
        self_registration_enabled: this.app.self_registration_enabled
      })
    }
  },
  methods: {
    updateCustomizations (event) {
      this.form.customizations = event
    },
    updateSettings (event) {
      this.form.configurations = event
    },
    appUpdated () {
      this.form.domain = this.app.domain
      this.form.subdomain = ''
      this.form.parent_domain = null
    },
    copyRegistrationUrl () {
      navigator.clipboard.writeText(this.app.registration_url)
      this.copied = true
      setTimeout(() => { this.copied = false }, 2000)
    }
  }
}
</script>

<style></style>
