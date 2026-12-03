<script setup lang="ts">
import BlankLayout from '@/layouts/BlankLayout.vue'
import OrgRegisterCard from '@/components/OrgRegisterCard.vue'
import { Head, useForm } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('auth.orgRegisterCompleteTitle', { org: organization.name }) }} - Control Panel</title>
  </Head>
  <org-register-card
    :icon="fullMessage ? 'group_off' : 'how_to_reg'"
    :color="fullMessage ? 'warning' : 'primary'"
    :title="$t('auth.orgRegisterCompleteHeading', { org: organization.name })"
  >
    <va-alert v-if="fullMessage" color="warning" border="left">{{ fullMessage }}</va-alert>
    <form v-else @submit.prevent="form.post('/public/org/' + organization.slug + '/register/verify/' + token)">
      <va-alert v-if="$page.props.errors.limit || $page.props.errors.registration" color="danger" class="mb-3">
        {{ $page.props.errors.limit || $page.props.errors.registration }}
      </va-alert>

      <va-input
        :model-value="email"
        id="email"
        class="mb-3"
        type="email"
        :label="$t('auth.email')"
        readonly
        disabled
      />

      <va-input
        v-model="form.username"
        id="username"
        class="mb-3"
        :label="$t('auth.username')"
        immediateValidation
        :error="$page.props.errors.username"
        :error-messages="$page.props.errors.username"
        autofocus
      />

      <va-input
        v-model="form.first_name"
        id="first_name"
        class="mb-3"
        :label="$t('user.firstName')"
        immediateValidation
        :error="$page.props.errors.first_name"
        :error-messages="$page.props.errors.first_name"
      />

      <va-input
        v-model="form.last_name"
        id="last_name"
        class="mb-3"
        :label="$t('user.lastName')"
        immediateValidation
        :error="$page.props.errors.last_name"
        :error-messages="$page.props.errors.last_name"
      />

      <va-input
        v-model="form.phone_number"
        id="phone_number"
        class="mb-3"
        :label="$t('user.phoneNumber')"
        :error="$page.props.errors.phone_number"
        :error-messages="$page.props.errors.phone_number"
      />

      <va-button
        type="submit"
        id="submit"
        size="large"
        class="full-width mt-2"
        :disabled="form.processing"
        :loading="form.processing"
      >
        {{ $t('auth.orgRegisterCompleteSubmit') }}
      </va-button>
    </form>
  </org-register-card>
</template>

<script lang="ts">
export default {
  layout: (h: any, page: any) => h(BlankLayout, [page]),
  props: {
    organization: Object,
    fullMessage: String,
    token: String,
    email: String,
    errors: Object,
  },
  data () {
    return {
      form: useForm({
        username: '',
        first_name: '',
        last_name: '',
        phone_number: '',
      }),
    }
  },
}
</script>

<style>
  .va-input {
    width: 100%;
  }
</style>
