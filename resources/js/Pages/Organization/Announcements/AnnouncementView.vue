<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'

</script>
<template>
  <Head>
    <title>{{ $t('organization.announcement.pageTitle', { title: announcement.title }) }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="announcement.title" :subtitle="announcement.date" icon="campaign" />
    <va-card-content>
      <div id="announcement" class="announcement-body" v-html="announcement.content"></div>
    </va-card-content>
  </va-card>
</template>

<script>
export default {
  layout: (h, page) => {
    return h(AppLayout, () => page)
  },
  props: {
    announcement: Object
  }
}
</script>

<style>
  .announcement-body {
    max-width: 48rem;
    overflow-x: auto;
    overflow-y: hidden;
    line-height: 1.6;
  }

  #announcement ol,
  #announcement li,
  #announcement ul {
    all: revert
  }

</style>
