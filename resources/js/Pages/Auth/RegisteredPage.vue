<script setup lang="ts">
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('auth.registeredTitle') }} - Control Panel</title>
  </Head>
  <auth-card icon="mark_email_unread" color="success" :title="$t('auth.registeredTitle')" :subtitle="$t('auth.registeredCongrats')">
    <p class="auth-card__muted mb-0">{{ $t('auth.registeredVerifyEmail') }}</p>
  </auth-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(BlankLayout, [page])
}
</script>
