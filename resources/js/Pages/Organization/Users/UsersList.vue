<script setup lang="ts">
import SettingsHeader from '@/components/SettingsHeader.vue'
import UserAvatar from '@/components/UserAvatar.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useInputMask, createRegexMask } from 'vuestic-ui'


const phoneNumber = ref()
useInputMask(createRegexMask(/(\+\d \(\d{3}\)|\d{3}) (\d){3}-(\d){4}/), phoneNumber)
</script>
<template>
  <Head>
    <title>{{ $t('organization.users.usersTitle') }} - Control Panel</title>
  </Head>
  <va-card class="users-list mb-4">
    <settings-header
      :title="$t('organization.users.usersTitle')"
      :subtitle="$t('organization.users.userCount', users.length)"
      icon="group"
    >
      <template #actions>
        <va-input
          v-model="search"
          class="users-list__search"
          :placeholder="$t('organization.users.searchUsers')"
          :aria-label="$t('common.search')"
          clearable
        >
          <template #prependInner>
            <va-icon name="search" size="small" color="textSecondary" />
          </template>
        </va-input>
        <va-button v-if="can.add_user" id="createUser" icon="person_add" @click="showAddUser = !showAddUser">{{ $t('organization.users.createUser') }}</va-button>
      </template>
    </settings-header>

    <va-card-content>
      <div v-if="filteredUsers.length === 0" class="data-table-empty">
        <va-icon name="person_search" size="2rem" />
        <div>{{ $t('organization.users.noUsersFound') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable users-table">
          <thead>
            <tr>
              <th>{{ $t('common.name') }}</th>
              <th>{{ $t('auth.email') }}</th>
              <th>{{ $t('organization.users.type') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="user in pagedUsers" :key="user.id">
              <td>
                <div class="users-table__person">
                  <user-avatar :name="user.name" size="2.25rem" />
                  <Link :href="user.links.show" class="users-table__name">{{ user.name }}</Link>
                </div>
              </td>
              <td>
                <div class="users-table__email">
                  <a :href="'mailto:'+(user.org_email || user.personal_email)" class="data-table__muted">{{ user.org_email || user.personal_email }}</a>
                  <va-chip v-if="user.recovery_missing" size="small" color="warning" icon="warning">{{ $t('recoveryEmail.missingBadge') }}</va-chip>
                </div>
              </td>
              <td>
                <va-chip size="small" outline color="textSecondary">{{ user.access_type }}</va-chip>
              </td>
              <td class="data-table__shrink">
                <div class="users-table__actions">
                  <template v-if="can.active">
                    <Link :href="user.links.edit">
                      <va-button
                        preset="plain"
                        icon="edit"
                        :title="$t('organization.users.editProfile')"
                        :aria-label="$t('organization.users.editProfile')"
                      />
                    </Link>
                    <Link :href="user.links.permissions">
                      <va-button
                        preset="plain"
                        icon="admin_panel_settings"
                        :title="$t('organization.users.updatePermissions')"
                        :aria-label="$t('organization.users.updatePermissions')"
                      />
                    </Link>
                    <Link :href="user.links.reset_password">
                      <va-button
                        preset="plain"
                        icon="lock_reset"
                        :title="$t('organization.users.sendPasswordResetLink')"
                        :aria-label="$t('organization.users.sendPasswordResetLink')"
                      />
                    </Link>
                  </template>
                  <va-button
                    :id="'delete'+user.id"
                    preset="plain"
                    color="danger"
                    icon="delete"
                    :disabled="! user.can.delete"
                    :title="user.can.delete ? $t('organization.users.deleteUserTitle', { name: user.name }) : $t('organization.users.cantDeleteUser')"
                    :aria-label="user.can.delete ? $t('organization.users.deleteUserTitle', { name: user.name }) : $t('organization.users.cantDeleteUser')"
                    @click="showRemoveUserModal(user.id)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="pages" input />
    </va-card-content>
  </va-card>

  <va-modal v-if="can.add_user" v-model="showAddUser" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/users')">
        <va-card-title class="m-0"> {{ $t('organization.users.addUser') }} </va-card-title>
        <va-card-content class="m-0">
          <va-input v-model="form.username"
            immediateValidation
            id="username"
            required-mark
            :label="$t('auth.username')"
            class="mb-3"
            :error="$page.props.errors.username"
            :error-messages="$page.props.errors.username" />
          <va-input v-model="form.first_name"
            id="firstName"
            required-mark
            immediateValidation
            :label="$t('organization.users.firstName')"
            class="mb-3"
            :error="$page.props.errors.first_name"
            :error-messages="$page.props.errors.first_name" />
          <va-input v-model="form.last_name"
            id="lastName"
            required-mark
            immediateValidation
            :label="$t('organization.users.lastName')"
            class="mb-3"
            :error="$page.props.errors.last_name"
            :error-messages="$page.props.errors.last_name" />
          <va-input v-model="form.personal_email"
            id="personalEmail"
            required-mark
            immediateValidation
            :label="$t('organization.users.loginRecoveryEmail')"
            class="mb-3"
            :error="$page.props.errors.personal_email"
            :error-messages="$page.props.errors.personal_email" />
          <va-input v-model="form.phone_number"
            id="phoneNumber"
            immediateValidation
            ref="phoneNumber"
            placeholder="### ### ####"
            :label="$t('organization.users.phoneNumber')"
            :error="$page.props.errors.phone_number"
            :error-messages="$page.props.errors.phone_number" />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="form.processing" id="submit" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal v-model="showRemoveUser" hide-default-actions :title="$t('organization.users.removeUserTitle', { name: removeUser })"
    :message="$t('organization.users.removeUserMessage', { name: removeUser })">
    <template #footer>
      <va-button color="backgroundSecondary" @click="showRemoveUser = false">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/users/' + removeUser); showRemoveUser = !showRemoveUser">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  props: {
    users: Object,
    can: Object,
    errors: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 10,
      search: '',
      showAddUser: false,
      showRemoveUser: false,
      removeUser: '',
      form: useForm({
        username: '',
        first_name: '',
        last_name: '',
        personal_email: '',
        phone_number: ''
      }),
      remove: useForm({})
    }
  },
  computed: {
    // Everyone whose name or email has the search in it
    filteredUsers () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.users
      }

      return this.users.filter((user) => [user.name, user.org_email, user.personal_email]
        .some((value) => (value ?? '').toLowerCase().includes(search)))
    },
    pages () {
      return Math.ceil(this.filteredUsers.length / this.pageSize)
    },
    pagedUsers () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.filteredUsers.slice(start, start + this.pageSize)
    }
  },
  watch: {
    // A new search starts on its first page, which always exists
    search () {
      this.curPageValue = 1
    }
  },
  methods: {
    showRemoveUserModal (user) {
      this.removeUser = user
      this.showRemoveUser = !this.showRemoveUser
    }
  }
}
</script>

<style lang="scss">
  .users-list__search {
    width: 16rem;
    max-width: 100%;
  }

  .users-table {
    &__person {
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }

    &__name {
      font-weight: 600;
    }

    &__email {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.25rem 0.5rem;
    }

    &__actions {
      display: flex;
      justify-content: flex-end;
      gap: 0.25rem;

      .va-button {
        padding: 0.375rem;
      }
    }
  }
</style>
