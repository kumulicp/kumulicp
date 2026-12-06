<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { computed } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'

interface SyncResult {
  checked: number
  updated: number
  unchanged: number
  missing: string[]
  failed: Record<string, string>
  orphans: string[]
}

const props = defineProps<{
  ldap_enabled: boolean
  aliases: { enabled: boolean, attribute: string | null, sync_enabled: boolean, count: number }
  recovery: { attribute: string | null, sync_enabled: boolean, count: number, missing: number }
  sync_result?: SyncResult | null
  alias_sync_result?: SyncResult | null
}>()

const sync_form = useForm({})
const can_sync = computed(() => props.recovery.sync_enabled || props.aliases.sync_enabled)
// What the last sync did, for each kind of data it covered
const results = computed(() => [
  { key: 'recovery', title: 'orgEmail.resultRecovery', data: props.sync_result },
  { key: 'aliases', title: 'orgEmail.resultAliases', data: props.alias_sync_result },
].filter((result): result is { key: string, title: string, data: SyncResult } => !!result.data))
</script>
<template>
  <Head>
    <title>{{ $t('orgEmail.title') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="$t('orgEmail.title')" :subtitle="$t('orgEmail.description')" icon="mail" />
    <va-card-content>
      <settings-section icon="alternate_email" :title="$t('orgEmail.aliasesTitle')">
        <va-alert id="aliasesStatus" :color="aliases.enabled ? 'success' : 'warning'" class="w-full">
          <template v-if="!ldap_enabled">{{ $t('orgEmail.aliasesNoLdap') }}</template>
          <template v-else-if="aliases.server_managed && !aliases.attribute">{{ $t('orgEmail.aliasesServer') }}</template>
          <template v-else-if="aliases.enabled">{{ $t('orgEmail.aliasesLdap', { attribute: aliases.attribute }) }}</template>
          <template v-else>
            {{ $t('orgEmail.aliasesDisabled') }}
            <Link href="/admin/settings/ldap" class="ml-1">{{ $t('orgEmail.ldapSettingsLink') }}</Link>
          </template>
        </va-alert>
        <p v-if="aliases.enabled" id="aliasesCount" class="m-0">{{ $t('orgEmail.aliasesCount', { count: aliases.count }) }}</p>
      </settings-section>

      <settings-section icon="sync" :title="$t('orgEmail.recoveryTitle')">
        <div>
          <p class="m-0">{{ $t('orgEmail.recoveryCount', { count: recovery.count }) }}</p>
          <p v-if="recovery.missing > 0" id="recoveryMissing" class="mt-1 mb-0 va-text-danger">{{ $t('orgEmail.recoveryMissing', { count: recovery.missing }) }}</p>
          <p id="recoveryStatus" class="mt-1 mb-0 data-table__muted">
            <template v-if="!ldap_enabled">{{ $t('orgEmail.recoveryNoLdap') }}</template>
            <template v-else-if="!recovery.sync_enabled">{{ $t('orgEmail.recoveryNoAttribute') }}</template>
            <template v-else>{{ $t('orgEmail.recoveryAttribute', { attribute: recovery.attribute }) }}</template>
          </p>
        </div>
        <div class="email-sync__buttons">
          <va-button id="syncRecoveryEmails"
            icon="sync"
            :disabled="!can_sync"
            :loading="sync_form.processing"
            @click="sync_form.post('/admin/email/sync')"
          >
            {{ $t('orgEmail.syncButton') }}
          </va-button>
          <Link v-if="ldap_enabled && !can_sync" href="/admin/settings/ldap">
            {{ $t('orgEmail.ldapSettingsLink') }}
          </Link>
        </div>
      </settings-section>

      <settings-section
        v-for="(result, index) in results"
        :key="result.key"
        :id="index === 0 ? 'syncResult' : undefined"
        icon="task_alt"
        :title="$t('orgEmail.resultTitle') + ': ' + $t(result.title)"
      >
        <div class="email-sync__chips">
          <va-chip size="small" color="success">{{ $t('orgEmail.resultUpdated', { count: result.data.updated }) }}</va-chip>
          <va-chip size="small" color="info">{{ $t('orgEmail.resultUnchanged', { count: result.data.unchanged }) }}</va-chip>
        </div>
        <div v-if="result.data.missing.length > 0">
          <h3 class="email-sync__heading">{{ $t('orgEmail.resultMissing') }}</h3>
          <ul class="email-sync__list">
            <li v-for="name in result.data.missing" :key="name">{{ name }}</li>
          </ul>
        </div>
        <div v-if="Object.keys(result.data.failed).length > 0">
          <h3 class="email-sync__heading">{{ $t('orgEmail.resultFailed') }}</h3>
          <ul class="email-sync__list">
            <li v-for="(message, name) in result.data.failed" :key="name">{{ name }}: {{ message }}</li>
          </ul>
        </div>
        <div v-if="result.data.orphans.length > 0">
          <h3 class="email-sync__heading">{{ $t('orgEmail.resultOrphans') }}</h3>
          <ul class="email-sync__list">
            <li v-for="name in result.data.orphans" :key="name">{{ name }}</li>
          </ul>
        </div>
      </settings-section>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page])
}
</script>

<style lang="scss">
  .email-sync {
    &__buttons,
    &__chips {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem 1rem;
    }

    &__heading {
      margin: 0 0 0.25rem;
      font-size: 0.875rem;
      font-weight: 700;
    }

    &__list {
      margin: 0;
      padding-left: 1.25rem;
      list-style: disc;
    }
  }
</style>
