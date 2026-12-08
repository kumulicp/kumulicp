<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import { Link } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'

</script>
<template>
  <Head>
    <title>{{ $t('admin.servers.server') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="server.name" :subtitle="server.type ?? ''" icon="dns">
      <template #actions>
        <Link v-if="!server.default && server.status == 'active'" :href="'/admin/server/servers/'+server.id+'/set_default'">
          <va-button preset="secondary" border-color="primary" icon="star">{{ $t('admin.servers.setDefaultServer') }}</va-button>
        </Link>
        <Link :href="'/admin/server/servers/'+server.id+'/edit'">
          <va-button icon="edit">{{ $t('admin.servers.editServer') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <settings-section icon="dns" :title="$t('admin.servers.serverTitle', { name: server.name })">
        <dl class="settings-facts">
          <template v-if="server.app_instance">
            <dt>{{ $t('admin.servers.appInstance') }}</dt>
            <dd><Link :href="'/admin/organizations/'+server.app_instance.organization_id+'/apps/'+server.app_instance.id">{{ server.app_instance.label }}</Link></dd>
          </template>
          <dt>{{ $t('admin.servers.serverName') }}</dt>
          <dd>{{ server.name }}</dd>
          <dt>{{ $t('admin.servers.type') }}</dt>
          <dd>{{ server.type || '—' }}</dd>
          <dt>{{ $t('admin.servers.host') }}</dt>
          <dd class="font-mono">{{ server.host || '—' }}</dd>
          <dt>{{ $t('admin.servers.address') }}</dt>
          <dd class="font-mono">{{ server.address || '—' }}</dd>
          <dt>{{ $t('admin.servers.ip') }}</dt>
          <dd class="font-mono">{{ server.ip || '—' }}</dd>
          <dt>{{ $t('admin.servers.internalAddress') }}</dt>
          <dd class="font-mono">{{ server.internal_address || '—' }}</dd>
        </dl>
      </settings-section>

      <settings-section icon="vpn_key" :title="$t('admin.servers.credentials')">
        <dl class="settings-facts">
          <dt>{{ $t('admin.servers.apiKey') }}</dt>
          <dd>{{ server.has_api_key ? '••••••••••••••••' : '—' }}</dd>
          <dt>{{ $t('admin.servers.apiSecret') }}</dt>
          <dd>••••••••••••••••</dd>
        </dl>
      </settings-section>

      <settings-section
        v-if="server.default_web_server == 1 || server.default_database_server == 1 || server.default_email_server == 1"
        icon="star"
        :title="$t('admin.servers.defaultFor')"
      >
        <div class="data-table__chips">
          <va-chip v-if="server.default_web_server == 1" size="small" color="success" icon="check">{{ $t('admin.servers.defaultWebServer') }}</va-chip>
          <va-chip v-if="server.default_database_server == 1" size="small" color="success" icon="check">{{ $t('admin.servers.defaultDatabaseServer') }}</va-chip>
          <va-chip v-if="server.default_email_server == 1" size="small" color="success" icon="check">{{ $t('admin.servers.defaultEmailServer') }}</va-chip>
        </div>
      </settings-section>

      <settings-section v-if="volumes" icon="storage" :title="$t('admin.servers.volumes')" :description="$t('admin.servers.volumesDescription')">
        <dl class="settings-facts">
          <dt>{{ $t('admin.volumes.sizing_label') }}</dt>
          <dd>
            {{ $t('admin.volumes.sizing_' + volumes.effective) }}
            <span v-if="!volumes.own" class="va-text-secondary">({{ $t('admin.servers.volumeSizingDefault') }})</span>
          </dd>
        </dl>
        <p v-if="!volumes.problems.length" class="data-table__muted m-0 mt-3">{{ $t('admin.servers.volumesNoProblems') }}</p>
        <ul v-else class="mt-3">
          <li v-for="(problem, index) in volumes.problems" :key="index" class="mb-2">
            <Link :href="problem.url">{{ problem.app }}</Link>
            <span class="va-text-secondary"> ({{ problem.organization }}) · {{ $t(problem.volume) }}</span>
            <div>{{ problem.problem }}</div>
          </li>
          <li v-if="volumes.more > 0" class="va-text-secondary">{{ $t('admin.servers.volumesMore', { count: volumes.more }) }}</li>
        </ul>
      </settings-section>

      <settings-section icon="tune" :title="$t('admin.servers.settings')">
        <p v-if="!server.settings || !Object.keys(server.settings).length" class="data-table__muted m-0">—</p>
        <dl v-else class="settings-facts">
          <template v-for="(setting, name) in server.settings" :key="name">
            <dt>{{ name }}</dt>
            <dd class="font-mono">{{ setting }}</dd>
          </template>
        </dl>
      </settings-section>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    server: Object,
    volumes: { type: Object, default: null }
  }
}
</script>
