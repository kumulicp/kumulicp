<script setup lang="ts">
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsToggle from '@/components/SettingsToggle.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('settings.sso.editSsoProvider') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="provider.label || provider.name"
      :subtitle="$t('settings.sso.editSsoProvider')"
      icon="key"
    >
      <template #actions>
        <Link href="/admin/settings/sso-providers"><va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('settings.ssoProviders') }}</va-button></Link>
      </template>
    </settings-header>

    <va-card-content>
      <form @submit.prevent="form.put('/admin/settings/sso-providers/'+provider.id)">
        <settings-section icon="tune" :title="$t('settings.general')">
          <settings-toggle v-model="form.enabled"
            id="enabled"
            :label="$t('status.enabled')"
            :error-messages="$page.props.errors.enabled" />
          <va-input v-model="form.name"
            immediateValidation
            id="name"
            required-mark
            :label="$t('common.name')"
            class="full-width"
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name" />
          <va-input v-model="form.label"
            immediateValidation
            id="label"
            required-mark
            :label="$t('settings.sso.label')"
            class="full-width"
            :messages="$t('settings.sso.publicFacingLabel')"
            :error="$page.props.errors.label"
            :error-messages="$page.props.errors.label" />
        </settings-section>

        <settings-section icon="link" :title="$t('settings.sso.connection')">
          <va-input v-model="form.client_id"
            immediateValidation
            id="client_id"
            required-mark
            :label="$t('settings.sso.clientId')"
            class="full-width"
            :error="$page.props.errors.client_id"
            :error-messages="$page.props.errors.client_id" />
          <va-input v-model="form.client_secret"
            immediateValidation
            id="client_secret"
            required-mark
            :label="$t('settings.sso.clientSecret')"
            class="full-width"
            :error="$page.props.errors.client_secret"
            :error-messages="$page.props.errors.client_secret" />
          <va-input v-model="form.base_url"
            immediateValidation
            id="base_url"
            required-mark
            :label="$t('settings.sso.baseUrl')"
            class="full-width"
            :error="$page.props.errors.base_url"
            :error-messages="$page.props.errors.base_url" />
          <va-input v-model="form.redirect_url"
            immediateValidation
            id="redirect_url"
            required-mark
            :label="$t('settings.sso.redirectUrl')"
            class="full-width"
            :error="$page.props.errors.redirect_url"
            :error-messages="$page.props.errors.redirect_url" />
          <va-input v-model="form.scopes"
            immediateValidation
            id="scopes"
            required-mark
            :label="$t('settings.sso.scopes')"
            class="full-width"
            :error="$page.props.errors.scopes"
            :error-messages="$page.props.errors.scopes" />
        </settings-section>

        <settings-footer>
          <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
        </settings-footer>
      </form>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  props: {
    provider: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({
        name: this.provider.name,
        label: this.provider.label,
        client_id: this.provider.client_id,
        client_secret: this.provider.client_secret,
        base_url: this.provider.base_url,
        redirect_url: this.provider.redirect_url,
        scopes: this.provider.scopes,
        enabled: this.provider.enabled
      })
    }
  }
}
</script>
