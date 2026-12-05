<script setup lang="ts">
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header :title="$t('tickets.admin.supportDesk')" icon="support_agent" />
    <va-card-content>
      <va-tabs :model-value="current" hide-slider>
        <template #tabs>
          <Link v-for="tab in tabs" :key="tab.url" :href="tab.url"><va-tab :name="tab.url">{{ tab.title }}</va-tab></Link>
        </template>
      </va-tabs>
      <va-separator class="mb-4" />
      <slot></slot>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
// The pages of the support desk that staff work in, one tab each. An integration's own pages sit under
// Integrations.
export default {
  computed: {
    tabs () {
      const base = '/admin/support'

      return [
        { title: this.$t('tickets.admin.title'), url: base + '/tickets' },
        { title: this.$t('tickets.reports.title'), url: base + '/reports' },
        { title: this.$t('tickets.canned.title'), url: base + '/canned' },
        { title: this.$t('tickets.admin.settingsTab'), url: base + '/settings' },
        { title: this.$t('tickets.integrations.title'), url: base + '/integrations' }
      ]
    },
    current () {
      const path = (this.$page.url ?? window.location.pathname).split('?')[0]

      return this.tabs.find(tab => path === tab.url || path.startsWith(tab.url + '/'))?.url
    }
  }
}
</script>
