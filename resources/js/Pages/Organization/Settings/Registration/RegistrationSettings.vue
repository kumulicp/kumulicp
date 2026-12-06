<script setup lang="ts">
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsToggle from '@/components/SettingsToggle.vue'
import { Link, useForm } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('registrationSettings.title') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('registrationSettings.title')"
      :subtitle="$t('registrationSettings.subtitle')"
      icon="person_add"
    />

    <va-card-content>
      <form @submit.prevent="form.put('/settings/registration')">
        <settings-section
          icon="link"
          :title="$t('registrationSettings.linkTitle')"
          :description="$t('registrationSettings.linkDescription')"
        >
          <va-input
            id="registrationUrl"
            class="full-width"
            readonly
            :model-value="registration_url"
            :label="$t('organization.settings.selfRegistrationUrl')"
          >
            <template #append>
              <va-button size="small" preset="secondary" :icon="copied ? 'check' : 'content_copy'" :color="copied ? 'success' : 'primary'" @click="copyUrl">
                {{ copied ? $t('organization.settings.copied') : $t('common.copy') }}
              </va-button>
            </template>
          </va-input>
          <va-alert v-if="!open" id="registrationClosed" color="warning" border="left">
            {{ $t('registrationSettings.closed') }}
          </va-alert>
        </settings-section>

        <settings-section
          icon="apps"
          :title="$t('registrationSettings.appsTitle')"
          :description="$t('registrationSettings.appsDescription')"
        >
          <p v-if="apps.length === 0" id="registrationNoApps" class="registration-settings__muted">
            {{ $t('registrationSettings.appsEmpty') }}
          </p>
          <ul v-else class="registration-settings__apps">
            <li v-for="app in apps" :key="app.id" class="registration-settings__app">
              <span class="registration-settings__name">{{ app.name }}</span>
              <va-chip size="small" :color="app.enabled ? 'success' : 'secondary'">
                {{ app.enabled ? $t('registrationSettings.included') : $t('registrationSettings.notIncluded') }}
              </va-chip>
              <Link :href="app.url">{{ $t('registrationSettings.change') }}</Link>
            </li>
          </ul>
        </settings-section>

        <settings-section
          icon="notifications"
          :title="$t('registrationSettings.signupsTitle')"
          :description="$t('registrationSettings.signupsDescription')"
        >
          <settings-toggle
            id="notify_admins"
            v-model="form.notify_admins"
            :label="$t('registrationSettings.notifyLabel')"
            :description="$t('registrationSettings.notifyDescription')"
            :error-messages="$page.props.errors.notify_admins"
          />
          <settings-toggle
            id="require_approval"
            v-model="form.require_approval"
            :label="$t('registrationSettings.approvalLabel')"
            :description="$t('registrationSettings.approvalDescription')"
            :error-messages="$page.props.errors.require_approval"
          />
        </settings-section>

        <settings-footer>
          <va-button id="submit" type="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
        </settings-footer>
      </form>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  props: {
    registration_url: String,
    open: Boolean,
    apps: {
      type: Array,
      default: () => [],
    },
    settings: Object,
    errors: Object,
  },
  data () {
    return {
      copied: false,
      form: useForm({
        notify_admins: this.settings.notify_admins,
        require_approval: this.settings.require_approval,
      }),
    }
  },
  methods: {
    copyUrl () {
      navigator.clipboard.writeText(this.registration_url)
      this.copied = true
      setTimeout(() => { this.copied = false }, 2000)
    },
  },
}
</script>

<style lang="scss">
  .registration-settings {
    &__muted {
      margin: 0;
      color: var(--va-text-secondary);
    }

    &__apps {
      list-style: none;
      margin: 0;
      padding: 0;
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }

    &__app {
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }

    &__name {
      font-weight: 600;
    }
  }
</style>
