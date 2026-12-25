<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import ServerLayout from './ServerLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.servers.server') }} - Control Panel</title>
  </Head>
  <div class="server-edit__confirm mb-4" v-if="server.status != 'active' && can.activate">
    <Link :href="'/admin/server/servers/'+server.id+'/confirm'"><va-button>{{ $t('admin.servers.confirmServerSettings') }}</va-button></Link>
  </div>
  <va-alert
    v-else-if="server.status != 'active' && !can.activate"
    color="info"
    icon="info"
    outline
    class="mb-4"
  >
    {{ $t('admin.servers.runTestInstructions') }}
  </va-alert>
  <va-alert
    v-if="server.description.general"
    color="info"
    outline
    class="mb-4"
  >
    <template #icon>
      <VaIcon
        name="info"
        color="info"
      />
    </template>
    <h5 class="va-h5">{{ $t('admin.servers.setupInstructions') }}</h5>
    <p v-for="(paragraph, index) in server.description.general" :key="index"
      class="py-1">
      {{ paragraph }}
    </p>
  </va-alert>
  <form @submit.prevent="form.put('/admin/server/servers/'+server.id)">
    <settings-section icon="info" :title="$t('admin.servers.details')">
      <dl class="settings-facts">
        <template v-if="server.app_instance">
          <dt>{{ $t('admin.servers.appInstance') }}</dt>
          <dd><Link :href="'/admin/organizations/'+server.app_instance.organization_id+'/apps/'+server.app_instance.id">{{ server.app_instance.label }}</Link></dd>
        </template>
        <dt>{{ $t('admin.servers.type') }}</dt>
        <dd>{{ server.type }}</dd>
        <dt>{{ $t('admin.servers.interface') }}</dt>
        <dd>{{ server.interface }}</dd>
      </dl>
    </settings-section>

    <settings-section icon="dns" :title="$t('admin.servers.serverConnectionInfo')">
      <va-input v-model="form.name"
        :label="$t('admin.servers.serverName')"
        id="name"
        class="full-width"
        immediateValidation
        :error="$page.props.errors.name"
        :error-messages="$page.props.errors.name"
      />
      <div class="settings-section__row">
        <va-input v-model="form.host"
          :label="$t('admin.servers.host')"
          :messages="server.description.host"
          id="host"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.host"
          :error-messages="$page.props.errors.host"
        />
        <va-input v-model="form.address"
          :label="$t('admin.servers.address')"
          :messages="server.description.address"
          id="address"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.address"
          :error-messages="$page.props.errors.address"
        />
      </div>
      <div class="settings-section__row">
        <va-input v-model="form.ip"
          :label="$t('admin.servers.ip')"
          :messages="server.description.ip"
          id="ip"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.ip"
          :error-messages="$page.props.errors.ip"
        />
        <va-input v-model="form.internal_address"
          :label="$t('admin.servers.internalAddress')"
          :messages="server.description.internal_address"
          id="internalAddress"
          class="full-width"
          immediateValidation
          :error="$page.props.errors.internal_address"
          :error-messages="$page.props.errors.internal_address"
        />
      </div>
      <va-textarea v-model="form.ca_cert"
        :label="$t('admin.servers.caCert')"
        :messages="server.description.ca_cert"
        id="caCert"
        class="full-width"
        min-rows="3"
        immediateValidation
        :error="$page.props.errors.ca_cert"
        :error-messages="$page.props.errors.ca_cert"
      />
    </settings-section>

    <settings-section icon="lock" :title="$t('admin.servers.credentials')" :description="$t('admin.servers.credentialsDescription')">
      <va-input v-model="form.api_key"
        :label="$t('admin.servers.apiKey')"
        :messages="server.description.api_key"
        :placeholder="server.has_api_key ? $t('admin.servers.leaveBlankToKeep') : ''"
        id="apiKey"
        class="full-width"
        immediateValidation
        :error="$page.props.errors.api_key"
        :error-messages="$page.props.errors.api_key"
      />
      <va-input v-model="form.api_secret"
        :label="$t('admin.servers.apiSecret')"
        :messages="server.description.api_secret"
        :placeholder="server.has_api_secret ? $t('admin.servers.leaveBlankToKeep') : ''"
        id="apiSecret"
        class="full-width"
        immediateValidation
        :error="$page.props.errors.api_secret"
        :error-messages="$page.props.errors.api_secret"
      />
    </settings-section>

    <settings-section icon="backup" :title="$t('admin.servers.usage')" :description="$t('admin.servers.usageDescription')">
      <va-select v-if="['database', 'sso'].includes(server.type)"
        v-model="form.app_servers"
        :label="$t('admin.servers.appServers')"
        id="appServers"
        :options="app_server_options"
        :messages="server.type === 'database' ? $t('admin.servers.appServersDatabase') : $t('admin.servers.appServersSso')"
        multiple
        value-by="id"
        class="full-width"
        text-by="name"
        :required-mark="server.type === 'database'"
        :error="!!$page.props.errors.app_servers"
        :error-messages="$page.props.errors.app_servers"
      />
      <va-select v-model="form.default_backup_server"
        :label="$t('admin.servers.defaultBackupServer')"
        :messages="$t('admin.servers.defaultBackupServerHelp')"
        id="defaultBackupServer"
        :options="backup_servers"
        immediateValidation
        value-by="id"
        class="full-width"
        text-by="name"
        :error="$page.props.errors.default_backup_server"
        :error-messages="$page.props.errors.default_backup_server"
      />
      <va-checkbox v-model="form.is_backup_server"
        :label="$t('admin.servers.isBackupServer')"
        :messages="$t('admin.servers.isBackupServerHelp')"
        id="isBackupServer"
        immediateValidation
        :error="$page.props.errors.is_backup_server"
        :error-messages="$page.props.errors.is_backup_server"
      />
    </settings-section>

    <settings-section v-if="has_volumes" icon="storage" :title="$t('admin.servers.volumes')" :description="$t('admin.servers.volumeSizingDescription')">
      <va-select
        id="volumeSizing"
        v-model="volumeSizing"
        :options="sizingOptions"
        value-by="value"
        text-by="text"
        clearable
        :label="$t('admin.volumes.sizing_label')"
        :placeholder="$t('admin.servers.volumeSizingDefault')"
        :error="!!$page.props.errors['settings.volume_sizing']"
        :error-messages="$page.props.errors['settings.volume_sizing']"
      />
    </settings-section>

    <settings-section icon="tune" :title="$t('admin.servers.settings')" :description="server.description.settings || ''">
      <div v-for="(setting, index) in settings" :key="index" class="server-edit__setting">
        <va-input v-model="settings[index]['name']"
          :label="$t('admin.plans.name')"
          class="full-width"
          immediateValidation
          @change="updateSettings()"
          :error="!!$page.props.errors.settings"
          :error-messages="$page.props.errors.settings"
          />
        <va-input v-model="settings[index]['value']"
          :label="$t('admin.plans.value')"
          class="full-width"
          immediateValidation
          @change="updateSettings()"
          :error="!!$page.props.errors.settings"
          :error-messages="$page.props.errors.settings"
          >
          <template #append>
            <va-icon name="entypo-cancel" color="danger" style="cursor:pointer" @click="removeSetting(index)" />
          </template>
        </va-input>
      </div>
      <div>
        <va-button type="button" preset="secondary" icon="add" @click="addNewSetting()">{{ $t('admin.servers.addSetting') }}</va-button>
      </div>
    </settings-section>

    <settings-footer>
      <va-button type="button"
        id="testSettings"
        preset="secondary"
        :disabled="!can.test_settings || testForm.processing"
        :loading="testForm.processing"
        @click="testForm.post('/admin/server/servers/'+server.id+'/test-settings')"
      >
        {{ $t('admin.servers.testSettings') }}
      </va-button>
      <va-button type="submit"
        id="submit"
        :disabled="form.processing"
        :loading="form.processing"
      >
        {{ $t('common.update') }}
      </va-button>
    </settings-footer>
  </form>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(ServerLayout, () => page))
  },
  props: {
    interfaces: Object,
    server: Object,
    errors: Object,
    can: Object,
    backup_servers: Object,
    has_volumes: {
      type: Boolean,
      default: false
    },
    app_server_options: {
      type: Array,
      default: () => []
    }
  },
  data () {
    const settings = []

    if (typeof this.server.settings === 'object') {
      for (const [name, value] of Object.entries(this.server.settings)) {
        settings.push({
          name,
          value
        })
      }
    }

    return {
      settings,
      server_types: [
        { value: 'web', text: this.$t('admin.servers.web') },
        { value: 'database', text: this.$t('admin.servers.database') },
        { value: 'email', text: this.$t('admin.servers.email') }
      ],
      form: useForm({
        name: this.server.name,
        host: this.server.host,
        address: this.server.address,
        ip: this.server.ip,
        internal_address: this.server.internal_address,
        default_database_server: this.server.default_database_server,
        default_email_server: this.server.default_email_server,
        default_web_server: this.server.default_web_server,
        settings: this.server.settings,
        ca_cert: this.server.ca_cert,
        // Secrets are never sent from the backend after saving — these
        // start blank; submitting blank means "leave unchanged".
        api_key: '',
        api_secret: '',
        default_backup_server: this.server.default_backup_server,
        is_backup_server: this.server.is_backup_server,
        app_servers: this.server.app_servers ?? []
      }),
      testForm: useForm({})
    }
  },
  computed: {
    sizingOptions () {
      return [
        { value: 'quota', text: this.$t('admin.volumes.sizing_quota') },
        { value: 'usage', text: this.$t('admin.volumes.sizing_usage') }
      ]
    },
    // Kept with the other settings, as `volume_sizing`, so the free-form list shows it too
    volumeSizing: {
      get () {
        return this.settings.find((setting) => setting.name === 'volume_sizing')?.value ?? null
      },
      set (value) {
        const index = this.settings.findIndex((setting) => setting.name === 'volume_sizing')

        if (!value) {
          if (index >= 0) { this.removeSetting(index) }
        } else if (index >= 0) {
          this.settings[index].value = value
        } else {
          this.settings.push({ name: 'volume_sizing', value })
        }

        this.updateSettings()
      }
    }
  },
  methods: {
    addNewSetting () {
      this.settings.push({
        name: '',
        value: ''
      })
    },
    updateSettings () {
      const settings = {}
      this.settings.forEach((setting) => {
        settings[setting.name] = setting.value
      })

      this.form.settings = settings
    },
    removeSetting (index) {
      const setting = this.settings[index]
      delete this.form.settings[setting.name]
      this.settings.splice(index, 1)
    }
  }
}
</script>

<style lang="scss">
  .server-edit__confirm {
    display: flex;
    justify-content: flex-end;
  }

  .server-edit__setting {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;

    @media (min-width: 768px) {
      grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
    }
  }
</style>
