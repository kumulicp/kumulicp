<script setup lang="ts">
import BlankLayout from '@/layouts/BlankLayout.vue'
import OrgRegisterCard from '@/components/OrgRegisterCard.vue'
import { Head, useForm } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('auth.orgRegisterExpiredTitle') }} - Control Panel</title>
  </Head>
  <org-register-card
    icon="schedule"
    color="warning"
    :title="$t('auth.orgRegisterExpiredHeading', { org: organization.name })"
    :subtitle="$t('auth.orgRegisterExpiredLine1')"
  >
    <form @submit.prevent="form.post('/public/org/' + organization.slug + '/register/verify/' + token + '/renew')">
      <p class="org-register__muted mb-5">
        {{ $t('auth.orgRegisterExpiredLine2', { email }) }}
      </p>

      <va-alert v-if="$page.props.errors.email" color="danger" class="mb-3">
        {{ $page.props.errors.email }}
      </va-alert>

      <va-button
        type="submit"
        id="submit"
        class="full-width"
        :disabled="form.processing"
      >
        {{ $t('auth.orgRegisterExpiredAction') }}
      </va-button>
    </form>
  </org-register-card>
</template>

<script lang="ts">
export default {
  layout: (h: any, page: any) => h(BlankLayout, [page]),
  props: {
    organization: Object,
    token: String,
    email: String,
    errors: Object,
  },
  data () {
    return {
      form: useForm({}),
    }
  },
}
</script>
