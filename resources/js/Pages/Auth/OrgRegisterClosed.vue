<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('auth.orgRegisterClosedTitle') }} - Control Panel</title>
  </Head>
  <auth-card
    icon="lock"
    color="warning"
    :title="$t('auth.orgRegisterClosedHeading', { org: organization.name })"
    :subtitle="$t('auth.orgRegisterClosedLine1')"
  >
    <p class="auth-card__muted mb-0">
      {{ $t('auth.orgRegisterClosedLine2') }}
    </p>
  </auth-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    organization: Object,
  },
}
</script>
