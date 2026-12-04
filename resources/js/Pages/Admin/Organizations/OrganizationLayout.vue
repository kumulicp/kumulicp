<script setup lang="ts">
import SettingsHeader from '@/components/SettingsHeader.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header :title="$page.props.organization.name" icon="business">
      <template v-if="$page.props.organization.status" #subtitle>
        <status-chip id="organizationStatus" :status="$page.props.organization.status" />
      </template>
    </settings-header>
    <va-card-content>
      <!-- A single-organization install has no organization pages to move between -->
      <template v-if="!$page.props.tenancy.single">
        <va-tabs v-model="value" hide-slider>
          <template #tabs>
            <Link v-for="(tab, index) in tabs" :key="index" :href="tab.url"><va-tab :key="tab.title" :name="tab.title">{{ tab.title }}</va-tab></Link>
          </template>
        </va-tabs>
        <va-separator class="mb-4" />
      </template>
      <slot></slot>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">

export default {
  data () {
    const organization = this.$page.props.organization
    const pathname = (new URL(window.location.href)).pathname
    const basePath = '/admin/organizations/' + organization.id
    const tabs = [
      {
        title: this.$t('admin.organizations.details'),
        url: basePath
      },
      {
        title: this.$t('admin.apps.appsTitle'),
        url: basePath + '/apps'
      },
      {
        title: this.$t('admin.organizations.logs'),
        url: basePath + '/logs'
      },
      {
        title: this.$t('admin.tasks.tasks'),
        url: basePath + '/tasks'
      },
      ...(this.$page.props.flags.appBackups
        ? [{
            title: this.$t('admin.backups.backups'),
            url: basePath + '/backups'
          }]
        : []),
      {
        title: this.$t('admin.domains.domains'),
        url: basePath + '/domains'
      },
      {
        title: this.$t('admin.servers.servers'),
        url: basePath + '/servers'
      }
    ]

    let value = this.$t('admin.organizations.details')
    Object.values(tabs).forEach((tab) => {
      if (tab.url === pathname) {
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
