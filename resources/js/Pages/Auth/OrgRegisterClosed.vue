<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import OrgRegisterCard from '@/components/OrgRegisterCard.vue'
import { Head } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('auth.orgRegisterClosedTitle') }} - Control Panel</title>
  </Head>
  <org-register-card
    icon="lock"
    color="warning"
    :title="$t('auth.orgRegisterClosedHeading', { org: organization.name })"
    :subtitle="$t('auth.orgRegisterClosedLine1')"
  >
    <p class="org-register__muted mb-0">
      {{ $t('auth.orgRegisterClosedLine2') }}
    </p>
  </org-register-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    organization: Object,
  },
}
</script>
