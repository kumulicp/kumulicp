<script setup lang="ts">
import MailboxAliases from '@/components/MailboxAliases.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import UserLayout from './UserLayout.vue'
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
    <title>{{ $t('organization.users.editUser') }} - Control Panel</title>
  </Head>
  <div class="user-profile">
    <form @submit.prevent="form.put('/users/'+user.id)">
      <settings-section
        icon="account_circle"
        :title="$t('organization.users.sectionAccount')"
        :description="$t('organization.users.sectionAccountDescription')"
      >
        <va-input
          id="userName"
          v-model="form.id"
          class="full-width"
          :label="$t('auth.username')"
          readonly
        />
        <va-input
          v-if="user.org_email"
          id="loginEmail"
          class="full-width"
          :model-value="user.org_email"
          :label="$t('organization.users.loginEmail')"
          readonly
        >
          <template #appendInner>
            <a href="#" id="deleteLoginEmail" role="button" @click.prevent="confirmDeleteEmail(true)">
              <va-icon
                name="entypo-cancel"
                :title="$t('organization.users.deleteEmail')"
                color="danger"
              />
            </a>
          </template>
        </va-input>
        <va-input
          v-else
          id="personalEmail"
          v-model="form.personal_email"
          class="full-width"
          :label="$t('organization.users.loginRecoveryEmail')"
          required-mark
          immediateValidation
          :error="$page.props.errors.personal_email"
          :error-messages="$page.props.errors.personal_email"
        />
        <va-select
          v-if="organizations.length > 1"
          v-model="form.organization"
          class="full-width"
          :label="$t('organization.organization')"
          :options="organizations"
          text-by="name"
          value-by="id"
          placement="auto"
          immediateValidation
          :error="!!$page.props.errors.organization"
          :error-messages="$page.props.errors.organization"
        />
      </settings-section>

      <settings-section
        icon="person"
        :title="$t('organization.users.sectionPersonal')"
        :description="$t('organization.users.sectionPersonalDescription')"
      >
        <div class="settings-section__row">
          <va-input
            id="firstName"
            v-model="form.first_name"
            class="full-width"
            :label="$t('organization.users.firstName')"
            required-mark
            immediateValidation
            :error="$page.props.errors.first_name"
            :error-messages="$page.props.errors.first_name"
          />
          <va-input
            id="lastName"
            v-model="form.last_name"
            class="full-width"
            :label="$t('organization.users.lastName')"
            required-mark
            immediateValidation
            :error="$page.props.errors.last_name"
            :error-messages="$page.props.errors.last_name"
          />
        </div>
        <div :class="{ 'settings-section__row': user.org_email }">
          <va-input
            id="phoneNumber"
            ref="phoneNumber"
            v-model="form.phone_number"
            class="full-width"
            :label="$t('organization.users.phoneNumber')"
            immediateValidation
            placeholder="(###) ###-####"
            :error="$page.props.errors.phone_number"
            :error-messages="$page.props.errors.phone_number"
          />
          <va-input
            v-if="user.org_email"
            id="personalEmail"
            v-model="form.personal_email"
            class="full-width"
            :label="$t('recoveryEmail.label')"
            disabled
          />
        </div>
      </settings-section>

      <settings-section
        v-if="user.offered_email || canCreateOrgEmail || aliases?.enabled"
        icon="mail"
        :title="$t('organization.users.sectionEmail')"
        :description="$t('organization.users.sectionEmailDescription')"
      >
        <div v-if="user.offered_email" id="offeredEmail" class="user-email-card">
          <va-icon name="schedule_send" color="info" />
          <div class="user-email-card__text">
            <b>{{ user.offered_email }}</b>
            <div class="va-text-secondary">{{ $t('organization.users.offeredEmail') }}</div>
          </div>
          <va-button id="removeOfferedEmail" type="button" size="small" preset="secondary" color="danger" icon="delete" @click="confirmDeleteEmail(false)">
            {{ $t('organization.users.deleteEmail') }}
          </va-button>
        </div>
        <div v-else-if="canCreateOrgEmail" id="orgEmailPrompt" class="user-email-card">
          <va-icon name="forward_to_inbox" color="primary" />
          <div class="user-email-card__text">
            <b>{{ $t('organization.users.orgEmailsEnabled') }}</b>
            <div class="va-text-secondary">{{ $t('organization.users.usingOtherEmail', { name: user.name, email: user.personal_email }) }}</div>
          </div>
          <va-button id="createOrgEmail" type="button" size="small" icon="add" @click="showCreateOrgEmail = true">
            {{ $t('organization.users.createOrgEmail') }}
          </va-button>
        </div>
        <mailbox-aliases
          v-if="aliases"
          :mailbox-id="aliases.mailbox_id"
          :aliases="aliases.list"
          :domains="aliases.domains"
          :enabled="aliases.enabled"
        />
      </settings-section>

      <settings-section
        v-if="Object.keys(user.additional_storage).length > 0"
        icon="storage"
        :title="$t('organization.users.storageLabel')"
        :description="$t('organization.users.sectionStorageDescription')"
      >
        <div v-for="storage in user.additional_storage" :key="storage.id">
          <va-select
            v-model="form['additional_storage'][storage.id]"
            class="full-width"
            :label="$t('organization.users.appStorage', { app: storage.app_name })"
            :options="storage.options"
            immediateValidation
            text-by="text"
            value-by="value"
            placement="auto"
          />
          <div v-if="form['additional_storage'][storage.id] != storage.quantity" class="subscription_warning mt-1">
            <b>{{ $t('organization.users.warningLabel') }}</b> {{ $t('organization.users.storageWarning', { name: storage.name }) }}
          </div>
        </div>
      </settings-section>

      <settings-footer>
        <va-button id="submit" type="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.submit') }}</va-button>
      </settings-footer>
    </form>

    <va-modal v-model="showCreateOrgEmail" no-padding size="small" class="p-0">
      <template #content="{ ok }">
        <va-card-title class="m-0">{{ $t('organization.users.createOrgEmail') }}</va-card-title>
        <va-card-content class="m-0">
          <p class="mb-3">{{ $t('organization.users.createOrgEmailIntro', { name: user.name, email: user.personal_email }) }}</p>
          <va-alert color="warning" outline icon="warning" class="mb-3">
            {{ $t('organization.users.orgEmailAppsWarning', { name: user.name }) }}
          </va-alert>
          <p class="mb-3">{{ $t('organization.users.createOrgEmailAccept', { name: user.name }) }}</p>
          <h6 class="va-h6 mb-2">{{ $t('organization.users.createOrgEmailChoose') }}</h6>
          <div class="org-email-options">
            <va-button v-for="domain in domainList"
              :key="domain.id"
              preset="secondary"
              :href="'/users/'+user.id+'/create/accountemail/'+domain.id"
              class="createOrgEmailOption"
              >
              {{ user.id.toLowerCase() }}@{{ domain.name }}
              <small v-if="domain.activating" class="ml-1">({{ $t('organization.users.domainActivating') }})</small>
            </va-button>
          </div>
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" @click="ok">{{ $t('common.cancel') }}</va-button>
        </va-card-actions>
      </template>
    </va-modal>

    <va-modal v-model="showDeleteEmail" no-padding size="small" class="p-0">
      <template #content="{ ok }">
        <va-card-title class="m-0">{{ $t('organization.users.deleteOrgEmailTitle') }}</va-card-title>
        <va-card-content class="m-0">
          <p v-if="deleteIsActive" id="deleteOrgEmailActive" class="mb-3">{{ $t('organization.users.deleteOrgEmailIntro', { name: user.name, email: deleteAddress }) }}</p>
          <p v-else id="deleteOrgEmailOffered" class="mb-3">{{ $t('organization.users.deleteOfferedEmailIntro', { name: user.name, email: deleteAddress }) }}</p>
          <va-alert v-if="deleteIsActive" color="warning" outline icon="warning" class="mb-3">
            {{ $t('organization.users.orgEmailAppsWarning', { name: user.name }) }}
          </va-alert>
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button color="danger" id="confirmDeleteEmail" :href="'/users/'+user.id+'/remove/accountemail/'+deleteAddress" class="mr-2 mb-2">
            {{ $t('common.delete') }}
          </va-button>
        </va-card-actions>
      </template>
    </va-modal>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(UserLayout, () => page))
  },
  props: {
    user: Object,
    errors: Object,
    organizations: Object,
    email_domains: Object,
    aliases: Object
  },
  data () {
    const additionalStorage = {}
    Object.values(this.user.additional_storage).forEach((storage) => {
      additionalStorage[storage.id] = storage.quantity
    })

    return {
      showCreateOrgEmail: false,
      showDeleteEmail: false,
      deleteIsActive: false,
      form: useForm({
        id: this.user.id,
        first_name: this.user.first_name,
        last_name: this.user.last_name,
        phone_number: this.user.phone_number,
        personal_email: this.user.personal_email,
        additional_storage: additionalStorage,
        organization: this.user.organization
      })
    }
  },
  computed: {
    domainList () {
      return Object.values(this.email_domains ?? {})
    },
    // The address the delete confirmation is about: the login email, or the one still waiting to be accepted
    deleteAddress () {
      return this.deleteIsActive ? this.user.org_email : this.user.offered_email
    },
    // Org emails are on and this person signs in with something else: nothing created yet and nothing waiting
    canCreateOrgEmail () {
      return !!this.user.can.add_email_account && !this.user.org_email && !this.user.offered_email && this.domainList.length > 0
    }
  },
  methods: {
    confirmDeleteEmail (active) {
      this.deleteIsActive = active
      this.showDeleteEmail = true
    }
  }
}
</script>

<style lang="scss">
.subscription_warning {
 color: var(--va-red-800)
}

.user-email-card {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.75rem 1rem;
  padding: 1rem 1.25rem;
  border: 1px solid var(--va-background-border);
  border-radius: 0.75rem;

  &__text {
    flex: 1;
    min-width: 12rem;
  }
}

.org-email-options {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0.5rem;
}
</style>
