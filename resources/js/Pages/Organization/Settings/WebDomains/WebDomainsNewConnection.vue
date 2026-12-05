<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'

</script>
<template>
  <Head>
    <title>{{ $t('organization.webDomains.connectExisting') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="$t('organization.webDomains.connectYourDomain')" icon="link">
      <template #actions>
        <Link href="/settings/domains">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('organization.webDomains.webDomains') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <form @submit.prevent="form.post('/settings/domains/connect')">
        <settings-section
          icon="language"
          :title="$t('organization.webDomains.connectExisting')"
          :description="$t('organization.webDomains.connectExistingDesc')"
        >
          <va-input
            v-model="form.domain_name"
            id="name"
            class="full-width"
            :label="$t('organization.webDomains.domainName')"
            placeholder="example.com"
            immediateValidation
            autofocus
            :error="$page.props.errors.domain_name"
            :error-messages="$page.props.errors.domain_name"
          />
        </settings-section>
        <settings-footer>
          <va-button type="submit" id="submit" :disabled="form.processing">{{ $t('organization.webDomains.connectDomain') }}</va-button>
        </settings-footer>
      </form>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    errors: Object
  },
  data () {
    return {
      form: useForm({
        domain_name: ''
      })
    }
  }
}
</script>
