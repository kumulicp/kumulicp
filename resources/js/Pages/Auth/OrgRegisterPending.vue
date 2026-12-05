<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('auth.orgRegisterPendingTitle') }} - Control Panel</title>
  </Head>
  <auth-card
    icon="mark_email_unread"
    color="success"
    :title="$t('auth.orgRegisterPendingHeading')"
    :subtitle="$t('auth.orgRegisterPendingLine1', { org: organization.name })"
  >
    <p class="auth-card__muted mb-5">
      {{ $t('auth.orgRegisterPendingLine2') }}
    </p>
    <va-button
      preset="secondary"
      class="full-width"
      :href="'/public/org/' + organization.slug + '/register'"
    >
      {{ $t('auth.orgRegisterPendingTryAgain') }}
    </va-button>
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
