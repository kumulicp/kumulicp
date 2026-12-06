<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import { Link } from '@inertiajs/vue3'
import AppsLayout from './AppsLayout.vue'
import ChangeSummary from '@/components/updates/ChangeSummary.vue'
import SettingsSection from '@/components/SettingsSection.vue'

</script>
<template>
  <Head>
    <title>{{ $t('admin.apps.pageTitleShort') }} - Control Panel</title>
  </Head>
  <va-alert v-if="updates.length > 0" id="outOfDate" color="warning" icon="warning" class="mb-4">
    <div>{{ $t('admin.updates.appOutOfDate', { aspects: updates.map(update => update.label).join(', ') }) }}</div>
    <div v-for="change in changes" :key="change ? change.id : 'none'">
      <ChangeSummary :change="change" />
    </div>
  </va-alert>

  <settings-section icon="info" :title="$t('admin.apps.details')" :description="$t('admin.apps.instanceDetailsDescription')">
    <dl class="settings-facts">
      <dt>{{ $t('admin.versions.version') }}</dt>
      <dd id="appVersion">{{ app.version.name }}</dd>
      <dt>{{ $t('admin.plans.plan') }}</dt>
      <dd id="appPlan">{{ app.plan.name }}</dd>
      <template v-if="$page.props.flags?.tickets">
        <dt>{{ $t('tickets.admin.title') }}</dt>
        <dd><Link id="appTickets" :href="`/admin/support/tickets?assigned=all&status=all&app=${app.id}`">{{ $t('tickets.admin.ticketsForApp') }}</Link></dd>
      </template>
    </dl>
  </settings-section>

  <settings-section icon="dns" :title="$t('admin.servers.servers')" :description="$t('admin.apps.instanceServersDescription')">
    <dl v-if="servers.length > 0" class="settings-facts" id="appServers">
      <template v-for="server in servers" :key="server.type">
        <dt>{{ $t('admin.servers.' + server.type) }}</dt>
        <dd><Link :id="'server-' + server.type" :href="'/admin/server/servers/' + server.id">{{ server.name }}</Link></dd>
      </template>
    </dl>
    <p v-else class="va-text-secondary">{{ $t('admin.apps.noServers') }}</p>
  </settings-section>

  <settings-section icon="lock" :title="$t('admin.apps.apiAccess')" :description="$t('admin.apps.apiAccessDescription')">
    <va-input
      id="apiPassword"
      class="full-width"
      :label="$t('admin.apps.apiPassword')"
      :model-value="app.password"
      :type="isPasswordVisible ? 'text' : 'password'"
      placeholder="#########"
      readonly
      @click-append-inner="isPasswordVisible = !isPasswordVisible"
    >
      <template #appendInner>
        <va-icon
          :name="isPasswordVisible ? 'visibility_off' : 'visibility'"
          :aria-label="$t('admin.apps.showPassword')"
          size="small"
          color="primary"
          class="cursor-pointer"
        />
      </template>
    </va-input>
  </settings-section>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(AppsLayout, () => page))
  },
  props: {
    app: Object,
    organization: Object,
    versions: Object,
    servers: Array,
    updates: {
      type: Array,
      default: () => []
    }
  },
  computed: {
    // Each edit once, however many things it put out of date
    changes () {
      const seen = new Map()
      this.updates.forEach(update => seen.set(update.change ? update.change.id : 'none', update.change))

      return [...seen.values()]
    }
  },
  data () {
    return {
      isPasswordVisible: false
    }
  }
}
</script>
