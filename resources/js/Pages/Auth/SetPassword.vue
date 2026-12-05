<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import PasswordChecker from '@/components/FormInputs/PasswordChecker.vue'
import { Head, useForm } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('auth.setPassword') }} - Control Panel</title>
  </Head>
  <auth-card icon="password" :title="$t('auth.setNewPasswordTitle')" :subtitle="$t('auth.changingPasswordFor', { email: user.email })">
    <p class="auth-card__muted mb-5">{{ $t('auth.notYourEmail') }}</p>
    <form @submit.prevent="form.post('/public/setpassword/'+code+'/save', {
          onFinish: () => form.reset('password', 'password_confirmation'),
      })">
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
        class="full-width mb-4"
        type="password"
        :label="$t('auth.confirmPassword')"
        immediateValidation
        :error="$page.props.errors.password_confirmation"
        :error-messages="$page.props.errors.password_confirmation"
      />
      <password-checker :password="form.password" :passwordConfirmation="form.password_confirmation" />
      <va-button type="submit" size="large" class="full-width mt-2" :loading="form.processing">{{ $t('auth.setPassword') }}</va-button>
    </form>
  </auth-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    user: Object,
    code: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({
        password: '',
        password_confirmation: ''
      })
    }
  }
}
</script>
