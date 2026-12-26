<script setup lang="ts">
import { activeTab } from '@/composables/activeTab'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header :title="$t('admin.domains.domains')" icon="language" />
    <va-card-content>
      <va-tabs :model-value="value" hide-slider>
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
  computed: {
    tabs () {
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

      return tabs
    },
    value () {
      return (activeTab(this.tabs, this.$page.url) ?? this.tabs[0]).title
    }
  }
}
</script>

<style lang="scss"></style>
