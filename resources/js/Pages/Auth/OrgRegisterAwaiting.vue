<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('auth.orgRegisterAwaitingTitle') }} - Control Panel</title>
  </Head>
  <auth-card
    icon="hourglass_top"
    color="success"
    :title="$t('auth.orgRegisterAwaitingHeading')"
    :subtitle="$t('auth.orgRegisterAwaitingLine1', { org: organization.name })"
  >
    <p class="auth-card__muted">
      {{ $t('auth.orgRegisterAwaitingLine2', { days }) }}
    </p>
  </auth-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    organization: Object,
    // How long the administrators have to answer
    days: Number,
  },
}
</script>
