<script setup lang="ts">
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useInputMask, createRegexMask } from 'vuestic-ui'


const contactPhoneNumber = ref()
useInputMask(createRegexMask(/(\+\d \(\d{3}\)|\d{3}) (\d){3}-(\d){4}/), contactPhoneNumber)
</script>
<template>
  <Head>
    <title>{{ $t('auth.signupTitle') }} - Control Panel</title>
  </Head>
  <auth-card v-if="can.register" icon="person_add" wide :title="$t('auth.signupHeading')" :subtitle="$t('auth.signupSubheading')">
    <form @submit.prevent="form.post('/register')">
      <div class="auth-card__section">{{ $t('auth.userInfo') }}</div>
      <va-input
        v-model="form.username"
        id="username"
        class="full-width mb-4"
        :label="$t('auth.username')"
        immediateValidation
        :error="$page.props.errors.username"
        :error-messages="$page.props.errors.username"
        autofocus
      />

      <va-input
        v-model="form.contact_email"
        id="contactEmail"
        class="full-width mb-4"
        type="email"
        :label="$t('auth.email')"
        immediateValidation
        :error="$page.props.errors.contact_email"
        :error-messages="$page.props.errors.contact_email"
      />

      <div class="grid gap-x-4 sm:grid-cols-2">
        <va-input
          v-model="form.password"
          id="password"
          class="full-width mb-4"
          type="password"
          :label="$t('auth.password')"
          immediateValidation
          :error="$page.props.errors.password"
          :error-messages="$page.props.errors.password"
        />

        <va-input
          v-model="form.password_confirmation"
          id="passwordConfirmation"
          class="full-width mb-4"
          type="password"
          :label="$t('auth.confirmPassword')"
          immediateValidation
          :error="$page.props.errors.password_confirmation"
          :error-messages="$page.props.errors.password_confirmation"
        />
      </div>

      <div class="auth-card__section">{{ $t('user.contact') }}</div>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <va-input
          v-model="form.contact_first_name"
          id="contactFirstName"
          class="full-width mb-4"
          :label="$t('user.firstName')"
          immediateValidation
          :error="$page.props.errors.contact_first_name"
          :error-messages="$page.props.errors.contact_first_name"
        />

        <va-input
          v-model="form.contact_last_name"
          id="contactLastName"
          class="full-width mb-4"
          :label="$t('user.lastName')"
          immediateValidation
          :error="$page.props.errors.contact_last_name"
          :error-messages="$page.props.errors.contact_last_name"
        />
      </div>

      <va-input
        v-model="form.contact_phone_number"
        id="contactPhoneNumber"
        ref="contactPhoneNumber"
        class="full-width mb-4"
        :label="$t('user.phoneNumber')"
        immediateValidation
        :error="$page.props.errors.contact_phone_number"
        :error-messages="$page.props.errors.contact_phone_number"
      />

      <div class="auth-card__section">{{ $t('auth.accountSection') }}</div>
      <va-select
        v-model="form.type"
        :options="org_types"
        id="type"
        class="full-width mb-4"
        text-by="name"
        value-by="value"
        immediateValidation
        :label="$t('auth.orgType')"
        :error="$page.props.errors.type"
        :error-messages="$page.props.errors.type"
      />

      <va-input
        v-model="form.name"
        v-if="form.type && form.type !== 'none'"
        id="name"
        class="full-width mb-4"
        :label="$t('auth.orgName')"
        immediateValidation
        :error="$page.props.errors.name"
        :error-messages="$page.props.errors.name"
      />

      <va-input
        v-model="form.subdomain"
        id="subdomain"
        maxlength="30"
        class="full-width mb-4"
        :label="$t('auth.subdomainName')"
        immediateValidation
        :error="$page.props.errors.subdomain"
        :error-messages="$page.props.errors.subdomain"
        :messages="$t('auth.subdomainMessage', { domain: orgURL })"
      >
        <template #appendInner>
          <span class="auth-card__muted">.{{ base_domain }}</span>
        </template>
      </va-input>

      <div id="termsOfUse" class="auth-card__options auth-card__options--start mt-2 mb-5">
        <va-checkbox
          v-model="form.terms_of_use"
          class="mb-0"
          immediateValidation
          :aria-label="$t('auth.terms')"
          :error="$page.props.errors.terms_of_use"
          :error-messages="$page.props.errors.terms_of_use"
        />
        <span>
          {{ $t('auth.agree') }}
          <a :href="terms_url" target="_blank" class="va-link">{{ $t('auth.terms') }}</a>
        </span>
      </div>

      <va-button type="submit"
        id="submit"
        size="large"
        class="full-width"
        :loading="form.processing"
      >
        {{ $t('auth.register') }}
      </va-button>
    </form>

    <template #footer>
      {{ $t('auth.haveAccount') }}
      <Link id="login" href="/login" class="va-link">{{ $t('auth.login') }}</Link>
    </template>
  </auth-card>
  <auth-card v-else icon="engineering" color="warning" :title="$t('auth.registrationError1')" :subtitle="$t('auth.registrationError2')">
    <va-button preset="secondary" class="full-width" href="/login">{{ $t('auth.backToLogin') }}</va-button>
  </auth-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    terms_url: Object,
    org_types: Object,
    base_domain: Object,
    can: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({
        username: '',
        contact_email: '',
        password: '',
        password_confirmation: '',
        contact_first_name: '',
        contact_last_name: '',
        contact_phone_number: '',
        type: '',
        name: '',
        email: '',
        phone_number: '',
        subdomain: '',
        description: '',
        street: '',
        zipcode: '',
        city: '',
        state: '',
        country: 'US',
        terms_of_use: false
      })
    }
  },
  computed: {
    orgURL () {
      let subdomain = '___'
      if (this.form.subdomain) {
        subdomain = this.form.subdomain
      }

      return subdomain + '.' + this.base_domain
    }
  }
}
</script>

