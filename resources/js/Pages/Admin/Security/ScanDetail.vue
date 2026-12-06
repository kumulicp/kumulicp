<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'

</script>
<template>
  <Head>
    <title>{{ scan.tool }} {{ $t('admin.security.scanReport') }} - Control Panel</title>
  </Head>

  <va-card class="mb-4">
    <settings-header :title="`${scan.tool} - ${scan.organization}`" icon="security">
      <template #subtitle>
        <div class="scan-detail__subtitle">
          <span>{{ $t('admin.security.scanReport') }}</span>
          <va-chip size="small" :color="statusColor(scan.status)">{{ scan.status }}</va-chip>
        </div>
      </template>
      <template #actions>
        <Link href="/admin/server/security/scans">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('admin.security.scans') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <settings-section icon="info" :title="$t('admin.security.scanReport')">
        <dl class="settings-facts">
          <dt>{{ $t('admin.security.startedAt') }}</dt>
          <dd>{{ scan.started_at || '—' }}</dd>
          <dt>{{ $t('admin.security.finishedAt') }}</dt>
          <dd>{{ scan.finished_at || '—' }}</dd>
          <dt>{{ $t('admin.security.triggeredBy') }}</dt>
          <dd>{{ scan.triggered_by || '—' }}</dd>
        </dl>
        <va-alert v-if="scan.error_message" color="danger" icon="error" class="w-full">
          {{ scan.error_message }}
        </va-alert>
      </settings-section>

      <settings-section icon="bug_report" :title="$t('admin.security.findings')" stacked>
        <template #description>
          {{ $t('admin.security.resolvedCount', { resolved: resolvedCount, total: localFindings.length }) }}
        </template>
        <div v-if="!localFindings.length" class="data-table-empty">
          <va-icon name="verified_user" size="2rem" />
          <div>{{ $t('admin.security.noFindings') }}</div>
        </div>
        <va-scroll-container v-else class="data-table-box" horizontal>
          <table class="data-table data-table--hoverable findings-table">
            <thead>
              <tr>
                <th>{{ $t('admin.security.severity') }}</th>
                <th>{{ $t('admin.security.title') }}</th>
                <th>{{ $t('admin.security.type') }}</th>
                <th>{{ $t('admin.security.name') }}</th>
                <th>{{ $t('admin.security.category') }}</th>
                <th>{{ $t('admin.security.remediation') }}</th>
                <th class="data-table__shrink"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="finding in sortedFindings" :key="finding.id" :class="{ 'findings-table__resolved': finding.resolved }">
                <td><va-chip size="small" :color="severityColor(finding.severity)">{{ finding.severity }}</va-chip></td>
                <td class="findings-table__wrap">{{ finding.title }}</td>
                <td class="findings-table__wrap data-table__muted">{{ finding.resource_type }}</td>
                <td class="findings-table__wrap">{{ finding.resource_name }}</td>
                <td class="findings-table__wrap data-table__muted">{{ finding.category }}</td>
                <td class="findings-table__wrap findings-table__remediation">{{ finding.remediation }}</td>
                <td class="data-table__shrink">
                  <div class="data-table__actions">
                    <va-button
                      preset="secondary"
                      size="small"
                      :icon="finding.resolved ? 'check_circle' : 'radio_button_unchecked'"
                      :color="finding.resolved ? 'success' : 'textSecondary'"
                      :loading="finding.togglingResolved"
                      @click="toggleResolved(finding)"
                    >
                      {{ finding.resolved ? $t('admin.security.resolved') : $t('admin.security.unresolved') }}
                    </va-button>
                    <va-button preset="secondary" size="small" @click="openDetails(finding)">{{ $t('admin.security.details') }}</va-button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>

      <settings-section v-if="scan.raw_output" icon="terminal" :title="$t('admin.security.rawOutput')" stacked>
        <va-collapse :header="$t('admin.security.rawOutput')">
          <pre class="scan-detail__raw">{{ scan.raw_output }}</pre>
        </va-collapse>
      </settings-section>
    </va-card-content>
  </va-card>

  <va-modal v-model="showDetailModal" :title="selectedFinding ? selectedFinding.title : ''" hide-default-actions>
    <template v-if="selectedFinding">
      <div class="row mb-2">
        <div class="flex md6"><b>{{ $t('admin.security.severity') }}:</b> <va-chip size="small" :color="severityColor(selectedFinding.severity)">{{ selectedFinding.severity }}</va-chip></div>
        <div class="flex md6"><b>{{ $t('admin.security.category') }}:</b> {{ selectedFinding.category || '-' }}</div>
      </div>
      <div class="row mb-2">
        <div class="flex">
          <va-button
            preset="secondary"
            size="small"
            :color="selectedFinding.resolved ? 'success' : 'textSecondary'"
            :loading="selectedFinding.togglingResolved"
            @click="toggleResolved(selectedFinding)"
          >
            {{ selectedFinding.resolved ? $t('admin.security.resolved') : $t('admin.security.unresolved') }}
          </va-button>
        </div>
      </div>
      <div class="row mb-2" v-if="selectedFinding.resource_type || selectedFinding.resource_name">
        <div class="flex md6"><b>{{ $t('admin.security.type') }}:</b> {{ selectedFinding.resource_type || '-' }}</div>
        <div class="flex md6"><b>{{ $t('admin.security.name') }}:</b> {{ selectedFinding.resource_name || '-' }}</div>
      </div>
      <div class="row mb-2" v-if="selectedFinding.rule_id">
        <div class="flex"><b>{{ $t('admin.security.ruleId') }}:</b> {{ selectedFinding.rule_id }}</div>
      </div>
      <div class="row mb-2" v-if="selectedFinding.description">
        <div class="flex">
          <b>{{ $t('admin.security.description') }}:</b>
          <div style="white-space: pre-wrap; word-break: break-word">{{ selectedFinding.description }}</div>
        </div>
      </div>
      <div class="row mb-2" v-if="selectedFinding.remediation">
        <div class="flex">
          <b>{{ $t('admin.security.remediation') }}:</b>
          <div style="white-space: pre-wrap; word-break: break-word">{{ selectedFinding.remediation }}</div>
        </div>
      </div>
      <div class="row mb-2" v-if="metadataEntries.length">
        <div class="flex">
          <b>{{ $t('admin.security.metadata') }}:</b>
          <table class="data-table mt-2">
            <tbody>
              <tr v-for="entry in metadataEntries" :key="entry.label">
                <td class="data-table__muted">{{ entry.label }}</td>
                <td class="findings-table__wrap">
                  <a v-if="entry.isLink" :href="entry.value" target="_blank" rel="noopener">{{ entry.value }}</a>
                  <span v-else>{{ entry.value }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </va-modal>
</template>

<script lang="ts">
const severityOrder = { critical: 0, high: 1, medium: 2, low: 3, info: 4 }

export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    scan: Object
  },
  data () {
    return {
      showDetailModal: false,
      selectedFinding: null,
      localFindings: this.scan.findings.map(finding => ({ ...finding, togglingResolved: false }))
    }
  },
  computed: {
    sortedFindings () {
      return [...this.localFindings].sort((a, b) => severityOrder[a.severity] - severityOrder[b.severity])
    },
    resolvedCount () {
      return this.localFindings.filter(finding => finding.resolved).length
    },
    metadataEntries () {
      if (!this.selectedFinding || !this.selectedFinding.metadata) return []

      return Object.entries(this.selectedFinding.metadata).map(([key, value]) => ({
        label: key.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase()),
        value,
        isLink: typeof value === 'string' && /^https?:\/\//.test(value)
      }))
    }
  },
  methods: {
    openDetails (finding) {
      this.selectedFinding = finding
      this.showDetailModal = true
    },
    async toggleResolved (finding) {
      finding.togglingResolved = true

      try {
        const response = await axios.patch(`/admin/server/security/scans/${this.scan.id}/findings/${finding.id}`, {
          resolved: !finding.resolved
        })
        finding.resolved = response.data.resolved
        finding.resolved_at = response.data.resolved_at
      } finally {
        finding.togglingResolved = false
      }
    },
    severityColor (severity) {
      return {
        critical: 'danger',
        high: 'danger',
        medium: 'warning',
        low: 'info',
        info: 'textSecondary'
      }[severity] || 'textSecondary'
    },
    statusColor (status) {
      return {
        complete: 'success',
        failed: 'danger',
        running: 'info',
        pending: 'warning'
      }[status] || 'textSecondary'
    }
  }
}
</script>

<style lang="scss">
  .scan-detail {
    &__subtitle {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
    }

    &__raw {
      max-height: 400px;
      overflow-y: auto;
      white-space: pre-wrap;
      word-break: break-word;
    }
  }

  .findings-table {
    &__wrap {
      min-width: 8rem;
      white-space: normal;
      overflow-wrap: anywhere;
    }

    &__remediation {
      min-width: 16rem;
    }

    &__resolved td {
      opacity: 0.6;
    }
  }
</style>
