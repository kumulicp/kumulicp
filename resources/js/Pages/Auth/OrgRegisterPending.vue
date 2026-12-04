<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import OrgRegisterCard from '@/components/OrgRegisterCard.vue'
import { Head, useForm } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('auth.orgRegisterPendingTitle') }} - Control Panel</title>
  </Head>
  <org-register-card
    icon="mark_email_unread"
    color="success"
    :title="$t('auth.orgRegisterPendingHeading')"
    :subtitle="$t('auth.orgRegisterPendingLine1', { org: organization.name })"
  >
    <p v-if="email" class="org-register__muted mb-3">
      {{ $t('auth.orgRegisterPendingSentTo', { email }) }}
    </p>
    <p class="org-register__muted mb-5">
      {{ $t('auth.orgRegisterPendingLine2', { time: lifetime }) }}
    </p>
    <va-alert v-if="$page.props.errors.email" color="danger" class="mb-3">
      {{ $page.props.errors.email }}
    </va-alert>
    <va-button
      v-if="email"
      class="full-width mb-3"
      :disabled="remaining > 0 || form.processing"
      @click="resend"
    >
      {{ remaining > 0 ? $t('auth.orgRegisterPendingResendIn', { seconds: remaining }) : $t('auth.orgRegisterPendingResend') }}
    </va-button>
    <va-button
      preset="secondary"
      class="full-width"
      :href="'/public/org/' + organization.slug + '/register'"
    >
      {{ $t('auth.orgRegisterPendingTryAgain') }}
    </va-button>
  </org-register-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    organization: Object,
    email: String,
    lifetime: String,
    // Seconds before the email can be sent again, as the server counts them
    cooldown: {
      type: Number,
      default: 0,
    },
  },
  data () {
    return {
      remaining: this.cooldown,
      timer: null,
      form: useForm({}),
    }
  },
  watch: {
    // Sending it again visits this page again, with the cooldown starting over
    cooldown (seconds) {
      this.remaining = seconds
    },
  },
  mounted () {
    this.timer = setInterval(() => {
      if (this.remaining > 0) {
        this.remaining -= 1
      }
    }, 1000)
  },
  beforeUnmount () {
    clearInterval(this.timer)
  },
  methods: {
    resend () {
      this.form.post('/public/org/' + this.organization.slug + '/register/resend', {
        // The prop can be the same number as before, which the watcher would not see as a change
        onSuccess: () => {
          this.remaining = this.cooldown
        },
      })
    },
  },
}
</script>
