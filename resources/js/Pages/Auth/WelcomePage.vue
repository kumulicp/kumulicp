<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import KumuliLogo from '@/components/icons/KumuliLogo.png'
import { Head, Link } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('auth.welcomeTitle') }} - Control Panel</title>
  </Head>
  <auth-card icon="celebration" color="success" wide :title="$t('auth.welcomeUser', { name: user.name })" :subtitle="$t('auth.passwordUpdated')">
    <p class="auth-card__muted mb-3">{{ $t('auth.oneStopShop') }}</p>
    <p class="auth-card__muted mb-5">
      <template v-if="user.apps.length === 1">{{ $t('auth.accessGivenSingle') }}</template>
      <template v-else-if="user.apps.length > 1">{{ $t('auth.accessGivenMultiple') }}</template>
    </p>

    <ul v-if="user.can.admin" class="auth-card__list mb-5">
      <li class="auth-card__row">
        <img :src="KumuliLogo" alt="" class="auth-card__row-icon" />
        <div class="auth-card__row-text">
          <div class="auth-card__row-title">{{ $t('auth.controlPanelLabel') }}</div>
          <div class="auth-card__row-sub">{{ $t('auth.controlPanelDescription') }}</div>
        </div>
        <Link href="/" class="va-link shrink-0">{{ $t('auth.login') }}</Link>
      </li>
    </ul>

    <div class="auth-card__section">{{ $t('auth.yourApps') }}</div>
    <ul v-if="user.apps.length > 0" class="auth-card__list">
      <li v-for="(app, index) in user.apps" :key="index" class="auth-card__row">
        <img :src="'/images/' + app.slug + '.png'" alt="" class="auth-card__row-icon" />
        <div class="auth-card__row-text">
          <div class="auth-card__row-title">{{ app.name }}</div>
          <div class="auth-card__row-sub">{{ app.description }}</div>
        </div>
        <a :href="app.address" target="_blank" class="va-link shrink-0">{{ $t('auth.login') }}</a>
      </li>
    </ul>
    <p v-else class="auth-card__muted mb-0">{{ $t('auth.noAppsAccess') }}</p>
  </auth-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    user: Object,
    errors: Object
  }
}
</script>
