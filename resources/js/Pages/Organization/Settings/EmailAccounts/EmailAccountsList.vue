<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EmailAccountsLayout from './EmailAccountsMain.vue'
import ListSearch from '@/components/ListSearch.vue'
import MailboxAliases from '@/components/MailboxAliases.vue'
import UserAvatar from '@/components/UserAvatar.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.emailAccounts.emailAccounts') }} - Control Panel</title>
  </Head>
  <div class="web-domains-domains">
    <va-alert color="info" icon="info" border="left" class="mb-4">{{ $t('organization.emailAccounts.createEmailWarning') }}</va-alert>

    <div class="list-toolbar">
      <list-search v-if="accounts.length > 0" v-model="search" />
      <div v-if="can.add_email_accounts" class="list-toolbar__actions">
        <va-button icon="add" @click="showAddEmailAccount = true">{{ $t('organization.emailAccounts.createEmail') }}</va-button>
      </div>
    </div>

    <div v-if="accounts.length === 0" class="data-table-empty">
      <va-icon name="mail" size="2rem" />
      <div>{{ $t('organization.emailAccounts.noEmailAccounts') }}</div>
    </div>
    <div v-else-if="filteredAccounts.length === 0" class="data-table-empty">
      <va-icon name="search_off" size="2rem" />
      <div>{{ $t('common.noMatches') }}</div>
    </div>
    <template v-else>
      <va-scroll-container class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('organization.emailAccounts.name') }}</th>
              <th>{{ $t('organization.emailAccounts.email') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="account in pagedAccounts" :key="account.email">
              <td>
                <div class="data-table__person">
                  <user-avatar :name="account.name" size="2.25rem" />
                  <span class="data-table__name">{{ account.name }}</span>
                </div>
              </td>
              <td class="data-table__muted">{{ account.email }}</td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <va-button
                    preset="plain"
                    icon="edit"
                    :title="$t('common.edit')"
                    :aria-label="$t('common.edit')"
                    @click="showEditEmailAccountModal(account)"
                  />
                  <va-button
                    preset="plain"
                    color="danger"
                    icon="delete"
                    :title="$t('common.delete')"
                    :aria-label="$t('common.delete')"
                    @click="showRemoveEmailAccountModal(account.email)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="pages" input />
    </template>
  </div>
  <va-modal
    v-model="showRemoveEmailAccount"
    hide-default-actions
    no-outside-dismiss
    no-padding
    size="small"
    class="p-0"
  >
    <template #content="{ ok }">
      <va-card-title class="m-0"> {{ $t('organization.emailAccounts.removeTitle', { email: removeEmailAccount }) }} </va-card-title>
      <va-card-content class="m-0">
        {{ $t('organization.emailAccounts.removeConfirm', { email: removeEmailAccount }) }}
      </va-card-content>
      <va-card-actions align="right">
        <va-button
          color="backgroundSecondary"
          @click="ok"
        >
          {{ $t('common.cancel') }}
        </va-button>
        <va-button color="danger" @click="remove.delete('/settings/email/accounts/'+removeEmailAccount); showRemoveEmailAccount = !showRemoveEmailAccount">{{ $t('common.delete') }}</va-button>
      </va-card-actions>
    </template>
  </va-modal>
  <va-modal v-model="showAddEmailAccount" hide-default-actions no-dismiss no-padding size="small">
    <template #content="{ cancel }">
      <form @submit.prevent="addEmailAccount()">
        <va-card-title>{{ $t('organization.emailAccounts.addEmailAccount') }}</va-card-title>
        <va-card-content>
            <va-input v-model="add.name"
              immediateValidation
              :error="$page.props.errors.name"
              :error-messages="$page.props.errors.name"
              class="mb-3"
              :label="$t('organization.emailAccounts.name')"
            > </va-input>

            <va-input v-model="add.email"
              immediateValidation
              :error="$page.props.errors.email"
              :error-messages="$page.props.errors.email"
              class="mb-3"
              :label="$t('organization.emailAccounts.email')"
            >
              <template #append>
                <va-select
                  v-model="add.domain"
                  immediateValidation
                  :options="domains"
                  text-by="text"
                  value-by="value"
                  :error="$page.props.errors.domain"
                  :error-messages="$page.props.errors.domain"
                >
                  <template #prepend>
                    <div class="mx-1">@</div>
                  </template>
                </va-select>
              </template>
            </va-input>

            <va-input v-model="add.password"
              immediateValidation
              :error="$page.props.errors.password"
              :error-messages="$page.props.errors.password"
              class="mb-3"
              type="password"
              :label="$t('organization.emailAccounts.password')"
            > </va-input>

            <va-input v-model="add.password_confirmation"
              immediateValidation
              type="password"
              :label="$t('organization.emailAccounts.confirmPassword')" />
          </va-card-content>
          <va-card-actions align="right">
            <va-button color="backgroundSecondary" @click="cancel">{{ $t('common.cancel') }}</va-button>
            <va-button type="submit" color="primary" :disabled="add.processing">{{ $t('common.create') }}</va-button>
          </va-card-actions>
        </form>
    </template>
  </va-modal>
  <va-modal v-model="showEditEmailAccount" hide-default-actions no-dismiss no-padding size="small">
    <template #content="{ cancel }">
      <form @submit.prevent="updateEmailAccount()">
        <va-card-title>{{ $t('organization.emailAccounts.editTitle', { email: editEmailAccount.email }) }}</va-card-title>
        <va-card-content>
            <va-input v-model="edit.name"
              immediateValidation
              :error="$page.props.errors.name"
              :error-messages="$page.props.errors.name"
              class="mb-3"
              :label="$t('organization.emailAccounts.name')"
            />

            <va-input v-model="edit.password"
              immediateValidation
              :error="$page.props.errors.password"
              :error-messages="$page.props.errors.password"
              class="mb-3"
              type="password"
              :label="$t('organization.emailAccounts.password')"
            />

            <va-input v-model="edit.password_confirmation"
              immediateValidation
              type="password"
              :label="$t('organization.emailAccounts.confirmPassword')" />
          </va-card-content>
          <va-card-actions align="right">
            <va-button color="backgroundSecondary" @click="cancel">{{ $t('common.cancel') }}</va-button>
            <va-button type="submit" color="primary" :disabled="add.processing">{{ $t('common.update') }}</va-button>
          </va-card-actions>
        </form>
        <va-card-content v-if="editEmailAccount.mailbox_id && editEmailAccount.aliases_enabled">
          <mailbox-aliases
            :key="editEmailAccount.mailbox_id"
            :mailbox-id="editEmailAccount.mailbox_id"
            :aliases="currentAliases"
            :domains="alias_domains"
            :enabled="!!editEmailAccount.aliases_enabled"
          />
        </va-card-content>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(EmailAccountsLayout, () => page))
  },
  props: {
    accounts: Object,
    domains: Object,
    alias_domains: Array,
    default_domain: Object,
    can: Object,
    errors: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 10,
      search: '',
      showAddEmailAccount: false,
      removeEmailAccount: '',
      showRemoveEmailAccount: false,
      editEmailAccount: '',
      showEditEmailAccount: false,
      remove: useForm({}),
      add: useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        domain: this.default_domain
      }),
      edit: useForm({
        name: '',
        password: '',
        password_confirmation: ''
      })
    }
  },
  computed: {
    // Every account whose name or address has the search in it
    filteredAccounts () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.accounts
      }

      return this.accounts.filter((account) => [account.name, account.email]
        .some((value) => (value ?? '').toLowerCase().includes(search)))
    },
    pages () {
      return Math.ceil(this.filteredAccounts.length / this.pageSize)
    },
    pagedAccounts () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.filteredAccounts.slice(start, start + this.pageSize)
    },
    // From the page's own data, so an alias added or removed shows without closing the dialog
    currentAliases () {
      return this.accounts.find(account => account.email === this.editEmailAccount.email)?.aliases ?? []
    }
  },
  watch: {
    // A new search starts on its first page, which always exists
    search () {
      this.curPageValue = 1
    },
    // So does a list that got shorter (the last account on a page was removed)
    pages (value) {
      if (this.curPageValue > Math.max(1, value)) {
        this.curPageValue = Math.max(1, value)
      }
    }
  },
  methods: {
    showRemoveEmailAccountModal (account) {
      this.showRemoveEmailAccount = true
      this.removeEmailAccount = account
    },
    showEditEmailAccountModal (account) {
      this.showEditEmailAccount = true
      this.editEmailAccount = account
      this.edit.name = account.name
    },
    addEmailAccount () {
      this.add.post('/settings/email/accounts', {
        onSuccess: () => { this.add.reset('password', 'name', 'email', 'password_confirmation'); this.showAddEmailAccount = false }
      })
    },
    updateEmailAccount () {
      this.edit.put('/settings/email/accounts/' + this.editEmailAccount.email, {
        onSuccess: () => { this.showEditEmailAccount = false }
      })
    }
  }
}
</script>
