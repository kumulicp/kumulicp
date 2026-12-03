<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppCustomizations from '@/components/App/AppCustomizations.vue'
import AppSettings from '@/components/App/AppSettings.vue'
import AppStatusIcon from '@/components/App/AppStatusIcon.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm, Link } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('organization.apps.settingsTitle') }} - Control Panel</title>
  </Head>
  <va-card class="app-edit mb-4">
    <div class="app-edit__header">
      <div class="app-edit__identity">
        <div class="app-edit__logo">
          <img :src="'/images/' + app.slug + '.png'" :alt="app.name" @error="showGenericLogo" />
          <app-status-icon :status="app.status" :maintenance="app.maintenance" class="app-edit__status" />
        </div>
        <div class="min-w-0">
          <h1 class="app-edit__title">{{ app.label }}</h1>
          <p class="app-edit__subtitle">{{ $t('organization.apps.settingsTitle') }} · {{ app.name }}</p>
        </div>
      </div>
      <div v-if="$page.props.flags?.tickets" class="flex flex-wrap gap-2">
        <Link :href="`/support/tickets?assigned=all&status=all&app=${app.id}`"><va-button size="small" preset="secondary" border-color="primary">{{ $t('tickets.viewAppTickets') }}</va-button></Link>
        <Link :href="`/support/tickets/create?app=${app.id}`"><va-button size="small" icon="support_agent">{{ $t('tickets.getHelp') }}</va-button></Link>
      </div>
    </div>

    <va-card-content>
      <va-alert v-if="app.maintenance && app.status === 'active'" id="maintenanceMode" color="warning" icon="fa-screwdriver-wrench" border="left" class="mb-4">
        {{ $t('organization.apps.maintenanceNotice') }}
      </va-alert>
      <va-alert
        v-if="tasks.length > 0"
        color="primary"
        border="left"
        class="mb-4"
      >
        <div v-for="(task, index) in tasks" :key="index">
          {{ task.description }} <a v-if="task.url" :href="task.url" class="ml-5">{{ $t('organization.apps.viewDocs') }}</a>
        </div>
      </va-alert>

      <form @submit.prevent="form.put('/apps/'+app.id, {onSuccess: () => appUpdated()})">
        <settings-section
          icon="tune"
          :title="$t('organization.apps.sectionGeneral')"
          :description="$t('organization.apps.sectionGeneralDescription')"
        >
          <va-input
            id="label"
            v-model="form.label"
            class="full-width"
            :label="$t('organization.apps.appLabel')"
            immediateValidation
            :error="$page.props.errors.label"
            :error-messages="$page.props.errors.label"
          />
          <va-select
            v-if="domains.length > 0"
            id="domain"
            v-model="form.domain"
            class="full-width"
            :label="$t('organization.apps.domainLabel')"
            :options="domains"
            text-by="text"
            value-by="value"
            placement="auto"
            immediateValidation
            :error="$page.props.errors.domain"
            :error-messages="$page.props.errors.domain"
          />
          <template v-if="can.add_custom_subdomain && form.domain === 'connection'">
            <va-input
              v-if="parent_domains.length > 0"
              id="subdomain"
              v-model="form.subdomain"
              class="full-width"
              :label="$t('organization.apps.subdomain')"
              :messages="form.parent_domain ? form.subdomain+'.'+listedParentDomains[form.parent_domain] : ''"
              immediateValidation
              :error="$page.props.errors.subdomain"
              :error-messages="$page.props.errors.subdomain"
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
          </template>

          <dl v-if="app.organization || app.parent_app || app.inherited_domain" class="app-edit__facts">
            <div v-if="app.organization">
              <dt>{{ $t('organization.organization') }}</dt>
              <dd>{{ app.organization.name }}</dd>
            </div>
            <div v-if="app.parent_app" id="addonTo">
              <dt>{{ $t('organization.apps.addonTo') }}</dt>
              <dd><Link :href="'/apps/'+app.parent_app.id+'/edit'" target="_blank">{{ app.parent_app.name }}</Link></dd>
            </div>
            <div v-if="app.inherited_domain" id="inheritedDomain">
              <dt>{{ $t('organization.apps.domainLabel') }}</dt>
              <dd><a :href="app.inherited_domain.address" target="_blank">{{ app.inherited_domain.domain }}</a></dd>
            </div>
          </dl>
        </settings-section>

        <settings-section
          v-if="app.admin_access"
          icon="admin_panel_settings"
          :title="$t('organization.apps.sectionAccess')"
          :description="$t('organization.apps.sectionAccessDescription')"
        >
          <va-input
            :model-value="app.admin_password"
            :type="isPasswordVisible ? 'text' : 'password'"
            class="full-width"
            :label="$t('organization.apps.loginPassword')"
            :messages="$t('organization.apps.recommendPasswordChange')"
            placeholder="#########"
            immediateValidation
            readonly
            @click-append-inner="isPasswordVisible = !isPasswordVisible"
          >
            <template #appendInner>
              <va-icon
                :name="isPasswordVisible ? 'visibility_off' : 'visibility'"
                size="small"
                color="primary"
              />
            </template>
          </va-input>
        </settings-section>

        <settings-section
          v-if="Object.keys(customizations).length > 0 || settings.length > 0"
          icon="extension"
          :title="$t('admin.apps.appSettings')"
          :description="$t('organization.apps.sectionSettingsDescription')"
        >
          <app-customizations v-if="Object.keys(customizations).length > 0" :customizations="customizations" :customizations_form="form.customizations" @update:customizations="updateCustomizations($event)" />
          <app-settings :settings="settings" :settings_form="form.configurations" @update:settings="updateSettings($event)" />
        </settings-section>

        <settings-section
          v-if="can_enable_self_registration"
          icon="group_add"
          :title="$t('organization.settings.registration')"
          :description="$t('organization.apps.sectionRegistrationDescription')"
        >
          <div class="app-edit__toggle" :class="{ 'app-edit__toggle--on': form.self_registration_enabled }">
            <div>
              <div class="app-edit__toggle-label">{{ $t('organization.settings.selfRegistrationEnabled') }}</div>
              <div class="app-edit__muted">{{ $t('organization.settings.selfRegistrationDescription') }}</div>
            </div>
            <va-switch
              id="self_registration_enabled"
              v-model="form.self_registration_enabled"
              immediateValidation
              :error="$page.props.errors.self_registration_enabled"
              :error-messages="$page.props.errors.self_registration_enabled"
            />
          </div>

          <va-input
            v-if="form.self_registration_enabled"
            readonly
            class="full-width"
            :model-value="app.registration_url"
            :label="$t('organization.settings.selfRegistrationUrl')"
          >
            <template #prependInner>
              <va-icon name="link" size="small" color="textSecondary" />
            </template>
            <template #appendInner>
              <va-button size="small" preset="secondary" :icon="copied ? 'check' : 'content_copy'" :color="copied ? 'success' : 'primary'" @click="copyRegistrationUrl">
                {{ copied ? $t('organization.settings.copied') : $t('common.copy') }}
              </va-button>
            </template>
          </va-input>

          <div v-if="registrationApps.length > 0" id="registrationAccess">
            <div class="app-edit__list-label">{{ $t('organization.settings.selfRegistrationAccess') }}</div>
            <p class="app-edit__muted mb-3">{{ $t('organization.settings.selfRegistrationAccessDescription') }}</p>
            <ul class="app-edit__apps">
              <li v-for="registrationApp in registrationApps" :key="registrationApp.id" class="app-edit__app">
                <img
                  :src="'/images/' + registrationApp.slug + '.png'"
                  :alt="registrationApp.name"
                  class="app-edit__app-logo"
                  @error="showGenericLogo"
                />
                <div class="min-w-0">
                  <div class="app-edit__app-name">{{ registrationApp.name }}</div>
                  <div v-if="registrationApp.description" class="app-edit__muted">{{ registrationApp.description }}</div>
                  <div v-for="role in registrationApp.roles" :key="role.name" class="app-edit__role">
                    <va-icon name="badge" size="1rem" color="primary" />
                    <span>
                      <strong>{{ $t('organization.settings.selfRegistrationRole', { role: role.name }) }}</strong>
                      <span v-if="role.description" class="app-edit__muted"> · {{ role.description }}</span>
                    </span>
                  </div>
                </div>
              </li>
            </ul>
          </div>
        </settings-section>

        <div class="app-edit__footer">
          <va-button
            id="submit"
            type="submit"
            :disabled="form.processing || !can.update_app"
            :loading="form.processing"
          >
            <template v-if="can.update_app">
              {{ $t('common.update') }}
            </template>
            <template v-else>
              {{ $t('organization.apps.unableToUpdate') }}
            </template>
          </va-button>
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
    showGenericLogo (event) {
      if (!event.target.src.endsWith('/images/generic.png')) {
        event.target.src = '/images/generic.png'
      }
    },
    copyRegistrationUrl () {
      navigator.clipboard.writeText(this.app.registration_url)
      this.copied = true
      setTimeout(() => { this.copied = false }, 2000)
    }
  }
}
</script>

