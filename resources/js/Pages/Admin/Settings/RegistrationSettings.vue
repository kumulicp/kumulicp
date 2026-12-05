<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from './SettingsLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm } from '@inertiajs/vue3'
</script>
<template>
  <Head>
    <title>{{ $t('settings.selfRegistration') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="form.put('/admin/settings/registration')">
    <settings-section icon="shield" :title="$t('settings.captcha')" :description="$t('settings.captchaDescription')">
      <va-select
        v-model="form.captcha_provider"
        :label="$t('settings.captchaProvider')"
        :options="providerOptions"
        value-by="value"
        text-by="label"
        class="full-width"
      />
      <template v-if="form.captcha_provider">
        <va-input
          v-model="form.captcha_site_key"
          :label="$t('settings.captchaSiteKey')"
          class="full-width"
          :error="$page.props.errors.captcha_site_key"
          :error-messages="$page.props.errors.captcha_site_key"
        />
        <va-input
          v-model="form.captcha_secret_key"
          type="password"
          autocomplete="new-password"
          :label="$t('settings.captchaSecretKey')"
          :placeholder="settings.captcha_secret_key_set ? $t('settings.captchaSecretKeySet') : ''"
          class="full-width"
          :error="$page.props.errors.captcha_secret_key"
          :error-messages="$page.props.errors.captcha_secret_key"
        />
      </template>
    </settings-section>

    <settings-footer>
      <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
    </settings-footer>
  </form>
</template>

<script>
export default {
  layout: (h, page) => h(AppLayout, () => h(SettingsLayout, () => page)),
  props: {
    settings: Object,
    errors: Object,
  },
  data () {
    return {
      providerOptions: [
        { value: null, label: this.$t('settings.captchaNone') },
        { value: 'turnstile', label: this.$t('settings.captchaTurnstile') },
        { value: 'hcaptcha', label: this.$t('settings.captchaHcaptcha') },
      ],
      form: useForm({
        captcha_provider: this.settings.captcha_provider ?? null,
        captcha_site_key: this.settings.captcha_site_key ?? '',
        captcha_secret_key: '',
      }),
    }
  },
}
</script>
