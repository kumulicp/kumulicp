<script setup lang="ts">
import { activeTab } from '@/composables/activeTab'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-card class="mb-4">
    <settings-header
      :title="$page.props.app.name"
      :subtitle="$page.props.app.category ?? ''"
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
    tabs () {
      const app = this.$page.props.app
      const basePath = '/admin/apps/' + app.slug

      return [
        { title: this.$t('common.view'), url: basePath },
        { title: this.$t('common.edit'), url: basePath + '/edit' },
        { title: this.$t('admin.charts.charts'), url: basePath + '/charts' },
        { title: this.$t('admin.versions.versions'), url: basePath + '/versions' },
        { title: this.$t('admin.plans.plan'), url: basePath + '/plans' },
        { title: this.$t('admin.roles.roles'), url: basePath + '/roles' }
      ]
    },
    value () {
      return (activeTab(this.tabs, this.$page.url) ?? this.tabs[0]).title
    }
  }
}
</script>

<style lang="scss"></style>
