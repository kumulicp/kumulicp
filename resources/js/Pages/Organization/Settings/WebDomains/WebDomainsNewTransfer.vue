<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import PricePanel from '@/components/PricePanel.vue'
import axios from 'axios'

</script>
<template>
  <Head>
    <title>{{ $t('organization.webDomains.domainTransfer') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="$t('organization.webDomains.transferDomain')" icon="move_down">
      <template #actions>
        <Link href="/settings/domains">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('organization.webDomains.webDomains') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <form @submit.prevent="transfer">
        <settings-section
          icon="language"
          :title="$t('organization.webDomains.domainTransfer')"
          :description="$t('organization.webDomains.transferDomainDesc')"
        >
          <va-input
            v-model="form.domain_name"
            id="domainName"
            class="full-width"
            placeholder="example.com"
            :label="$t('organization.webDomains.domainName')"
            immediateValidation
            :error="$page.props.errors.domain_name"
            :error-messages="$page.props.errors.domain_name"
            :success="domain_success"
            @change="getPrice"
          />
          <va-input
            v-model="form.epp_code"
            id="eppCode"
            class="full-width"
            :label="$t('organization.webDomains.authEppCode')"
            immediateValidation
            :error="$page.props.errors.epp_code"
            :error-messages="$page.props.errors.epp_code"
          />
          <price-panel
            :label="$t('organization.webDomains.transferPrice')"
            :price="transfer_price"
            :note="$t('organization.webDomains.pricesInUsd')"
          />
        </settings-section>
        <settings-footer>
          <va-button id="submit" type="submit" :disabled="!domain_success">{{ $t('organization.webDomains.transferDomain') }}</va-button>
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
      transfer_price: '$0.00',
      price_errors: false,
      domain_success: false,
      form: useForm({
        epp_code: '',
        domain_name: ''
      })
    }
  },
  methods: {
    transfer () {
      if (this.domain_success) {
        this.form.post('/settings/domains/transfer')
      }
    },
    getPrice () {
      const vueState = this
      this.price_errors = false
      vueState.domain_success = false
      axios.post('/settings/domains/transfer/price', {
        _token: this.$page.props.csrf_token,
        domain_name: this.form.domain_name
      })
        .then(function (response) {
          if (response.data.status === 'failed_validation') {
            vueState.transfer_price = '$0.00'

            if ('domain_name' in response.data.messages) {
              vueState.price_errors = []
              const messages = response.data.messages.domain_name
              messages.forEach((item) => {
                vueState.price_errors.push(item)
              })
            }
          } else {
            vueState.domain_success = true
            vueState.transfer_price = '$' + response.data.price
          }
        })
    }
  }
}
</script>
