<script setup lang="ts">
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header
      :title="String($page.props.version.version ?? $page.props.app.name)"
      :subtitle="$page.props.app.name"
      :image="'/images/' + $page.props.app.slug + '.png'"
    />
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
    basePath () {
      const app = this.$page.props.app
      const version = this.$page.props.version
      return '/admin/apps/' + app.slug + '/versions/' +version.id
    },
    tabs () {
      return [
        {
          title: this.$t('common.edit'),
          url: this.basePath
        },
        {
          title: this.$t('admin.roles.roles'),
          url: this.basePath + '/roles'
        },
        {
          title: this.$t('admin.versions.images'),
          url: this.basePath + '/images'
        },
        {
          title: this.$t('admin.versionTests.tests'),
          url: this.basePath + '/tests'
        }
      ]
    },
    value () {
      // From Inertia's page, not window.location: the layout stays mounted between tabs, so this has to
      // follow the page as it changes
      const pathname = this.$page.url.split('?')[0]
      // A test run is a page under the tests tab
      const active = this.tabs.find((tab) => tab.url === pathname) || this.tabs.find((tab) => pathname.startsWith(tab.url + '/') && tab.url !== this.basePath)
      return active ? active.title : this.$t('common.edit')
    }
  }
}
</script>

<style lang="scss"></style>
