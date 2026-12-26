<script setup lang="ts">
import { activeTab } from '@/composables/activeTab'
import SharedAppLayout from '../../SharedApps/SharedAppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SharedAppTabs from '@/components/SharedAppTabs.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <SharedAppLayout>
    <va-card class="mb-4">
      <!-- A shared app's pages share one set of tabs, and its own page says what it is -->
      <settings-header
        v-if="!$page.props.shared_app"
        :title="$page.props.app.label || $page.props.app.name"
        :image="$page.props.app.slug ? '/images/' + $page.props.app.slug + '.png' : ''"
        icon="apps"
      >
        <template #subtitle>
          <span>{{ subtitle }}</span>
          <status-chip v-if="$page.props.app.status" id="appStatus" :status="$page.props.app.status" />
        </template>
      </settings-header>
      <va-card-content>
        <div v-if="$page.props.shared_app" class="mb-4">
          <SharedAppTabs />
        </div>
        <template v-else>
          <va-tabs :model-value="value" hide-slider>
            <template #tabs>
              <Link v-for="(tab, index) in tabs" :key="index" :href="tab.url"><va-tab :key="tab.title" :name="tab.url">{{ tab.title }}</va-tab></Link>
            </template>
          </va-tabs>
          <va-separator class="mb-4" />
        </template>
        <slot></slot>
      </va-card-content>
    </va-card>
  </SharedAppLayout>
</template>

<script lang="ts">

export default {
  computed: {
    tabs () {
      const organization = this.$page.props.organization
      const app = this.$page.props.app
      const basePath = '/admin/organizations/' + organization.id + '/apps/' + app.id

      // A shared app has its own tabs, between all its pages (see SharedAppTabs)
      const tabs = [
        {
          title: this.$t('common.view'),
          url: basePath
        },
        {
          title: this.$t('common.edit'),
          url: basePath + '/edit'
        },
        {
          title: this.$t('admin.apps.helmValues'),
          url: basePath + '/helm-values'
        },
        {
          title: this.$t('admin.apps.moveTab'),
          url: basePath + '/move'
        },
        ...(this.$page.props.flags.appBackups
          ? [{
              title: this.$t('admin.backups.backups'),
              url: basePath + '/backups'
            }]
          : [])
      ]

      return tabs
    },
    value () {
      return (activeTab(this.tabs, this.$page.url) ?? this.tabs[0]).url
    },
    // Which app it is, when it has a name of its own, and whose
    subtitle () {
      const app = this.$page.props.app
      const parts = [this.$page.props.organization.name]
      if (app.label && app.label !== app.name) {
        parts.unshift(app.name)
      }

      return parts.join(' · ')
    }
  }
}
</script>

