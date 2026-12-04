<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from './SettingsLayout.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('settings.systemChecks') }} - Control Panel</title>
  </Head>
  <settings-section
    stacked
    icon="fact_check"
    :title="$t('systemChecks.ldapModelValidation')"
    :description="$t('systemChecks.ldapModelValidationDescription')"
  >
    <template #actions>
      <va-button id="runLdapModelValidation"
        icon="play_arrow"
        :loading="runForm.processing"
        @click="runForm.post('/admin/settings/system-checks/ldap-models')"
      >
        {{ $t('systemChecks.runCheck') }}
      </va-button>
    </template>

    <template v-if="ldap_model_results">
      <va-alert v-if="ldap_model_results.issues.length === 0" color="success">
        {{ $t('systemChecks.ldapModelValidationPassed') }}
      </va-alert>
      <template v-else>
        <va-alert color="warning">
          {{ $t('systemChecks.ldapModelValidationFailed', { count: ldap_model_results.issues.length }) }}
        </va-alert>

        <div>
          <va-button id="correctLdapModels"
            preset="secondary"
            border-color="primary"
            icon="build"
            :loading="correctForm.processing"
            @click="correctForm.post('/admin/settings/system-checks/ldap-models/correct')"
          >
            {{ $t('systemChecks.correctEntries') }}
          </va-button>
        </div>

        <template v-if="ldap_model_results.corrections">
          <h3 class="check-subtitle">{{ $t('systemChecks.correctionResults') }}</h3>
          <va-scroll-container class="data-table-box" horizontal>
            <table class="data-table data-table--hoverable">
              <thead>
                <tr>
                  <th>{{ $t('systemChecks.dn') }}</th>
                  <th>{{ $t('systemChecks.status') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(correction, i) in ldap_model_results.corrections" :key="i">
                  <td class="check-dn">{{ correction.dn }}</td>
                  <td>
                    <va-chip v-if="correction.fixed" size="small" color="success">{{ $t('systemChecks.correctionFixed') }}</va-chip>
                    <div v-else class="data-table__stack">
                      <va-chip size="small" color="danger">{{ $t('systemChecks.correctionNotFixed') }}</va-chip>
                      <span class="data-table__sub">{{ correction.message }}</span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </va-scroll-container>
        </template>

        <h3 class="check-subtitle">{{ $t('systemChecks.problemEntries') }}</h3>
        <va-scroll-container class="data-table-box" horizontal>
          <table class="data-table data-table--hoverable">
            <thead>
              <tr>
                <th>{{ $t('systemChecks.dn') }}</th>
                <th>{{ $t('systemChecks.objectClasses') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(issue, i) in ldap_model_results.issues" :key="i">
                <td class="check-dn">{{ issue.dn }}</td>
                <td class="data-table__muted">{{ issue.object_classes.join(', ') }}</td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </template>
    </template>
  </settings-section>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(SettingsLayout, () => page))
  },
  props: {
    ldap_model_results: Object
  },
  data () {
    return {
      runForm: useForm({}),
      correctForm: useForm({})
    }
  }
}
</script>

<style lang="scss">
  .check-subtitle {
    // Sits closer to its table than to what is above it, whatever the gap of the section
    margin: 0 0 -0.5rem;
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--va-text-primary);
  }

  .check-dn {
    overflow-wrap: anywhere;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.85rem;
  }
</style>
