<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import PasswordChecker from '@/components/FormInputs/PasswordChecker.vue'
import OrgEmailCard from '@/components/OrgEmailCard.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import i18n from '@/i18n'
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useInputMask, createRegexMask } from 'vuestic-ui'


const phoneNumber = ref()
useInputMask(createRegexMask(/(\+\d \(\d{3}\)|\d{3}) (\d){3}-(\d){4}/), phoneNumber)
</script>
<template>
  <Head>
    <title>{{ $t('organization.profile.profile') }} - Control Panel</title>
  </Head>
  <org-email-card :org-email="org_email" :current-email="profile.personal_email" :recovery="recovery" />
  <va-card class="mb-4">
    <settings-header :title="$t('organization.profile.editProfile')" :subtitle="form.id" icon="person" />
    <va-card-content>
      <form @submit.prevent="form.post('/profile', { onSuccess: () => { i18n.global.locale.value = $page.props.language } })">
        <settings-section
          icon="account_circle"
          :title="$t('organization.users.sectionAccount')"
          :description="$t('organization.profile.sectionAccountDescription')"
        >
          <va-input
            id="userName"
            :model-value="form.id"
            class="full-width"
            :label="$t('auth.username')"
            readonly
          />
          <div v-if="profile.has_mailbox">
            <va-input
              id="signInEmail"
              :model-value="profile.personal_email"
              class="full-width"
              :label="$t('recoveryEmail.signInEmail')"
              :messages="[$t('recoveryEmail.signInEmailHint')]"
              readonly
            />
          </div>
          <va-input v-else
            v-model="form.personal_email"
            id="personalEmail"
            class="full-width"
            :label="$t('organization.users.loginRecoveryEmail')"
            immediateValidation
            required-mark
            :error="$page.props.errors.personal_email"
            :error-messages="$page.props.errors.personal_email"
          />
          <div class="profile-field">
            <span class="profile-field__label">{{ $t('auth.password') }}</span>
            <div>
              <va-button
                id="changePassword"
                preset="secondary"
                border-color="danger"
                color="danger"
                icon="vpn_key"
                @click="showChangePasswordModal = !showChangePasswordModal"
              >
                {{ $t('auth.changePassword') }}
              </va-button>
            </div>
          </div>
        </settings-section>

        <settings-section
          icon="badge"
          :title="$t('organization.users.sectionPersonal')"
          :description="$t('organization.profile.sectionPersonalDescription')"
        >
          <div class="settings-section__row">
            <va-input v-model="form.first_name"
              id="firstName"
              class="full-width"
              :label="$t('organization.users.firstName')"
              immediateValidation
              required-mark
              :error="$page.props.errors.first_name"
              :error-messages="$page.props.errors.first_name"
            />
            <va-input v-model="form.last_name"
              id="lastName"
              class="full-width"
              :label="$t('organization.users.lastName')"
              immediateValidation
              required-mark
              :error="$page.props.errors.last_name"
              :error-messages="$page.props.errors.last_name"
            />
          </div>
          <va-input v-model="form.phone_number"
            id="phoneNumber"
            class="full-width"
            :label="$t('organization.users.phoneNumber')"
            immediateValidation
            placeholder="### ### ####"
            ref="phoneNumber"
            :error="$page.props.errors.phone_number"
            :error-messages="$page.props.errors.phone_number"
          />
        </settings-section>

        <settings-section
          icon="lock_reset"
          :title="profile.has_mailbox ? $t('recoveryEmail.label') : $t('recoveryEmail.secondaryLabel')"
          :description="profile.has_mailbox ? $t('recoveryEmail.hint') : $t('recoveryEmail.secondaryHint')"
        >
          <div class="profile-recovery">
            <div class="profile-recovery__address">
              <va-icon name="mail" color="textSecondary" />
              <span id="recoveryEmail" :class="{ 'data-table__muted': !recovery.email }">{{ recovery.email || $t('recoveryEmail.none') }}</span>
            </div>
            <va-button size="small" preset="secondary" border-color="primary" id="changeRecoveryEmail" @click="showRecoveryModal = true">
              {{ recovery.email ? $t('recoveryEmail.change') : $t('recoveryEmail.add') }}
            </va-button>
          </div>
          <va-alert v-if="recovery.email && !recovery.usable" id="recoveryNotUsable" color="danger" icon="error" class="w-full">
            {{ $t('recoveryEmail.notUsable') }}
          </va-alert>
          <va-alert v-if="recovery.pending" id="recoveryPending" color="info" icon="schedule" class="w-full">
            {{ $t('recoveryEmail.pending', { email: recovery.pending }) }}
          </va-alert>
        </settings-section>

        <settings-section
          icon="translate"
          :title="$t('organization.users.language')"
          :description="$t('organization.profile.languageDescription')"
        >
          <va-select v-model="form.locale"
            id="locale"
            class="full-width"
            :label="$t('organization.users.language')"
            :options="localeOptions"
            value-by="code"
            text-by="name"
            immediateValidation
            :error="$page.props.errors.locale"
            :error-messages="$page.props.errors.locale"
          />
        </settings-section>

        <settings-footer>
          <va-button type="submit" id="submit" :disabled="form.processing">{{ $t('common.submit') }}</va-button>
        </settings-footer>
      </form>
    </va-card-content>
  </va-card>

  <va-modal v-model="showRecoveryModal" no-outside-dismiss size="small">
    <template #content="{ ok }">
      <form @submit.prevent="recovery_form.post('/profile/recovery-email', {
        onSuccess: () => { recovery_form.reset(); showRecoveryModal = false }
      })">
        <va-card-title>{{ profile.has_mailbox ? $t('recoveryEmail.label') : $t('recoveryEmail.secondaryLabel') }}</va-card-title>
        <va-card-content>
          <va-input v-model="recovery_form.recovery_email"
            id="newRecoveryEmail"
            type="email"
            required-mark
            immediateValidation
            :label="profile.has_mailbox ? $t('recoveryEmail.newAddress') : $t('recoveryEmail.newSecondaryAddress')"
            class="mb-3"
            :error="!!$page.props.errors.recovery_email"
            :error-messages="$page.props.errors.recovery_email"
          />
          <va-input v-model="recovery_form.current_password"
            id="recoveryCurrentPassword"
            type="password"
            required-mark
            immediateValidation
            :label="$t('auth.currentPassword')"
            class="mb-3"
            :error="!!$page.props.errors.current_password"
            :error-messages="$page.props.errors.current_password"
          />
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" @click="ok">
            {{ $t('common.cancel') }}
          </va-button>
          <va-button type="submit" id="sendRecoveryEmail" :disabled="recovery_form.processing" class="mr-2 mb-2">
            {{ $t('recoveryEmail.save') }}
          </va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal
    v-model="showChangePasswordModal"
    no-outside-dismiss
    size="small"
  >
    <template #content="{ ok }">
      <form @submit.prevent="password_form.post('/profile/update/passwd', {
        onFinish: () => password_form.reset(),
        onSuccess: () => { password_form.reset(); showChangePasswordModal = !showChangePasswordModal }
      })">
        <va-card-title>{{ $t('auth.changePassword') }}</va-card-title>
        <va-card-content>
          <va-input v-model="password_form.current_password"
            id="currentPassword"
            type="password"
            required-mark
            immediateValidation
            :label="$t('auth.currentPassword')"
            class="mb-3"
            :error="$page.props.errors.current_password"
            :error-messages="$page.props.errors.current_password"
          />
          <va-input v-model="password_form.password"
            id="password"
            type="password"
            required-mark
            immediateValidation
            :label="$t('auth.newPassword')"
            class="mb-3"
            :error="$page.props.errors.password"
            :error-messages="$page.props.errors.password"
          />
          <va-input v-model="password_form.password_confirmation"
            id="passwordConfirmation"
            type="password"
            required-mark
            immediateValidation
            :label="$t('auth.confirmNewPassword')"
            class="mb-3"
            :error="$page.props.errors.password_confirmation"
            :error-messages="$page.props.errors.password_confirmation"
          />
          <password-checker :password="password_form.password" :passwordConfirmation="password_form.password_confirmation" />
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" @click="ok">
            {{ $t('common.cancel') }}
          </va-button>
          <va-button type="submit" id="updatePassword" :disabled="password_form.processing" class="mr-2 mb-2">
            {{ $t('auth.changePassword') }}
          </va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    profile: Object,
    org_email: Object,
    recovery: Object,
    locales: Object,
    errors: Object
  },
  data () {
    return {
      showChangePasswordModal: false,
      showRecoveryModal: false,
      recovery_form: useForm({
        recovery_email: '',
        current_password: ''
      }),
      localeOptions: Object.entries(this.locales || {}).map(([code, name]) => ({ code, name })),
      password_form: useForm({
        current_password: '',
        password: '',
        password_confirmation: ''
      }),
      form: useForm({
        id: this.profile.id,
        first_name: this.profile.first_name,
        last_name: this.profile.last_name,
        phone_number: this.profile.phone_number,
        personal_email: this.profile.personal_email,
        locale: this.profile.locale
      })
    }
  }
}
</script>

<style lang="scss">
  .profile-field {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;

    &__label {
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      color: var(--va-primary);
    }
  }

  .profile-recovery {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;

    &__address {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      min-width: 0;
      overflow-wrap: anywhere;
    }
  }
</style>
