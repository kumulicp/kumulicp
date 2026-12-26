<script setup lang="ts">
import { activeTab } from '@/composables/activeTab'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.emailAccounts.emailAccounts') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('organization.emailAccounts.emailAccounts')"
      :subtitle="subtitle"
      icon="mail"
    />
    <va-card-content>
      <va-tabs :model-value="value" hide-slider>
        <template #tabs>
          <Link v-for="(tab, index) in tabs" :href="tab.url" :key="index"><va-tab :key="tab.title" :name="tab.title">{{ tab.title }}</va-tab></Link>
        </template>
      </va-tabs>
      <va-separator class="mb-4" />
      <slot />
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  computed: {
    tabs () {
      const tabs = [
        {
          title: this.$t('organization.emailAccounts.accounts'),
          url: '/settings/email/accounts'
        },
        {
          title: this.$t('organization.emailAccounts.forwarders'),
          url: '/settings/email/forwarders'
        }
      ]

      return tabs
    },
    value () {
      return (activeTab(this.tabs, this.$page.url) ?? this.tabs[0]).title
    },
    // How many there are of what the open tab lists, read from the page itself
    subtitle () {
      const props = this.$page.props
      if (props.accounts) {
        return this.$t('organization.emailAccounts.accountCount', props.accounts.length)
      }
      if (props.forwarders) {
        return this.$t('organization.emailAccounts.forwarderCount', props.forwarders.length)
      }

      return ''
    }
  }
}
</script>
