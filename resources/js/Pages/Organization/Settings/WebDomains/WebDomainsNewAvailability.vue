<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import { useForm, Link } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'
import PricePanel from '@/components/PricePanel.vue'
import axios from 'axios'

</script>
<template>
  <Head>
    <title>{{ $t('organization.webDomains.domainRegistration') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('organization.webDomains.webDomainSetup')"
      :subtitle="$t('organization.webDomains.registerDomainDesc')"
      icon="travel_explore"
    >
      <template #actions>
        <Link href="/settings/domains">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('organization.webDomains.webDomains') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <va-alert v-if="showAlert" color="danger" class="w-full mb-4" icon="info">{{ $t('organization.webDomains.availabilityError') }}</va-alert>

      <form class="domain-search" @submit.prevent="check">
        <va-input
          v-model="form.domain_name"
          id="domainName"
          class="domain-search__input"
          :label="$t('organization.webDomains.domainName')"
          placeholder="example.com"
          immediateValidation
          :error="error"
          :success="domain_available"
        >
          <template #prependInner>
            <va-icon name="search" />
          </template>
        </va-input>
        <va-button id="checkAvailability" type="submit">{{ $t('organization.webDomains.checkAvailability') }}</va-button>
      </form>
      <p class="data-table__muted mt-2 mb-0">
        {{ $t('organization.webDomains.unsupportedTlds') }} <Link href="/settings/domains/connect">{{ $t('organization.webDomains.hereLink') }}</Link>.
      </p>

      <div v-if="domain_available" class="domain-result">
        <div class="domain-result__status">
          <va-icon name="check_circle" size="2.5rem" color="success" />
          <p class="domain-result__message">{{ message }}</p>
        </div>
        <price-panel
          class="domain-result__price"
          :label="$t('organization.webDomains.forFirstYear')"
          :price="'$' + price"
          :note="$t('organization.webDomains.pricesInUsd')"
        />
        <div class="domain-result__action">
          <va-button id="checkoutDomain" icon-right="arrow_forward" @click="form.post('/settings/domains/availability')">{{ $t('organization.webDomains.checkoutDomain') }}</va-button>
        </div>
      </div>
      <div v-else-if="error && message" class="domain-result">
        <div class="domain-result__status">
          <va-icon name="cancel" size="2.5rem" color="danger" />
          <p class="domain-result__message">{{ message }}</p>
        </div>
      </div>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  data () {
    return {
      showAlert: false,
      message: '',
      domain_available: false,
      price: 0,
      search: false,
      form: useForm({
        domain_name: ''
      }),
      error: false,
      success: false
    }
  },
  methods: {
    check () {
      const vueState = this
      this.error = false
      this.success = false
      this.showAlert = false
      axios.post('/settings/domains/check', {
        domain_name: vueState.form.domain_name,
        _token: this.$page.props.csrf_token
      })
        .then((response) => {
          vueState.domain_available = response.data.availability
          vueState.price = response.data.price
          vueState.message = response.data.message
          vueState.search = true
          vueState.error = !response.data.availability
        }).catch(() => {
          vueState.search = false
          vueState.domain_available = false
          vueState.error = true
          vueState.showAlert = true
        })
    }
  }
}
</script>

<style lang="scss">
  .domain-search {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.75rem;
    max-width: 40rem;

    &__input {
      flex: 1 1 16rem;
    }
  }

  .domain-result {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-items: center;
    gap: 1rem 2rem;
    margin-top: 1.5rem;
    padding: 1.25rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;

    @media (min-width: 768px) {
      grid-template-columns: minmax(0, 1fr) minmax(12rem, 16rem);
    }

    &__status {
      display: flex;
      align-items: center;
      gap: 1rem;
    }

    &__message {
      margin: 0;
      font-size: 1.125rem;
      font-weight: 600;
      overflow-wrap: anywhere;
    }

    &__action {
      display: flex;
      justify-content: flex-end;
      grid-column: 1 / -1;
    }
  }
</style>
