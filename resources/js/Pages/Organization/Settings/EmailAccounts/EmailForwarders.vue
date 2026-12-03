<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EmailAccountsLayout from './EmailAccountsMain.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.emailAccounts.emailForwarders') }} - Control Panel</title>
  </Head>
  <div class="email-forwarders">
    <div class="list-toolbar">
      <list-search v-if="forwarders.length > 0" v-model="search" />
      <div class="list-toolbar__actions">
        <va-button icon="add" @click="showAddEmailForwarder = true">{{ $t('organization.emailAccounts.addForwarder') }}</va-button>
      </div>
    </div>

    <div v-if="forwarders.length === 0" class="data-table-empty">
      <va-icon name="forward_to_inbox" size="2rem" />
      <div>{{ $t('organization.emailAccounts.noForwarders') }}</div>
    </div>
    <div v-else-if="filteredForwarders.length === 0" class="data-table-empty">
      <va-icon name="search_off" size="2rem" />
      <div>{{ $t('common.noMatches') }}</div>
    </div>
    <template v-else>
      <va-scroll-container class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('organization.emailAccounts.forwarderEmail') }}</th>
              <th>{{ $t('organization.emailAccounts.destinationEmail') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="forwarder in pagedForwarders" :key="forwarder.id">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="forward_to_inbox" size="2.25rem" />
                  <span class="data-table__name">{{ forwarder.address }}</span>
                </div>
              </td>
              <td>
                <div class="data-table__stack">
                  <div v-for="(destination, index) in forwarder.destinations" :key="index" class="flex flex-wrap items-center gap-x-2">
                    <span class="data-table__muted">{{ destination.address }}</span>
                    <va-chip v-if="destination.waiting" size="small" color="warning">{{ $t('organization.emailAccounts.waitingForConfirmation') }}</va-chip>
                    <va-button
                      v-if="forwarder.destinations.length > 1"
                      preset="plain"
                      color="danger"
                      size="small"
                      icon="close"
                      :title="$t('common.remove')"
                      :aria-label="$t('common.remove')"
                      @click="removeDestination(forwarder.id, destination.address)"
                    />
                  </div>
                  <div v-if="forwarder.status === 'pending' || forwarder.status === 'failed'">
                    <va-chip v-if="forwarder.status === 'pending'" size="small">{{ $t('organization.emailAccounts.forwarderPending') }}</va-chip>
                    <va-chip v-else size="small" color="danger">{{ $t('organization.emailAccounts.forwarderFailed') }}</va-chip>
                  </div>
                </div>
              </td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <va-button
                    preset="plain"
                    color="danger"
                    icon="delete"
                    :title="$t('common.delete')"
                    :aria-label="$t('common.delete')"
                    @click="showRemoveEmailForwarderModal(forwarder)"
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

  <va-modal v-model="showAddEmailForwarder" no-padding no-dismiss>
    <template #content>
      <va-card-title>{{ $t('organization.emailAccounts.addForwarderDestination') }}</va-card-title>
      <va-card-content>
        <form @submit.prevent="addEmailForwarder">
          <p class="mb-3">
            {{ $t('organization.emailAccounts.forwardersDesc') }}
          </p>
          <va-select v-model="add.forwarder"
            immediateValidation
            :options="emailForwarders"
            class="mb-3"
            text-by="text"
            value-by="value"
            :error="$page.props.errors.forwarder"
            :error-messages="$page.props.errors.forwarder"
            :label="$t('organization.emailAccounts.forwarderEmailAddress')"
            :placeholder="$t('organization.emailAccounts.forwarderEmailPlaceholder')" />
          <va-input v-model="add.new_forwarder"
            immediateValidation
            v-if="add.forwarder == 'new'"
            :error="$page.props.errors.new_forwarder"
            :error-messages="$page.props.errors.new_forwarder"
            class="mb-3"
            :label="$t('organization.emailAccounts.email')">
            <template #append>
              <va-chip v-if="domains.length == 1" shadow class="mb-2 mr-2" color="primary">@{{ domains[0].text }}</va-chip>
              <va-select v-model="add.domain"
                immediateValidation
                v-else-if="domains.length > 1"
                :options="domains"
                text-by="text"
                value-by="value"
                :label="$t('organization.emailAccounts.domain')"
                :error="$page.props.errors.domain"
                :error-messages="$page.props.errors.domain">
                <template #prepend>
                  <va-chip shadow color="primary">@</va-chip>
                </template>
              </va-select>
            </template>
          </va-input>
          <va-input v-model="add.destination"
            immediateValidation
            class="mb-3"
            type="email"
            :label="$t('organization.emailAccounts.destinationEmailAddress')"
            :messages="$t('organization.emailAccounts.destinationMessage')"
            placeholder="bob@email.com"
            :error="$page.props.errors.destination"
            :error-messages="$page.props.errors.destination" />
          <div class="row justify-end">
            <va-button color="backgroundSecondary" class="mr-3">{{ $t('common.cancel') }}</va-button>
            <va-button type="submit" :disabled="add.processing">{{ $t('organization.emailAccounts.addForwarder') }}</va-button>
          </div>
        </form>
      </va-card-content>
    </template>
  </va-modal>
  <va-modal v-model="showRemoveEmailForwarder" hide-default-actions :title="$t('organization.emailAccounts.removeForwarderTitle', { email: removeEmailForwarder })"
    :message="$t('organization.emailAccounts.removeForwarderMessage', { email: removeEmailForwarder })">
    <template #footer>
      <va-button color="backgroundSecondary" @click="showRemoveEmailForwarder = !showRemoveEmailForwarder">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button color="danger"
        @click="remove.delete('/settings/email/forwarders/'+removeEmailForwarderId); showRemoveEmailForwarder = !showRemoveEmailForwarder">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(EmailAccountsLayout, () => page))
  },
  props: {
    forwarders: Object,
    domains: Object,
    default_domain: Number,
    errors: Object
  },
  data () {
    const emailForwarders = []
    let num = 0
    Object.values(this.forwarders).forEach((forwarder) => {
      emailForwarders[num] = {
        text: forwarder.address,
        value: forwarder.id
      }
      num++
    })

    emailForwarders[num] = {
      text: this.$t('organization.emailAccounts.createNewEmail'),
      value: 'new'
    }

    return {
      curPageValue: 1,
      pageSize: 10,
      search: '',
      emailForwarders,
      showAddEmailForwarder: false,
      removeEmailForwarder: '',
      removeEmailForwarderId: null,
      showRemoveEmailForwarder: false,
      createEmail: false,
      add: useForm({
        forwarder: '',
        new_forwarder: '',
        domain: this.default_domain,
        destination: ''
      }),
      remove: useForm({})
    }
  },
  watch: {
    // A new search starts on its first page, which always exists
    search () {
      this.curPageValue = 1
    },
    // A page that has no forwarders left (the last one on it was removed) goes back to the last page that has
    pages (value) {
      if (this.curPageValue > Math.max(1, value)) {
        this.curPageValue = Math.max(1, value)
      }
    }
  },
  computed: {
    // Every forwarder whose address, or one of its destinations, has the search in it
    filteredForwarders () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.forwarders
      }

      return this.forwarders.filter((forwarder) => [forwarder.address, ...forwarder.destinations.map((destination) => destination.address)]
        .some((value) => (value ?? '').toLowerCase().includes(search)))
    },
    pages () {
      return Math.ceil(this.filteredForwarders.length / this.pageSize)
    },
    pagedForwarders () {
      const start = (this.curPageValue - 1) * this.pageSize
      return this.filteredForwarders.slice(start, start + this.pageSize)
    },
    newEmailForwarder () {
      if (this.add.forwarder === 'new') {
        return true
      } else {
        return false
      }
    }
  },
  methods: {
    showRemoveEmailForwarderModal (forwarder) {
      this.removeEmailForwarder = forwarder.address
      this.removeEmailForwarderId = forwarder.id
      this.showRemoveEmailForwarder = true
    },
    removeDestination (forwarderId, destination) {
      this.remove.delete('/settings/email/forwarders/' + forwarderId + '/destinations/' + encodeURIComponent(destination))
    },
    addEmailForwarder () {
      this.add.clearErrors('forwarder', 'destination')
      this.add.post('/settings/email/forwarders', {
        onSuccess: () => {
          this.add.reset('forwarder', 'new_forwarder', 'destination')
          this.showAddEmailForwarder = false
        }
      })
    }
  }
}
</script>
