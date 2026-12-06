<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('auth.setPasswordExpiredTitle') }} - Control Panel</title>
  </Head>
  <auth-card icon="timer_off" color="warning" :title="$t('auth.setPasswordExpiredHeading')" :subtitle="$t('auth.setPasswordExpiredLine1')">
    <p class="auth-card__muted mb-5">{{ $t('auth.setPasswordExpiredLine2') }}</p>
    <va-button size="large" class="full-width" :href="resetUrl">
      {{ $t('auth.setPasswordExpiredAction') }}
    </va-button>
  </auth-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    resetUrl: String,
  },
}
</script>
