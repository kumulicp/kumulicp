<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link, useForm } from '@inertiajs/vue3'
import axios from 'axios'

</script>

<template>
  <Head>
    <title>{{ $t('admin.servers.servers') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.servers.servers')"
      :subtitle="$t('admin.servers.serverCount', servers.length)"
      icon="dns"
    >
      <template #actions>
        <list-search v-if="servers.length > 0" v-model="search" />
        <va-button id="addServer" icon="add" @click="showAddServer = !showAddServer">{{ $t('admin.servers.addServer') }}</va-button>
      </template>
    </settings-header>

    <va-card-content>
      <div v-if="servers.length === 0" class="data-table-empty">
        <va-icon name="dns" size="2rem" />
        <div>{{ $t('admin.servers.noServers') }}</div>
      </div>
      <div v-else-if="filteredServers.length === 0" class="data-table-empty">
        <va-icon name="search_off" size="2rem" />
        <div>{{ $t('common.noMatches') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('admin.servers.name') }}</th>
              <th>{{ $t('admin.servers.type') }}</th>
              <th>{{ $t('admin.servers.host') }}</th>
              <th>{{ $t('admin.servers.status') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="server in pagedServers" :key="'server' + server.id">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="dns" size="2.25rem" />
                  <Link :href="'/admin/server/servers/'+server.id" class="data-table__name">{{ server.name }}</Link>
                </div>
              </td>
              <td>
                <va-chip size="small" outline color="textSecondary">{{ server.type }}</va-chip>
              </td>
              <td class="data-table__muted">{{ server.host }}</td>
              <td><status-chip :status="server.status" /></td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <Link :href="'/admin/server/servers/'+server.id">
                    <va-button
                      preset="plain"
                      icon="edit"
                      :title="$t('common.edit')"
                      :aria-label="$t('common.edit')"
                    />
                  </Link>
                  <va-button
                    :id="'delete'+server.id"
                    class="delete-server"
                    preset="plain"
                    color="danger"
                    icon="delete"
                    :disabled="server.status !== 'inactive'"
                    :title="server.status === 'inactive' ? $t('common.delete') : $t('admin.servers.cantRemove')"
                    :aria-label="server.status === 'inactive' ? $t('common.delete') : $t('admin.servers.cantRemove')"
                    @click="showRemoveServerModal(server)"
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

  <va-modal v-model="showAddServer" no-outside-dismiss no-padding>
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/server/servers')">
        <va-card-title>{{ $t('admin.servers.addServer') }}</va-card-title>
        <va-card-content>
          <va-input v-model="form.name"
            id="name"
            required-mark
            immediateValidation
            :label="$t('admin.servers.serverName')"
            class="mb-3"
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name"
          />
          <va-select v-model="form.type"
            id="type"
            :options="server_types"
            required-mark
            immediateValidation
            value-by="value"
            text-by="text"
            :label="$t('admin.servers.type')"
            class="mb-3"
            @update:modelValue="form.interface = ''"
            :error="$page.props.errors.type"
            :error-messages="$page.props.errors.type"
          />
          <va-select v-model="form.interface"
            id="interface"
            :options="interfaces[form.type]"
            required-mark
            immediateValidation
            :label="$t('admin.servers.serverInterface')"
            class="mb-3"
            :error="$page.props.errors.interface"
            :error-messages="$page.props.errors.interface"
          />
          <va-select v-model="form.location"
            id="interface"
            :options="locations"
            required-mark
            immediateValidation
            :label="$t('admin.servers.serverLocation')"
            class="mb-3"
            value-by="value"
            text-by="text"
            :error="$page.props.errors.location"
            :error-messages="$page.props.errors.location"
          />
          <va-select v-if="form.location == 'internal'" v-model="form.app"
            id="interface"
            :options="applications"
            required-mark
            immediateValidation
            :label="$t('admin.servers.application')"
            class="mb-3"
            value-by="value"
            text-by="text"
            :error="$page.props.errors.app"
            :error-messages="$page.props.errors.app"
            @update:model-value="getPlans()"
          />
          <va-select v-if="form.location == 'internal'" v-model="form.plan"
            id="interface"
            :options="plans"
            required-mark
            immediateValidation
            :label="$t('admin.servers.plan')"
            class="mb-3"
            value-by="value"
            text-by="text"
            :error="$page.props.errors.plan"
            :error-messages="$page.props.errors.plan"
          />
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" id="submit" class="mr-2 mb-2" :disabled="form.processing">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal v-model="showRemoveServer" hide-default-actions :title="$t('admin.servers.removeTitle', { name: removeServer.name })"
    :message="$t('admin.servers.removeMessage', { name: removeServer.name })">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/admin/server/servers/' + removeServer.id); showRemoveServer = !showRemoveServer">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    interfaces: Object,
    servers: Object,
    applications: Object,
    errors: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 20,
      search: '',
      showAddServer: false,
      showRemoveServer: false,
      removeServer: {},
      server_types: [
        { value: 'web', text: this.$t('admin.servers.web') },
        { value: 'database', text: this.$t('admin.servers.database') },
        { value: 'email', text: this.$t('admin.servers.email') },
        { value: 'sso', text: this.$t('admin.servers.sso') }
      ],
      locations: [
        { value: 'external', text: this.$t('admin.servers.external') },
        { value: 'internal', text: this.$t('admin.servers.internal') }
      ],
      plans: [],
      form: useForm({
        name: '',
        type: 'web',
        interface: '',
        location: 'external',
        app: '',
        plan: ''
      }),
      remove: useForm({})
    }
  },
  computed: {
    // Every server whose name, type, host or status has the search in it
    filteredServers () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.servers
      }

      return this.servers.filter((server) => [server.name, server.type, server.host, server.status]
        .some((value) => (value ?? '').toLowerCase().includes(search)))
    },
    pages () {
      return Math.ceil(this.filteredServers.length / this.pageSize)
    },
    pagedServers () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.filteredServers.slice(start, start + this.pageSize)
    }
  },
  watch: {
    // A new search starts on its first page, which always exists
    search () {
      this.curPageValue = 1
    },
    // So does a list that got shorter (the last server on a page was removed)
    pages (value) {
      if (this.curPageValue > Math.max(1, value)) {
        this.curPageValue = Math.max(1, value)
      }
    }
  },
  methods: {
    showRemoveServerModal (server) {
      this.removeServer = server
      this.showRemoveServer = true
    },
    getPlans () {
      this.plan = ''
      const vueState = this
      axios.get('/admin/apps/' + this.form.app + '/plans/retrieve')
        .then(function (response) {
          vueState.plans = response.data
        })
    }
  }
}
</script>
