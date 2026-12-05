<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SharedAppLayout from './SharedAppLayout.vue'
import SharedAppTabs from '@/components/SharedAppTabs.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import StatusChip from '@/components/StatusChip.vue'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps<{
  app: {
    id: number
    organization_id: number
    label: string
    name: string
    state: 'setup' | 'external' | 'active'
    status: string
    version: string | null
    domain: string
    domain_chosen: boolean
  }
}>()

const isActive = computed(() => props.app.state === 'active')
</script>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, () => h(SharedAppLayout, () => page))
}
</script>

<template>
  <Head>
    <title>{{ app.label }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="app.label" icon="hub">
      <template #subtitle>
        <span>{{ app.name }}</span>
        <va-chip v-if="app.state === 'setup'" size="small" color="warning">{{ $t('admin.sharedApps.statusNeedsActivation') }}</va-chip>
        <va-chip v-else-if="app.state === 'external'" size="small" color="info">{{ $t('admin.sharedApps.statusExternal') }}</va-chip>
        <status-chip v-else-if="app.status" :status="app.status" />
      </template>
    </settings-header>
    <va-card-content>
      <SharedAppTabs />
      <div class="mt-4">
        <va-alert v-if="app.state === 'setup'" id="setupInfo" color="warning" icon="warning" class="w-full mb-4">
          {{ $t('admin.sharedApps.setupInfo', { app: app.name }) }}
        </va-alert>
        <va-alert v-else-if="app.state === 'external'" id="externalInfo" color="info" icon="info" class="w-full mb-4">
          {{ $t('admin.sharedApps.externalInfo', { app: app.name }) }}
        </va-alert>

        <dl class="settings-facts">
          <dt>{{ $t('admin.sharedApps.application') }}</dt>
          <dd id="application">{{ app.name }}</dd>
          <dt>{{ $t('admin.sharedApps.status') }}</dt>
          <dd id="status">
            <va-chip v-if="app.state === 'setup'" size="small" color="warning">{{ $t('admin.sharedApps.statusNeedsActivation') }}</va-chip>
            <va-chip v-else-if="app.state === 'external'" size="small" color="info">{{ $t('admin.sharedApps.statusExternal') }}</va-chip>
            <template v-else>{{ app.status }}</template>
          </dd>
          <template v-if="isActive">
            <dt>{{ $t('admin.sharedApps.version') }}</dt>
            <dd id="version">{{ app.version }}</dd>
          </template>
          <template v-if="app.state !== 'setup'">
            <dt>{{ $t('admin.sharedApps.domain') }}</dt>
            <dd id="domain">
              {{ app.domain }}
              <p v-if="!app.domain_chosen" id="noDomain" class="text-danger m-0">
                {{ $t('admin.sharedApps.noDomainChosen') }}
                <Link :href="'/admin/organizations/' + app.organization_id + '/apps/' + app.id + '/edit'">{{ $t('common.edit') }}</Link>
              </p>
            </dd>
          </template>
        </dl>
      </div>
    </va-card-content>
  </va-card>
</template>
