<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from './SettingsLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useInputMask, createRegexMask } from 'vuestic-ui'



const phoneNumber = ref()
useInputMask(createRegexMask(/(\+\d \(\d{3}\)|\d{3}) (\d){3}-(\d){4}/), phoneNumber)
</script>
<template>
  <Head>
    <title>{{ $t('settings.editServerSettings') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="form.put('/admin/settings/invoice')">
    <settings-section icon="receipt_long" :title="$t('settings.invoiceInfo')">
      <div class="settings-section__row">
        <va-input v-model="form.invoice_vendor_name"
          id="invoiceVendorName"
          class="full-width"
          :label="$t('settings.vendorName')"
          immediateValidation
          mark-required
          :error="$page.props.errors.invoice_vendor_name"
          :error-messages="$page.props.errors.invoice_vendor_name"
        />
        <va-input v-model="form.invoice_vendor_product"
          id="invoiceVendorProduct"
          class="full-width"
          :label="$t('settings.productName')"
          immediateValidation
          :error="$page.props.errors.invoice_vendor_product"
          :error-messages="$page.props.errors.invoice_vendor_product"
        />
      </div>
      <va-input v-model="form.invoice_vendor_street"
        id="invoiceVendorStreet"
        class="full-width"
        :label="$t('settings.vendorStreet')"
        immediateValidation
        :error="$page.props.errors.invoice_vendor_street"
        :error-messages="$page.props.errors.invoice_vendor_street"
      />
      <va-input v-model="form.invoice_vendor_location"
        id="invoiceVendorLocation"
        class="full-width"
        :label="$t('settings.vendorLocation')"
        immediateValidation
        :error="$page.props.errors.invoice_vendor_location"
        :error-messages="$page.props.errors.invoice_vendor_location"
      />
      <div class="settings-section__row">
        <va-input v-model="form.invoice_vendor_phone_number"
          id="invoiceVendorPhoneNumber"
          class="full-width"
          :label="$t('settings.vendorPhoneNumber')"
          immediateValidation
          type="tel"
          placeholder="+1 (###) ### ####"
          ref="phoneNumber"
          :error="$page.props.errors.invoice_vendor_phone_number"
          :error-messages="$page.props.errors.invoice_vendor_phone_number"
        />
        <va-input v-model="form.invoice_vendor_email"
          id="invoiceVendorEmail"
          type="email"
          class="full-width"
          :label="$t('settings.vendorEmail')"
          immediateValidation
          :error="$page.props.errors.invoice_vendor_email"
          :error-messages="$page.props.errors.invoice_vendor_email"
        />
      </div>
      <div class="settings-section__row">
        <va-input v-model="form.invoice_vendor_url"
          id="invoiceVendorUrl"
          class="full-width"
          :label="$t('settings.vendorWebside')"
          immediateValidation
          type="url"
          placeholder="https://example.com"
          :error="$page.props.errors.invoice_vendor_url"
          :error-messages="$page.props.errors.invoice_vendor_url"
        />
        <va-input v-model="form.invoice_vendor_vat"
          id="invoiceVendorVat"
          class="full-width"
          :label="$t('settings.vendorVAT')"
          immediateValidation
          :error="$page.props.errors.invoice_vendor_vat"
          :error-messages="$page.props.errors.invoice_vendor_vat"
        />
      </div>
    </settings-section>

    <settings-footer>
      <va-button v-if="stripe"
        id="stripe-webhook-help"
        type="button"
        preset="secondary"
        border-color="primary"
        icon="webhook"
        @click="showStripeWebhook = true"
      >
        {{ $t('settings.stripeWebhook.button') }}
      </va-button>
      <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
    </settings-footer>
  </form>

<va-modal v-if="stripe"
    v-model="showStripeWebhook"
    :title="$t('settings.stripeWebhook.title')"
    hide-default-actions
    size="medium"
  >
    <p class="mb-3">{{ $t('settings.stripeWebhook.about') }}</p>
    <va-alert v-if="! stripe.secret_configured" color="warning" class="mb-3">
      {{ $t('settings.stripeWebhook.secretMissing') }}
    </va-alert>
    <div class="mb-3">
      <va-input :model-value="stripe.webhook_url"
        id="stripeWebhookUrl"
        :label="$t('settings.stripeWebhook.url')"
        readonly
      >
        <template #appendInner>
          <va-button type="button"
            size="small"
            preset="secondary"
            @click="copyWebhookUrl"
          >
            {{ copied ? $t('settings.stripeWebhook.copied') : $t('common.copy') }}
          </va-button>
        </template>
      </va-input>
    </div>
    <p class="va-text-bold mb-1">{{ $t('settings.stripeWebhook.events') }}</p>
    <ul class="mb-3">
      <li v-for="event in stripe.events" :key="event"><code>{{ event }}</code></li>
    </ul>
    <p>
      <a href="https://docs.stripe.com/webhooks" target="_blank" rel="noopener noreferrer">
        {{ $t('settings.stripeWebhook.docs') }}
      </a>
    </p>
    <template #footer>
      <va-button type="button" @click="showStripeWebhook = false">{{ $t('modal.ok') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(SettingsLayout, () => page))
  },
  props: {
    settings: Object,
    stripe: Object,
    errors: Object
  },
  methods: {
    async copyWebhookUrl () {
      try {
        await navigator.clipboard.writeText(this.stripe.webhook_url)
      } catch {
        return
      }

      this.copied = true
      setTimeout(() => { this.copied = false }, 2000)
    }
  },
  data () {
    return {
      showStripeWebhook: false,
      copied: false,
      form: useForm({
        invoice_vendor_name: this.settings.invoice_vendor_name,
        invoice_vendor_product: this.settings.invoice_vendor_product,
        invoice_vendor_street: this.settings.invoice_vendor_street,
        invoice_vendor_location: this.settings.invoice_vendor_location,
        invoice_vendor_phone_number: this.settings.invoice_vendor_phone_number,
        invoice_vendor_email: this.settings.invoice_vendor_email,
        invoice_vendor_url: this.settings.invoice_vendor_url,
        invoice_vendor_vat: this.settings.invoice_vendor_vat
      })
    }
  }
}
</script>