<style lang="scss">
  .app-edit {
    &__header {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      padding: 1.5rem;
      border-bottom: 1px solid var(--va-background-border);
    }

    &__identity {
      display: flex;
      align-items: center;
      gap: 1rem;
      min-width: 0;
    }

    &__logo {
      position: relative;
      flex-shrink: 0;
      width: 3.5rem;
      height: 3.5rem;
      padding: 0.5rem;
      border-radius: 0.75rem;
      background: var(--va-background-element);

      img {
        width: 100%;
        height: 100%;
        object-fit: contain;
      }
    }

    &__status {
      position: absolute;
      right: -0.375rem;
      bottom: -0.375rem;
      padding: 2px;
      border-radius: 50%;
      background: var(--va-background-secondary);
    }

    &__title {
      margin: 0;
      font-size: 1.5rem;
      font-weight: 700;
      line-height: 1.2;
      color: var(--va-text-primary);
    }

    &__subtitle {
      margin: 0.125rem 0 0;
      color: var(--va-text-secondary);
    }

    &__muted {
      margin: 0;
      font-size: 0.9rem;
      color: var(--va-text-secondary);
    }

    &__facts {
      display: flex;
      flex-wrap: wrap;
      gap: 0.75rem 2rem;
      margin: 0;

      dt {
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--va-text-secondary);
      }

      dd {
        margin: 0;
      }
    }

    &__toggle {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1.5rem;
      padding: 1rem 1.25rem;
      border: 1px solid var(--va-background-border);
      border-radius: 0.75rem;
      transition: border-color 0.2s, background-color 0.2s;

      &--on {
        border-color: color-mix(in srgb, var(--va-primary) 40%, transparent);
        background: color-mix(in srgb, var(--va-primary) 5%, transparent);
      }
    }

    &__toggle-label {
      font-weight: 600;
      color: var(--va-text-primary);
    }

    &__list-label {
      font-weight: 600;
      color: var(--va-text-primary);
    }

    &__apps {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
      margin: 0;
      padding: 0;
      list-style: none;
    }

    &__app {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
      padding: 0.75rem 1rem;
      border: 1px solid var(--va-background-border);
      border-radius: 0.75rem;
    }

    &__app-logo {
      flex-shrink: 0;
      width: 2.5rem;
      height: 2.5rem;
      padding: 0.25rem;
      border-radius: 0.5rem;
      background: var(--va-background-element);
      object-fit: contain;
    }

    &__app-name {
      font-weight: 600;
      color: var(--va-text-primary);
    }

    &__role {
      display: flex;
      align-items: flex-start;
      gap: 0.375rem;
      margin-top: 0.375rem;
      font-size: 0.9rem;

      .va-icon {
        margin-top: 0.125rem;
      }
    }

    &__footer {
      display: flex;
      justify-content: flex-end;
      padding-top: 1.5rem;
    }
  }
</style>
