<script setup lang="ts">
import { activeTab } from '@/composables/activeTab'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header :title="$page.props.user.name" :subtitle="$page.props.user.type ?? ''" icon="person" />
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
      const user = this.$page.props.user
      const basePath = '/users/' + user.id
      const tabs = [
        {
          title: this.$t('common.view'),
          url: basePath
        },
        {
          title: this.$t('organization.profile.profile'),
          url: basePath + '/edit'
        },
        {
          title: this.$t('organization.groups.groups'),
          url: basePath + '/groups'
        },
        {
          title: this.$t('organization.users.permissions'),
          url: basePath + '/permissions'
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
