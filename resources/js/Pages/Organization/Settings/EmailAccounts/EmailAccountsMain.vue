<script setup lang="ts">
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
      <va-tabs v-model="value" hide-slider>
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
  data () {
    const pathname = (new URL(window.location.href)).pathname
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
    let value = this.$t('organization.emailAccounts.accounts')
    Object.values(tabs).forEach((tab) => {
      if (tab.url === pathname) {
        value = tab.title
      }
    })

    return {
      tabs,
      value
    }
  },
  computed: {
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
