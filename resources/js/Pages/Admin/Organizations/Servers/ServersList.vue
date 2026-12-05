<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import OrganizationLayout from '../OrganizationLayout.vue'
import { useForm } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ organization.name }} {{ $t('admin.servers.servers') }} - Control Panel</title>
  </Head>

  <div v-if="org_servers.length === 0" class="data-table-empty">
    <va-icon name="dns" size="2rem" />
    <div>{{ $t('admin.organizations.noServers') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable" id="serversList">
      <thead>
        <tr>
          <th>{{ $t('admin.servers.name') }}</th>
          <th>{{ $t('admin.servers.type') }}</th>
          <th>{{ $t('admin.servers.backupServer') }}</th>
          <th class="data-table__shrink"></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="server in org_servers" :key="server.id" :id="'server-' + server.id">
          <td>
            <div class="data-table__person">
              <entity-tile icon="dns" size="2.25rem" />
              <span class="data-table__name">{{ server.name }}</span>
            </div>
          </td>
          <td class="data-table__muted">{{ server.type }}</td>
          <td>
            <span v-if="server.backup_server_name">{{ server.backup_server_name }}</span>
            <span v-else class="data-table__muted">{{ $t('admin.servers.none') }}</span>
          </td>
          <td>
            <div class="data-table__actions">
              <va-button :id="'edit-server-' + server.id" preset="secondary" size="small" icon="edit" @click="openEditModal(server)">{{ $t('common.edit') }}</va-button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-modal
    v-model="showEditModal"
    :title="$t('admin.servers.editBackupServer')"
    :ok-text="$t('common.save')"
    :cancel-text="$t('common.cancel')"
    size="small"
    @ok="submitEdit"
  >
    <p class="mb-4 va-text-secondary">{{ selectedServer?.name }}</p>
    <va-select
      v-model="editForm.backup_server_id"
      id="backupServer"
      class="w-full"
      :label="$t('admin.servers.backupServer')"
      :options="backupOptions"
      text-by="name"
      value-by="id"
      clearable
      :error="!!$page.props.errors.backup_server_id"
      :error-messages="$page.props.errors.backup_server_id"
    />
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(OrganizationLayout, () => page))
  },
  props: {
    organization: Object,
    org_servers: Array,
    backup_servers: Array
  },
  data () {
    return {
      showEditModal: false,
      selectedServer: null,
      editForm: useForm({
        backup_server_id: null
      })
    }
  },
  computed: {
    // A server is backed up by a backup server of its own type
    backupOptions () {
      return this.backup_servers.filter(server => server.type === this.selectedServer?.type)
    }
  },
  methods: {
    openEditModal (server) {
      this.selectedServer = server
      this.editForm.backup_server_id = server.backup_server_id ?? null
      this.showEditModal = true
    },
    submitEdit () {
      this.editForm.put(
        '/admin/organizations/' + this.organization.id + '/servers/' + this.selectedServer.id,
        {
          preserveScroll: true,
          onSuccess: () => {
            this.showEditModal = false
          },
          onError: () => {
            // Keep the modal open so the reason is visible
            this.showEditModal = true
          }
        }
      )
    }
  }
}
</script>
