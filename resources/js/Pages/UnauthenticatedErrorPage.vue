<script setup>
import BlankLayout from '@/layouts/BlankLayout.vue'
import AuthCard from '@/components/AuthCard.vue'
import { Head } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ title }} - Control Panel</title>
  </Head>
  <auth-card :icon="look.icon" :color="look.color" :title="title" :subtitle="message && status !== 500 ? message : description">
    <va-button size="large" class="full-width" href="/">
      {{ $t('errors.goHome') }}
    </va-button>
  </auth-card>
</template>

<script>
export default {
  layout: (h, page) => h(BlankLayout, [page]),
  props: {
    status: Number,
    message: String
  },
  computed: {
    look () {
      return {
        503: { icon: 'construction', color: 'warning' },
        500: { icon: 'error_outline', color: 'danger' },
        404: { icon: 'travel_explore', color: 'primary' },
        403: { icon: 'block', color: 'danger' }
      }[this.status] || { icon: 'error_outline', color: 'danger' }
    },
    title () {
      return {
        503: this.$t('errors.503title'),
        500: this.$t('errors.500title'),
        404: this.$t('errors.404title'),
        403: this.$t('errors.403title')
      }[this.status]
    },
    description () {
      return {
        503: this.$t('errors.503description'),
        500: this.$t('errors.500description'),
        404: this.$t('errors.404description'),
        403: this.$t('errors.403description')
      }[this.status]
    }
  }
}
</script>
