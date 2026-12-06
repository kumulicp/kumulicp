<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from './SettingsLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import TinymceEditor from '@/components/FormInputs/TinymceEditor.vue'
import { useForm } from '@inertiajs/vue3'
import { useColors } from 'vuestic-ui'
import { CURRENCIES } from '@/constants/currencies'

</script>
<template>
  <Head>
    <title>{{ $t('settings.editServerSettings') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="form.put('/admin/settings')">
    <settings-section icon="tune" :title="$t('settings.general')">
      <va-input v-model="form.base_domain"
        :label="$t('settings.baseDomain')"
        id="baseDomain"
        class="full-width"
        immediateValidation
        :error="$page.props.errors.base_domain"
        :error-messages="$page.props.errors.base_domain"
      />
      <div class="settings-section__row">
        <va-input v-model="form.terms_url"
          :label="$t('settings.termsUrl')"
          id="termsUrl"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.terms_url"
          :error-messages="$page.props.errors.terms_url"
        />
        <va-input v-model="form.docs_url"
          :label="$t('settings.docsUrl')"
          id="docsUrl"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.docs_url"
          :error-messages="$page.props.errors.docs_url"
        />
      </div>
      <div class="settings-section__row">
        <va-input v-model="form.support_email"
          :label="$t('settings.supportEmail')"
          id="supportEmail"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.support_email"
          :error-messages="$page.props.errors.support_email"
        />
        <va-input v-model="form.error_email"
          :label="$t('settings.errorEmail')"
          id="errorEmail"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.error_email"
          :error-messages="$page.props.errors.error_email"
        />
      </div>
      <va-select v-model="form.default_locale"
        :label="$t('settings.defaultLanguage')"
        id="defaultLocale"
        class="full-width"
        :options="localeOptions"
        value-by="code"
        text-by="name"
        immediateValidation
        :error="$page.props.errors.default_locale"
        :error-messages="$page.props.errors.default_locale"
      />
    </settings-section>

    <settings-section icon="palette" :title="$t('settings.theme')">
      <!-- va-color-input's compiled root uses a hoisted static vnode shared across
      instances, so an `id` passed as a fallthrough attribute leaks onto every
      va-color-input on the page (Vuestic UI 1.10.3). Wrap in a div instead. -->
      <div id="primaryColor">
        <va-color-input v-model="form.primary_color"
          :label="$t('settings.primaryColor')"
          class="full-width"
          immediateValidation
          @update:modelValue="changeColors()"
          :error="$page.props.errors.primary_color"
          :error-messages="$page.props.errors.primary_color"
        />
      </div>
      <div id="secondaryColor">
        <va-color-input v-model="form.secondary_color"
          :label="$t('settings.secondaryColor')"
          class="full-width"
          immediateValidation
          @update:modelValue="changeColors"
          :error="$page.props.errors.secondary_color"
          :error-messages="$page.props.errors.secondary_color"
        />
      </div>
      <div id="textSecondaryColor">
        <va-color-input v-model="form.text_secondary_color"
          :label="$t('settings.textSecondaryColor')"
          class="full-width"
          immediateValidation
          @update:modelValue="changeColors"
          :error="$page.props.errors.text_secondary_color"
          :error-messages="$page.props.errors.text_secondary_color"
        />
      </div>
    </settings-section>

    <settings-section icon="payments" :title="$t('settings.currency')" :description="$t('settings.currencyDescription')">
      <va-select
        v-model="form.default_currency"
        :label="$t('settings.defaultCurrency')"
        :options="currencyOptions"
        value-by="value"
        text-by="text"
        class="full-width"
        id="defaultCurrency"
        immediateValidation
        :error="!!$page.props.errors.default_currency"
        :error-messages="$page.props.errors.default_currency"
      />
      <va-select
        v-model="form.enabled_currencies"
        :label="$t('settings.enabledCurrencies')"
        :options="currencyOptions"
        value-by="value"
        text-by="text"
        multiple
        class="full-width"
        id="enabledCurrencies"
        immediateValidation
        :error="!!$page.props.errors.enabled_currencies"
        :error-messages="$page.props.errors.enabled_currencies"
      />
      <p class="va-text-secondary m-0">{{ $t('settings.currencyNote') }}</p>
    </settings-section>

    <settings-section icon="waving_hand" :title="$t('settings.welcomePage')" stacked>
      <tinymce-editor v-model:htmlContent="form.welcome_page" />
    </settings-section>

    <settings-footer>
      <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
    </settings-footer>
  </form>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(SettingsLayout, () => page))
  },
  props: {
    settings: Object,
    locales: Object,
    errors: Object
  },
  data () {
    const { getColors } = useColors()
    const primary = getColors().primary
    const secondary = getColors().secondary
    const textSecondary = getColors().textSecondary ?? '#64748b'

    return {
      defaultPrimaryColor: primary,
      defaultSecondaryColor: secondary,
      defaultTextSecondaryColor: textSecondary,
      currencyOptions: CURRENCIES.map(c => ({ value: c.code, text: `${c.code} — ${c.label}` })),
      localeOptions: Object.entries(this.locales || {}).map(([code, name]) => ({ code, name })),
      form: useForm({
        base_domain: this.settings.base_domain,
        terms_url: this.settings.terms_url,
        docs_url: this.settings.docs_url,
        welcome_page: this.settings.welcome_page,
        primary_color: this.settings.primary_color,
        secondary_color: this.settings.secondary_color,
        text_secondary_color: this.settings.text_secondary_color,
        support_email: this.settings.support_email,
        error_email: this.settings.error_email,
        default_currency: this.settings.default_currency ?? 'USD',
        enabled_currencies: this.settings.enabled_currencies ?? ['USD'],
        default_locale: this.settings.default_locale
      })
    }
  },
  methods: {
    changeColors () {
      const { setColors } = useColors()

      setColors({
        primary: this.form.primary_color && this.form.primary_color != '' ? this.form.primary_color : this.defaultPrimaryColor,
        secondary: this.form.secondary_color && this.form.secondary_color != '' ? this.form.secondary_color : this.defaultSecondaryColor,
        textSecondary: this.form.text_secondary_color && this.form.text_secondary_color != '' ? this.form.text_secondary_color : this.defaultTextSecondaryColor
      })
    }
  }
}
</script>

