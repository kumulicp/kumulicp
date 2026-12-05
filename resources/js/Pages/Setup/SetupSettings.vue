<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('other.initialSetup') }} - Control Panel</title>
  </Head>
  <auth-card icon="rocket_launch" wide :title="$t('other.initialSetup')" :subtitle="$t('setup.initialSetupSubheading')">
    <form @submit.prevent="form.post('/install')">
      <template v-if="!tenancy.locked">
        <div class="auth-card__section">{{ $t('setup.installationType') }}</div>
        <va-radio
          v-model="form.tenancy_mode"
          :options="tenancy.options"
          value-by="value"
          text-by="label"
          vertical
          class="mb-2"
        />
        <p id="tenancy-description" class="va-text-secondary mb-4">{{ selectedTenancy?.description }}</p>
      </template>
      <va-input v-if="form.tenancy_mode === 'single'"
        id="organization-name"
        v-model="form.organization_name"
        :label="$t('setup.organizationName')"
        required-mark
        immediateValidation
        class="full-width mb-4"
        :error="$page.props.errors.organization_name"
        :error-messages="$page.props.errors.organization_name"
        />

      <div class="auth-card__section">{{ $t('user.login') }}</div>
      <va-input v-model="form.username"
        :label="$t('user.username')"
        required-mark
        immediateValidation
        class="full-width mb-4"
        :error="$page.props.errors.username"
        :error-messages="$page.props.errors.username"
        />
      <div class="grid gap-x-4 sm:grid-cols-2">
        <va-input v-model="form.password"
          :label="$t('user.password')"
          type="password"
          required-mark
          immediateValidation
          class="full-width mb-4"
          :error="$page.props.errors.password"
          :error-messages="$page.props.errors.password"
          />
        <va-input v-model="form.password_confirmation"
          :label="$t('user.confirmPassword')"
          type="password"
          required-mark
          immediateValidation
          class="full-width mb-4"
          :error="$page.props.errors.password_confirmation"
          :error-messages="$page.props.errors.password_confirmation"
          />
        <va-input v-model="form.contact_first_name"
          :label="$t('user.firstName')"
          required-mark
          immediateValidation
          class="full-width mb-4"
          :error="$page.props.errors.contact_first_name"
          :error-messages="$page.props.errors.contact_first_name"
          />
        <va-input v-model="form.contact_last_name"
          :label="$t('user.lastName')"
          required-mark
          immediateValidation
          class="full-width mb-4"
          :error="$page.props.errors.contact_last_name"
          :error-messages="$page.props.errors.contact_last_name"
          />
      </div>
      <va-input v-model="form.contact_email"
        :label="$t('user.email')"
        type="email"
        required-mark
        immediateValidation
        class="full-width mb-4"
        :error="$page.props.errors.contact_email"
        :error-messages="$page.props.errors.contact_email"
        />

      <div class="auth-card__section">{{ $t('other.other') }}</div>
      <va-input v-model="form.slug"
        :label="$t('organization.slug')"
        :messages="$t('setup.slugMessage')"
        required-mark
        immediateValidation
        class="full-width mb-5"
        :error="$page.props.errors.slug"
        :error-messages="$page.props.errors.slug"
        />
      <va-button type="submit" size="large" class="full-width" :loading="form.processing">{{ $t('organization.createFirstAccount') }}</va-button>
    </form>
  </auth-card>
</template>
<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    errors: Object,
    tenancy: Object
  },
  computed: {
    selectedTenancy () {
      return this.tenancy.options.find(option => option.value === this.form.tenancy_mode)
    }
  },
  data () {
    return {
      form: useForm({
        tenancy_mode: this.tenancy.mode,
        organization_name: '',
        username: '',
        password: '',
        password_confirmation: '',
        contact_first_name: '',
        contact_last_name: '',
        contact_email: '',
        contact_phone_number: '',
        name: '',
        slug: '',
        description: '',
        street: '',
        zipcode: '',
        city: '',
        state: '',
        country: 'US',
        base_domain: ''
      })
    }
  }
}
</script>
