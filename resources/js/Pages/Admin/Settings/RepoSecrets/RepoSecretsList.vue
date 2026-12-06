<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from '../SettingsLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.repoSecrets.repoSecrets') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <p class="data-table__muted m-0">{{ $t('admin.repoSecrets.registryCount', repo_secrets.length) }}</p>
    <div class="list-toolbar__actions">
      <va-button id="massMigrate" preset="secondary" border-color="primary" icon="swap_horiz" :disabled="repo_secrets.length < 2" @click="showMassMigrate = !showMassMigrate">{{ $t('admin.repoSecrets.massMigrate') }}</va-button>
      <va-button id="createRepoSecret" icon="add" @click="showAddRepoSecret = !showAddRepoSecret">{{ $t('admin.repoSecrets.addRepoSecret') }}</va-button>
    </div>
  </div>

  <div v-if="repo_secrets.length === 0" class="data-table-empty">
    <va-icon name="inventory_2" size="2rem" />
    <div>{{ $t('admin.repoSecrets.noRegistries') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('admin.repoSecrets.name') }}</th>
          <th>{{ $t('admin.repoSecrets.type') }}</th>
          <th>{{ $t('admin.repoSecrets.registry') }}</th>
          <th>{{ $t('admin.repoSecrets.authRequired') }}</th>
          <th class="data-table__number">{{ $t('admin.repoSecrets.usedBy', { count: '' }) }}</th>
          <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="repo_secret in repo_secrets" :key="repo_secret.id">
          <td>
            <div class="data-table__person">
              <entity-tile icon="inventory_2" size="2.25rem" />
              <span class="data-table__name">{{ repo_secret.name }}</span>
            </div>
          </td>
          <td>
            <va-chip size="small" outline color="textSecondary">{{ typeLabel(repo_secret.type) }}</va-chip>
          </td>
          <td class="data-table__muted">{{ repo_secret.registry }}</td>
          <td>
            <va-chip v-if="repo_secret.has_auth" size="small" color="success" icon="lock">{{ $t('admin.repoSecrets.authRequired') }}</va-chip>
            <va-chip v-else size="small" outline color="textSecondary" icon="public">{{ $t('admin.repoSecrets.publicRegistry') }}</va-chip>
          </td>
          <td class="data-table__number">{{ repo_secret.version_count }}</td>
          <td class="data-table__shrink">
            <div class="data-table__actions">
              <va-button
                preset="plain"
                color="danger"
                icon="delete"
                :disabled="!repo_secret.can_delete"
                :title="repo_secret.can_delete ? $t('common.delete') : $t('admin.repoSecrets.inUse')"
                :aria-label="repo_secret.can_delete ? $t('common.delete') : $t('admin.repoSecrets.inUse')"
                @click="showRemoveRepoSecretModal(repo_secret)"
              />
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-modal v-model="showAddRepoSecret" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/settings/repo-secrets', { onSuccess: () => { showAddRepoSecret = false; form.reset() } })">
        <va-card-title class="m-0"> {{ $t('admin.repoSecrets.addRepoSecret') }} </va-card-title>
        <va-card-content class="m-0">
          <va-select
            v-model="form.type"
            immediateValidation
            id="type"
            required-mark
            :label="$t('admin.repoSecrets.type')"
            class="mb-3"
            :options="types"
            text-by="text"
            value-by="value"
            :error="$page.props.errors.type"
            :error-messages="$page.props.errors.type" />
          <va-input v-model="form.name"
            immediateValidation
            id="name"
            required-mark
            :label="$t('admin.repoSecrets.name')"
            class="mb-3"
            :messages="$t('admin.repoSecrets.nameMessage')"
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name" />
          <va-input v-model="form.registry"
            immediateValidation
            id="registry"
            required-mark
            :label="$t('admin.repoSecrets.registry')"
            class="mb-3"
            :messages="$t('admin.repoSecrets.registryMessage')"
            :error="$page.props.errors.registry"
            :error-messages="$page.props.errors.registry" />
          <va-input v-model="form.username"
            immediateValidation
            id="username"
            :label="$t('admin.repoSecrets.username')"
            :messages="$t('admin.repoSecrets.usernameMessage')"
            class="mb-3"
            :error="$page.props.errors.username"
            :error-messages="$page.props.errors.username" />
          <va-input v-model="form.password"
            type="password"
            immediateValidation
            id="password"
            :label="$t('admin.repoSecrets.password')"
            class="mb-3"
            :messages="$t('admin.repoSecrets.passwordMessage')"
            :error="$page.props.errors.password"
            :error-messages="$page.props.errors.password" />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="form.processing" id="submit" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal v-model="showMassMigrate" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="migrateForm.post('/admin/settings/repo-secrets/mass-migrate', { onSuccess: () => { showMassMigrate = false; migrateForm.reset() } })">
        <va-card-title class="m-0"> {{ $t('admin.repoSecrets.massMigrateTitle') }} </va-card-title>
        <va-card-content class="m-0">
          <p class="mb-3">{{ $t('admin.repoSecrets.massMigrateDescription') }}</p>
          <va-select
            v-model="migrateForm.from_id"
            :label="$t('admin.repoSecrets.migrateFrom')"
            id="from_id"
            class="mb-3"
            immediateValidation
            :options="repo_secrets"
            text-by="name"
            value-by="id"
            :error="$page.props.errors.from_id"
            :error-messages="$page.props.errors.from_id" />
          <va-select
            v-model="migrateForm.to_id"
            :label="$t('admin.repoSecrets.migrateTo')"
            id="to_id"
            class="mb-3"
            immediateValidation
            :options="migrateToOptions"
            text-by="name"
            value-by="id"
            :error="$page.props.errors.to_id"
            :error-messages="$page.props.errors.to_id" />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="migrateForm.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="migrateForm.processing" id="submitMigrate" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal v-model="showRemoveRepoSecret" hide-default-actions :title="$t('admin.repoSecrets.removeTitle', { name: removeRepoSecretName })"
    :message="$t('admin.repoSecrets.removeMessage', { name: removeRepoSecretName })">
    <template #footer>
      <va-button color="backgroundSecondary" @click="showRemoveRepoSecret = false">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/admin/settings/repo-secrets/' + removeRepoSecretId); showRemoveRepoSecret = false">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(SettingsLayout, () => page))
  },
  props: {
    repo_secrets: Array,
    errors: Object
  },
  data () {
    return {
      showAddRepoSecret: false,
      showMassMigrate: false,
      showRemoveRepoSecret: false,
      removeRepoSecretId: null,
      removeRepoSecretName: '',
      types: [
        { value: 'image', text: this.$t('admin.repoSecrets.typeImage') },
        { value: 'helm', text: this.$t('admin.repoSecrets.typeHelm') },
        { value: 'both', text: this.$t('admin.repoSecrets.typeBoth') }
      ],
      form: useForm({
        type: 'image',
        name: '',
        registry: '',
        username: '',
        password: ''
      }),
      migrateForm: useForm({
        from_id: null,
        to_id: null
      }),
      remove: useForm({})
    }
  },
  computed: {
    migrateToOptions () {
      const from = this.repo_secrets.find(s => s.id === this.migrateForm.from_id)
      if (!from) return this.repo_secrets
      return this.repo_secrets.filter(s => s.type === from.type && s.id !== from.id)
    }
  },
  methods: {
    showRemoveRepoSecretModal (repo_secret) {
      this.removeRepoSecretId = repo_secret.id
      this.removeRepoSecretName = repo_secret.name
      this.showRemoveRepoSecret = true
    },
    typeLabel (type) {
      const found = this.types.find(t => t.value === type)
      return found ? found.text : type
    }
  }
}
</script>
