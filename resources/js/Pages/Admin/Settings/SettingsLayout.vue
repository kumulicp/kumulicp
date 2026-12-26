<script setup lang="ts">
import { activeTab } from '@/composables/activeTab'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header :title="$t('settings.controlPanelSettings')" icon="settings" />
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
      const basePath = '/admin/settings'
      // Invoices and self-registration only exist for a hosting provider's customers
      const multi = !this.$page.props.tenancy.single
      const tabs = [
        {
          title: this.$t('settings.controlPanel'),
          url: basePath
        },
        ...(multi ? [{
          title: this.$t('settings.invoice'),
          url: basePath + '/invoice'
        }] : []),
        {
          title: this.$t('settings.ldap'),
          url: basePath + '/ldap'
        },
        {
          title: this.$t('settings.ssoProviders'),
          url: basePath + '/sso-providers'
        },
        {
          title: this.$t('settings.repoSecrets'),
          url: basePath + '/repo-secrets'
        },
        ...(multi ? [{
          title: this.$t('settings.selfRegistration'),
          url: basePath + '/registration'
        }] : []),
        {
          title: this.$t('settings.features'),
          url: basePath + '/features'
        },
        {
          title: this.$t('settings.securityTools'),
          url: basePath + '/security-tools'
        },
        {
          title: this.$t('settings.systemChecks'),
          url: basePath + '/system-checks'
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
