<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('auth.resetPassword') }} - Control Panel</title>
  </Head>
  <auth-card icon="password" :title="$t('auth.resetPassword')" :subtitle="$t('auth.resetPasswordSubheading')">
    <form @submit.prevent="form.post('/password/reset', {
          onFinish: () => form.reset('password', 'password_confirmation'),
          onSuccess: () => email_sent = true,
      })">
      <va-input
        v-model="form.email"
        class="full-width mb-4"
        type="email"
        :label="$t('auth.email')"
        immediateValidation
        :error="$page.props.errors.email"
        :error-messages="$page.props.errors.email"
      />

      <va-input
        v-model="form.password"
        class="full-width mb-4"
        type="password"
        :label="$t('auth.password')"
        immediateValidation
        :error="$page.props.errors.password"
        :error-messages="$page.props.errors.password"
        autofocus
      />

      <va-input
        v-model="form.password_confirmation"
        class="full-width mb-5"
        type="password"
        :label="$t('auth.confirmPassword')"
        immediateValidation
        :error="$page.props.errors.password_confirmation"
        :error-messages="$page.props.errors.password_confirmation"
      />

      <va-button type="submit" size="large" class="full-width" :loading="form.processing">
        {{ $t('auth.resetPassword') }}
      </va-button>
    </form>

    <template #footer>
      <Link href="/login" class="va-link">{{ $t('auth.backToLogin') }}</Link>
    </template>
  </auth-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    token: Object,
    email: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({
        token: this.token,
        email: this.email,
        password: '',
        password_confirmation: ''
      })
    }
  }
}
</script>
