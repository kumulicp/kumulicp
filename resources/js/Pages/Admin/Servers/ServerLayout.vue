<script setup lang="ts">
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header :title="server.name" :subtitle="server.type ?? ''" icon="dns" />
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
    const server = this.$page.props.server
    const pathname = (new URL(window.location.href)).pathname
    const basePath = '/admin/server/servers/' + server.id
    const tabs = [
      {
        title: this.$t('admin.servers.edit'),
        url: basePath
      },
      {
        title: this.$t('admin.servers.helmChartValues'),
        url: basePath + '/chart'
      }
    ]

    let value = this.$t('admin.servers.edit')
    Object.values(tabs).forEach((tab) => {
      if (tab.url === pathname) {
        value = tab.title
      }
    })

    return {
      server,
      tabs,
      value
    }
  }
}
</script>

<style lang="scss"></style>
