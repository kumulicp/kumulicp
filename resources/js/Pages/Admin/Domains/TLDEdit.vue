<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import DomainsLayout from './DomainsLayout.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SubpageHeader from '@/components/SubpageHeader.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.domains.editTld') }} - Control Panel</title>
  </Head>
  <SubpageHeader
    :title="$t('admin.domains.editTldTitle', { name: tld.name })"
    back="/admin/service/domains/tlds"
    :back-label="$t('admin.domains.tlds')"
  />
  <form @submit.prevent="form.put('/admin/service/domains/tlds/'+tld.id)">
    <settings-section icon="dns" :title="$t('admin.domains.registrar')" :description="$t('admin.domains.registrarMessage')">
      <va-select v-model="form.registrar"
        id="registrar"
        class="full-width"
        :options="registrars"
        value-by="value"
        text-by="text"
        :label="$t('admin.domains.registrar')"
        :error="$page.props.errors.registrar"
        :error-messages="$page.props.errors.registrar"
      />
    </settings-section>
    <settings-section v-if="form.registrar === 'spaceship'" icon="payments" :title="$t('admin.domains.yearlyPrices')" :description="$t('admin.domains.yearlyPricesMessage')">
      <va-input v-for="price in ['register', 'renew', 'transfer', 'restore']" :key="price"
        v-model="form.prices[price]"
        :id="price + 'Price'"
        class="full-width mb-3"
        type="number"
        min="0.01"
        step="0.01"
        :label="$t('admin.domains.' + price + 'Price')"
        :error="!!$page.props.errors['prices.' + price]"
        :error-messages="$page.props.errors['prices.' + price]"
      >
        <template #prependInner>
          $
        </template>
      </va-input>
    </settings-section>
    <settings-section icon="sell" :title="$t('admin.domains.customPrice')" :description="$t('admin.domains.overridePricingMessage')">
      <va-input v-model="form.standard_price"
        id="standardPrice"
        class="full-width"
        type="number"
        min="0"
        step="0.01"
        :label="$t('admin.domains.standardPrice')"
        :error="$page.props.errors.standard_price"
        :error-messages="$page.props.errors.standard_price"
      >
        <template #prependInner>
          $
        </template>
      </va-input>
    </settings-section>
    <settings-section icon="how_to_reg" :title="$t('admin.domains.registrationAllowed')">
      <va-switch v-model="form.registration_allowed"
        id="registrationAllowed"
        :label="$t('admin.domains.registrationAllowed')"
        :error="$page.props.errors.registration_allowed"
        :error-messages="$page.props.errors.registration_allowed"
      />
    </settings-section>
    <settings-footer>
      <va-button type="submit" id="submit" :loading="form.processing" :disabled="form.processing">{{ $t('common.update') }}</va-button>
    </settings-footer>
  </form>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, () => h(DomainsLayout, () => page)),
  props: {
    tld: Object,
    errors: Object
  },
  data () {
    return {
      registrars: [
        { value: 'namecheap', text: 'Namecheap' },
        { value: 'spaceship', text: 'Spaceship' }
      ],
      form: useForm({
        standard_price: this.tld.standard_price,
        registration_allowed: this.tld.registration_allowed,
        registrar: this.tld.registrar,
        prices: { ...this.tld.prices }
      })
    }
  }
}
</script>

<style>
</style>
