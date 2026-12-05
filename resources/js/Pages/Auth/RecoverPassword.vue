<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('auth.recoverPassword') }} - Control Panel</title>
  </Head>
  <auth-card icon="lock_reset" :title="$t('auth.recoverPassword')" :subtitle="$t('auth.recoverPasswordSubheading')">
    <va-alert v-if="email_sent" color="success" class="w-full mb-4">
      <template #icon>
        <va-icon name="mark_email_read" />
      </template>
      {{ email_sent }}
    </va-alert>

    <form class="login" @submit.prevent="form.post('/password/email', {
          onSuccess: () => email_sent = emailSentMessage,
      })">
      <va-input
        v-model="form.email"
        class="full-width mb-5"
        type="email"
        :label="$t('auth.email')"
        immediateValidation
        :error="$page.props.errors.email"
        :error-messages="$page.props.errors.email"
        autofocus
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
    errors: Object
  },
  data () {
    return {
      email_sent: false,
      form: useForm({
        email: '',
        password: '',
        keep_logged_in: false
      })
    }
  },
  computed: {
    emailSentMessage () {
      return this.$t('auth.checkEmailForReset')
    }
  }
}
</script>
