<script setup lang="ts">
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('auth.login') }} - Control Panel</title>
  </Head>
  <auth-card icon="login" :title="$t('auth.loginHeading')" :subtitle="$t('auth.loginSubheading')">
    <va-alert v-if="verified" color="success" class="w-full mb-4">
      <template #icon>
        <va-icon name="verified" />
      </template>
      {{ $t('auth.accountVerified') }}
    </va-alert>

    <form @submit.prevent="form.post('/login')">
      <va-input
        v-model="form.email"
        id="email"
        immediateValidation
        class="full-width mb-4"
        type="email"
        :label="$t('auth.email')"
        :error="$page.props.errors.email"
        :error-messages="$page.props.errors.email"
        autofocus
      />

      <va-input
        v-model="form.password"
        :label="$t('auth.password')"
        id="password"
        immediateValidation
        class="full-width mb-4"
        type="password"
        :error="$page.props.errors.password"
        :error-messages="$page.props.errors.password"
      />

      <div class="auth-card__options mb-5">
        <va-checkbox id="remember" v-model="form.remember" class="mb-0" :label="$t('auth.keepLoggedIn')" />
        <Link href="/password/reset" class="va-link">
          {{ $t('auth.forgotPassword') }}
        </Link>
      </div>

      <va-button id="submit" type="submit" size="large" class="full-width" :loading="form.processing">
        {{ $t('auth.login') }}
      </va-button>
    </form>

    <template v-if="sso_providers.length > 0">
      <div class="auth-card__divider">{{ $t('auth.otherMethods') }}</div>
      <div class="auth-card__stack">
        <va-button
          v-for="(provider, i) in sso_providers"
          :key="i"
          id="oauth_link"
          preset="secondary"
          border-color="backgroundBorder"
          class="full-width"
          :href="'/auth/' + provider.name"
        >
          {{ $t('auth.loginWith', { provider: provider.label }) }}
        </va-button>
      </div>
    </template>

    <template v-if="!$page.props.tenancy.single" #footer>
      {{ $t('auth.noAccount') }}
      <Link id="register" href="/register" class="va-link">{{ $t('auth.sign_up') }}</Link>
    </template>
  </auth-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    verified: Object,
    auth_methods: Object,
    sso_providers: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({
        email: '',
        password: '',
        remember: false
      })
    }
  }
}
</script>
