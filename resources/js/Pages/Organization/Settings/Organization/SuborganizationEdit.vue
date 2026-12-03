<script setup lang="ts">
import CountryDropdown from '@/components/FormInputs/CountryDropdown.vue'
import StateDropdown from '@/components/FormInputs/StateDropdown.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsToggle from '@/components/SettingsToggle.vue'
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useInputMask, createRegexMask } from 'vuestic-ui'


const orgPhoneNumber = ref()
useInputMask(createRegexMask(/(\+\d \(\d{3}\)|\d{3}) (\d){3}-(\d){4}/), orgPhoneNumber)

const phoneNumber = ref()
useInputMask(createRegexMask(/(\+\d \(\d{3}\)|\d{3}) (\d){3}-(\d){4}/), phoneNumber)
</script>
<template>
  <Head>
    <title>{{ $t('organization.settings.editOrgTitle', { name: org.name }) }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="org.name"
      :subtitle="$t('organization.settings.suborganization')"
      icon="account_tree"
    />

    <va-card-content>
      <form @submit.prevent="form.put('/settings/suborganizations/'+org.id)">
        <settings-section
          icon="info"
          :title="$t('organization.settings.about')"
          :description="$t('organization.settings.aboutDescription')"
        >
          <va-input
            id="name"
            v-model="form.name"
            class="full-width"
            :label="$t('common.name')"
            immediateValidation
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name"
          />
          <va-textarea
            id="description"
            v-model="form.description"
            class="full-width"
            :label="$t('organization.settings.description')"
            autosize
            :min-rows="2"
            :error="$page.props.errors.description"
            :error-messages="$page.props.errors.description"
          />
          <div class="settings-section__row">
            <va-input
              id="orgEmail"
              v-model="form.org_email"
              class="full-width"
              :label="$t('organization.settings.organizationEmail')"
              immediateValidation
              :error="$page.props.errors.org_email"
              :error-messages="$page.props.errors.org_email"
            />
            <va-input
              id="orgPhoneNumber"
              ref="orgPhoneNumber"
              v-model="form.org_phone_number"
              class="full-width"
              :label="$t('organization.settings.organizationPhoneNumber')"
              immediateValidation
              placeholder="### ### ####"
              :mask="{ blocks: [3, 3, 4] }"
              :error="$page.props.errors.org_phone_number"
              :error-messages="$page.props.errors.org_phone_number"
            />
          </div>
        </settings-section>

        <settings-section
          icon="receipt_long"
          :title="$t('organization.settings.invoiceSettings')"
          :description="$t('organization.settings.invoiceSettingsDescription')"
        >
          <settings-toggle
            id="include_in_parent_invoice"
            v-model="form.include_in_parent_invoice"
            :label="$t('organization.settings.includeInParentInvoice')"
            :error-messages="$page.props.errors.include_in_parent_invoice"
          />
          <settings-toggle
            v-if="org.can_manage_activation && form.include_in_parent_invoice"
            id="allow_app_activation"
            v-model="form.allow_app_activation"
            :label="$t('organization.settings.allowAppActivation')"
            :error-messages="$page.props.errors.allow_app_activation"
          />
        </settings-section>

        <settings-section
          icon="location_on"
          :title="form.include_in_parent_invoice ? $t('organization.settings.address') : $t('organization.settings.billingAddress')"
          :description="form.include_in_parent_invoice ? $t('organization.settings.addressDescription') : $t('organization.settings.billingAddressDescription')"
        >
          <va-input
            id="street"
            v-model="form.street"
            class="full-width"
            :label="$t('organization.street')"
            immediateValidation
            :error="$page.props.errors.street"
            :error-messages="$page.props.errors.street"
          />
          <div class="settings-section__row">
            <va-input
              id="city"
              v-model="form.city"
              class="full-width"
              :label="$t('organization.city')"
              immediateValidation
              :error="$page.props.errors.city"
              :error-messages="$page.props.errors.city"
            />
            <va-input
              id="zipcode"
              v-model="form.zipcode"
              class="full-width"
              :label="$t('organization.zipcode')"
              immediateValidation
              :error="$page.props.errors.zipcode"
              :error-messages="$page.props.errors.zipcode"
            />
          </div>
          <div class="settings-section__row">
            <country-dropdown id="country" v-model:country="form.country" :label="$t('organization.country')" required class="va-input full-width" />
            <state-dropdown id="province" v-model:state="form.state" :label="$t('organization.state')" class="va-input full-width" :country="form.country" />
          </div>
        </settings-section>

        <settings-section
          v-if="! form.include_in_parent_invoice"
          icon="contact_mail"
          :title="$t('organization.settings.billingContactInfo')"
          :description="$t('organization.settings.billingContactDescription')"
        >
          <div class="settings-section__row">
            <va-input
              id="user_first_name"
              v-model="form.user_first_name"
              class="full-width"
              :label="$t('organization.users.firstName')"
              immediateValidation
              :error="$page.props.errors.user_first_name"
              :error-messages="$page.props.errors.user_first_name"
            />
            <va-input
              id="user_last_name"
              v-model="form.user_last_name"
              class="full-width"
              :label="$t('organization.users.lastName')"
              immediateValidation
              :error="$page.props.errors.user_last_name"
              :error-messages="$page.props.errors.user_last_name"
            />
          </div>
          <div class="settings-section__row">
            <va-input
              id="user_email"
              v-model="form.user_email"
              class="full-width"
              :label="$t('auth.email')"
              immediateValidation
              :error="$page.props.errors.user_email"
              :error-messages="$page.props.errors.user_email"
            />
            <va-input
              id="user_phone_number"
              ref="phoneNumber"
              v-model="form.user_phone_number"
              class="full-width"
              :label="$t('organization.users.phoneNumber')"
              immediateValidation
              :error="$page.props.errors.user_phone_number"
              :error-messages="$page.props.errors.user_phone_number"
            />
          </div>
        </settings-section>

        <settings-footer>
          <va-button id="submit" type="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
        </settings-footer>
      </form>
    </va-card-content>
  </va-card>
</template>
<script lang="ts">
export default {
  props: {
    org: Object,
    errors: Object
  },
  data () {
    return {
      contact_search: false,
      form: useForm({
        _token: this.$page.props.csrf_token,
        name: this.org.name,
        description: this.org.description,
        org_email: this.org.email,
        org_phone_number: this.org.phone_number,
        street: this.org.street,
        zipcode: this.org.zipcode,
        city: this.org.city,
        state: this.org.state,
        country: this.org.country,
        include_in_parent_invoice: this.org.include_in_parent_invoice,
        allow_app_activation: this.org.allow_app_activation,
        user_first_name: this.org.user_first_name,
        user_last_name: this.org.user_last_name,
        user_phone_number: this.org.user_phone_number,
        user_email: this.org.user_email
      })
    }
  }
}
</script>

<style lang="scss">
  .row-equal .flex {
    .va-card {
      height: 100%;
    }
  }

  .red {
    color: red;
  }

  .dashboard {
    .va-card {
      margin-bottom: 0 !important;

      &__title {
        display: flex;
        justify-content: space-between;
      }
    }
  }
</style>
