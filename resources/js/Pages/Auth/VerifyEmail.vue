<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head, useForm } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('auth.verifyEmailTitle') }} - Control Panel</title>
  </Head>
  <auth-card icon="mark_email_unread" color="warning" :title="$t('auth.verifyEmailHeading', { name: user.name })" :subtitle="$t('auth.emailNotVerified')">
    <va-alert v-if="resent" color="success" class="w-full mb-4">
      <template #icon>
        <va-icon name="mark_email_read" />
      </template>
      {{ $t('auth.verificationEmailSent') }}
    </va-alert>
    <va-button size="large" class="full-width" :loading="form.processing" @click="form.post('/email/resend')">
      {{ $t('auth.resendEmail') }}
    </va-button>
  </auth-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    user: Object,
    resent: Object,
    verified: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({})
    }
  }
}
</script>
