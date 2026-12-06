<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'

</script>
<template>
  <Head>
    <title>{{ $t('auth.welcomeGreeting') }} - Control Panel</title>
  </Head>
  <va-card id="welcome" class="welcome mb-4">
    <va-card-content>
      <div class="welcome__content" v-html="page_content"></div>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    page_content: String
  },
  data () {
    return {
      value: 0,
      items: ['', '', '', '', '', ''],
      showModal: true,
      welcomeTitle: [
        'Subscription',
        'Apps',
        'Users',
        'Domains',
        'Emails'
      ]
    }
  }
}
</script>

<style lang="scss">
  #welcome ol,
  #welcome li,
  #welcome ul{
    all: revert
  }
</style>
