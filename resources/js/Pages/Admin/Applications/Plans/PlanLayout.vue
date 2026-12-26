<script setup lang="ts">
import { activeTab } from '@/composables/activeTab'
import SharedAppLayout from '../../SharedApps/SharedAppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SharedAppTabs from '@/components/SharedAppTabs.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <SharedAppLayout>
  <div class="plan">
    <div class="row">
      <div class="flex xs12 lg12">
        <va-card class="mb-4">
          <settings-header
            v-if="!$page.props.shared_app"
            :title="$page.props.plan.name || $page.props.app.name"
            :subtitle="$page.props.app.name"
            :image="'/images/' + $page.props.app.slug + '.png'"
          />
          <va-card-content>
            <SharedAppTabs v-if="$page.props.shared_app" />
            <template v-else>
              <va-tabs :model-value="value" hide-slider>
                <template #tabs>
                  <Link v-for="(tab, index) in tabs" :href="tab.url" :key="index"><va-tab :key="tab.title" :name="tab.title">{{ tab.title }}</va-tab></Link>
                </template>
              </va-tabs>
              <va-separator class="mb-4" />
            </template>
            <!-- Saving here changes the plan, not the app that is running from it -->
            <p v-if="$page.props.shared_app?.state === 'active'" id="planNote" class="va-text-secondary my-3">
              {{ $t('admin.sharedApps.planNote') }}
            </p>
            <slot></slot>
          </va-card-content>
        </va-card>
      </div>
    </div>
  </div>
  </SharedAppLayout>
</template>

<script lang="ts">

export default {
  computed: {
    tabs () {
      const app = this.$page.props.app
      const plan = this.$page.props.plan
      const basePath = '/admin/apps/' + app.slug + '/plans/' + plan.id
      const tabs = [
        {
          title: this.$t('common.view'),
          url: basePath
        },
        {
          title: this.$t('admin.plans.settings'),
          url: basePath + '/edit'
        }
      ]

      // Which of these a plan has is decided by the server: the subscription is for the plans
      // organizations subscribe to, so a single-organization install has none, and a shared app's hidden
      // plan only has them for an app with a registered profile, and a plan that
      // connects to a shared app has its features (unless the app is multisite),
      // configurations and secrets set on that shared app instead.
      if (plan.tabs?.subscription) {
        tabs.push({
          title: this.$t('admin.plans.subscription'),
          url: basePath + '/subscription'
        })
      }
      if (plan.tabs?.features) {
        tabs.push({
          title: this.$t('admin.plans.features'),
          url: basePath + '/features'
        })
      }
      if (plan.tabs?.configurations) {
        tabs.push({
          title: this.$t('admin.plans.helmChartValues'),
          url: basePath + '/configurations'
        })
      }
      if (plan.tabs?.secrets) {
        tabs.push({
          title: this.$t('admin.plans.secrets'),
          url: basePath + '/secrets'
        })
      }
      if (plan.tabs?.history) {
        tabs.push({
          title: this.$t('admin.plans.history'),
          url: basePath + '/history'
        })
      }

      return tabs
    },
    value () {
      return (activeTab(this.tabs, this.$page.url) ?? this.tabs[0]).title
    }
  }
}
</script>

<style lang="scss"></style>
