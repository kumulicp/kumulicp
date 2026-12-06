<script setup lang="ts">
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header :title="$t('admin.domains.domains')" icon="language" />
    <va-card-content>
      <va-tabs v-model="value" hide-slider>
        <template #tabs>
          <Link v-for="(tab, index) in tabs" :href="tab.url" :key="index"><va-tab :key="tab.title" :name="tab.title">{{ tab.title }}</va-tab></Link>
        </template>
      </va-tabs>
      <va-separator class="mb-4" />
      <slot></slot>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">

export default {
  data () {
    const pathname = (new URL(window.location.href)).pathname
    const basePath = '/admin/service/domains'
    const tabs = [
      {
        title: this.$t('admin.domains.domains'),
        url: basePath
      },
      {
        title: this.$t('admin.domains.tlds'),
        url: basePath + '/tlds'
      }
    ]

    let value = this.$t('admin.domains.domains')
    // A TLD's own page belongs to the TLDs tab; later tabs are more specific, so they win
    Object.values(tabs).forEach((tab) => {
      if (tab.url === pathname || pathname.startsWith(tab.url + '/')) {
        value = tab.title
      }
    })

    return {
      tabs,
      value
    }
  }
}
</script>

<style lang="scss"></style>
