<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('setup.systemCheckFailed') }} - Control Panel</title>
  </Head>
  <auth-card icon="fact_check" color="danger" :title="$t('setup.systemCheckFailed')" :subtitle="$t('setup.systemCheckFailedHelp')">
    <ul class="auth-card__list">
      <li v-for="(result, name) in checks" :key="name" class="auth-card__row">
        <va-icon :name="result ? 'check_circle' : 'cancel'" :color="result ? 'success' : 'danger'" />
        <div class="auth-card__row-text auth-card__row-title">{{ name }}</div>
        <va-chip size="small" :color="result ? 'success' : 'danger'">
          {{ result ? $t('status.passed') : $t('status.failed') }}
        </va-chip>
      </li>
    </ul>
  </auth-card>
</template>
<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    checks: Object
  }
}
</script>
