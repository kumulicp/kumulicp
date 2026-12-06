<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from './SettingsLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useInputMask, createRegexMask } from 'vuestic-ui'


const phoneNumber = ref()
useInputMask(createRegexMask(/(\+\d \(\d{3}\)|\d{3}) (\d){3}-(\d){4}/), phoneNumber)
</script>
<template>
  <Head>
    <title>{{ $t('settings.editServerSettings') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="form.put('/admin/settings/ldap')">
    <settings-section icon="account_tree" :title="$t('settings.ldapAttributes')">
      <va-input v-model="form.name"
        id="fullName"
        class="full-width"
        :label="$t('settings.ldapFullName')"
        placeholder="displayName"
        immediateValidation
        :error="$page.props.errors.name"
        :error-messages="$page.props.errors.name"
      />
      <div class="settings-section__row">
        <va-input v-model="form.first_name"
            id="firstName"
            class="full-width"
            :label="$t('user.firstName')"
            placeholder="givenName"
            immediateValidation
            :error="$page.props.errors.first_name"
            :error-messages="$page.props.errors.first_name"
          />
        <va-input v-model="form.last_name"
            id="lastName"
            class="full-width"
            :label="$t('user.lastName')"
            placeholder="sn"
            immediateValidation
            :error="$page.props.errors.last_name"
            :error-messages="$page.props.errors.last_name"
          />
      </div>
      <div class="settings-section__row">
        <va-input v-model="form.phone_number"
            id="phoneNumber"
            class="full-width"
            :label="$t('user.phoneNumber')"
            placeholder="telephoneNumber"
            immediateValidation
            :error="$page.props.errors.phone_number"
            :error-messages="$page.props.errors.phone_number"
          />
        <va-input v-model="form.username"
            id="username"
            class="full-width"
            :label="$t('user.username')"
            placeholder="uid"
            immediateValidation
            :error="$page.props.errors.username"
            :error-messages="$page.props.errors.username"
          />
      </div>
      <va-input v-model="form.personal_email"
        id="personalEmail"
        class="full-width"
        :label="$t('settings.ldapPersonalEmail')"
        placeholder="mail"
        immediateValidation
        :error="$page.props.errors.personal_email"
        :error-messages="$page.props.errors.personal_email"
      />
      <va-input v-model="form.aliases"
        id="aliases"
        class="full-width"
        :label="$t('settings.ldapAliases')"
        :messages="[$t('settings.ldapAliasesHint')]"
        immediateValidation
        :error="!!$page.props.errors.aliases"
        :error-messages="$page.props.errors.aliases"
      />
      <va-input v-model="form.recovery_email"
        id="recoveryEmail"
        class="full-width"
        :label="$t('settings.ldapRecoveryEmail')"
        :messages="[$t('settings.ldapRecoveryEmailHint')]"
        immediateValidation
        :error="!!$page.props.errors.recovery_email"
        :error-messages="$page.props.errors.recovery_email"
      />
      <div class="settings-section__row">
        <va-input v-model="form.access_type"
            id="accessType"
            class="full-width"
            :label="$t('admin.plans.accessType')"
            placeholder="employeeType"
            immediateValidation
            :error="$page.props.errors.access_type"
            :error-messages="$page.props.errors.access_type"
          />
        <va-input v-model="form.password"
            id="password"
            class="full-width"
            :label="$t('user.password')"
            placeholder="userPassword"
            immediateValidation
            :error="$page.props.errors.password"
            :error-messages="$page.props.errors.password"
          />
      </div>
    </settings-section>

    <settings-footer>
      <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
    </settings-footer>
  </form>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(SettingsLayout, () => page))
  },
  props: {
    settings: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({
        first_name: this.settings.first_name,
        last_name: this.settings.last_name,
        email: this.settings.email,
        phone_number: this.settings.phone_number,
        username: this.settings.username,
        personal_email: this.settings.personal_email,
        name: this.settings.name,
        aliases: this.settings.aliases,
        recovery_email: this.settings.recovery_email,
        access_type: this.settings.access_type,
        password: this.settings.password
      })
    }
  }
}
</script>

