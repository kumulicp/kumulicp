<script setup lang="ts">
import BlankLayout from '@/layouts/BlankLayout.vue'
import OrgRegisterCard from '@/components/OrgRegisterCard.vue'
import { Head, useForm } from '@inertiajs/vue3'

const showGenericLogo = (event: Event) => {
  const image = event.target as HTMLImageElement
  if (!image.src.endsWith('/images/generic.png')) {
    image.src = '/images/generic.png'
  }
}
</script>

<template>
  <Head>
    <title>{{ $t('auth.orgUserRegisterTitle', { org: organization.name }) }} - Control Panel</title>
  </Head>
  <org-register-card
    :icon="fullMessage ? 'group_off' : 'group_add'"
    :color="fullMessage ? 'warning' : 'primary'"
    :title="$t('auth.orgUserRegisterHeading', { org: organization.name })"
    :subtitle="fullMessage ? '' : $t('auth.orgUserRegisterSubheading')"
  >
    <va-alert v-if="fullMessage" color="warning" border="left">{{ fullMessage }}</va-alert>

    <form v-else @submit.prevent="submit">
      <div v-if="apps.length > 0" class="register-apps">
        <p class="register-apps__label">{{ $t('auth.orgUserRegisterApps') }}</p>
        <ul class="register-apps__list">
          <li v-for="app in apps" :key="app.name" class="register-apps__item">
            <img
              :src="'/images/' + app.slug + '.png'"
              :alt="app.name"
              class="register-apps__logo"
              @error="showGenericLogo"
            />
            <div class="register-apps__text">
              <span class="register-apps__name">{{ app.name }}</span>
              <span v-if="app.description" class="register-apps__description">{{ app.description }}</span>
            </div>
          </li>
        </ul>
      </div>

      <va-input
        v-model="form.email"
        id="email"
        class="full-width mb-4"
        type="email"
        :label="$t('auth.email')"
        immediateValidation
        :error="$page.props.errors.email"
        :error-messages="$page.props.errors.email"
        autofocus
      />

      <div v-if="captchaProvider === 'turnstile'" class="cf-turnstile mb-4" :data-sitekey="captchaSiteKey" data-callback="captchaWidgetCallback" data-expired-callback="captchaWidgetExpired"></div>
      <div v-else-if="captchaProvider === 'hcaptcha'" class="h-captcha mb-4" :data-sitekey="captchaSiteKey" data-callback="captchaWidgetCallback" data-expired-callback="captchaWidgetExpired"></div>

      <va-button
        type="submit"
        id="submit"
        size="large"
        class="full-width"
        :disabled="form.processing || !!(captchaProvider && !form.captcha_token)"
        :loading="form.processing"
      >
        {{ $t('auth.orgUserRegisterContinue') }}
      </va-button>
    </form>
  </org-register-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    organization: Object,
    errors: Object,
    fullMessage: String,
    apps: {
      type: Array,
      default: () => [],
    },
    captchaProvider: String,
    captchaSiteKey: String,
  },
  data () {
    return {
      form: useForm({
        email: '',
        captcha_token: '',
      }),
    }
  },
  methods: {
    submit () {
      this.form.post('/public/org/' + this.organization.slug + '/register', {
        // A token works once, whatever the answer was: a mistyped address needs a fresh one
        onFinish: () => this.resetCaptcha(),
      })
    },
    resetCaptcha () {
      if (!this.captchaProvider) {
        return
      }
      this.form.captcha_token = ''
      const w = window as any
      const widget = this.captchaProvider === 'turnstile' ? w.turnstile : w.hcaptcha
      widget?.reset()
    },
  },
  mounted () {
    // Nothing to protect when there is no form to send
    if (this.captchaProvider && !this.fullMessage) {
      const w = window as any
      w.captchaWidgetCallback = (token: string) => {
        this.form.captcha_token = token
      }
      // The provider calls this when an unused token runs out
      w.captchaWidgetExpired = () => {
        this.form.captcha_token = ''
      }
      const script = document.createElement('script')
      script.src = this.captchaProvider === 'turnstile'
        ? 'https://challenges.cloudflare.com/turnstile/v0/api.js'
        : 'https://js.hcaptcha.com/1/api.js'
      script.async = true
      script.defer = true
      document.head.appendChild(script)
    }
  },
}
</script>

<style lang="scss">
  .register-apps {
    margin-bottom: 1.5rem;

    &__label {
      margin-bottom: 0.5rem;
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      color: var(--va-text-secondary);
    }

    &__list {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
      margin: 0;
      padding: 0;
      list-style: none;
    }

    &__item {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      padding: 0.75rem;
      border: 1px solid var(--va-background-border);
      border-radius: 0.75rem;
      background: var(--va-background-secondary);
    }

    &__logo {
      flex-shrink: 0;
      width: 2.5rem;
      height: 2.5rem;
      padding: 0.25rem;
      border-radius: 0.5rem;
      background: var(--va-background-element);
      object-fit: contain;
    }

    &__text {
      display: flex;
      flex-direction: column;
      min-width: 0;
    }

    &__name {
      font-weight: 600;
      color: var(--va-text-primary);
    }

    &__description {
      font-size: 0.875rem;
      color: var(--va-text-secondary);
    }
  }
</style>
