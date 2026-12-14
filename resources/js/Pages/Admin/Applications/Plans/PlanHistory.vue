<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import PlanLayout from './PlanLayout.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import axios from 'axios'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.history') }} - Control Panel</title>
  </Head>
  <settings-section icon="history" stacked :title="$t('admin.plans.history')" :description="$t('admin.plans.historyDescription')">
    <p v-if="! revisions.length" class="va-text-secondary">{{ $t('admin.plans.historyEmpty') }}</p>

    <ol class="plan-history">
      <li v-for="revision in revisions" :key="revision.id" :id="'revision-' + revision.number" class="plan-history__item">
        <div class="plan-history__head">
          <strong>#{{ revision.number }}</strong>
          <va-chip v-if="revision.current" size="small" color="success">{{ $t('admin.plans.historyCurrent') }}</va-chip>
          <va-chip size="small" outline>{{ $t('admin.plans.historySources.' + revision.source) }}</va-chip>
          <span class="va-text-secondary">
            {{ when(revision.created_at) }}<template v-if="revision.user"> &middot; {{ revision.user }}</template>
          </span>
        </div>
        <p v-if="revision.note" class="plan-history__note va-text-secondary">{{ revision.note }}</p>

        <div class="plan-history__actions">
          <span v-if="revision.changed_count" class="va-text-secondary">{{ $t('admin.plans.historyChanged', revision.changed_count) }}</span>
          <span v-else class="va-text-secondary">{{ $t('admin.plans.historyNothingChanged') }}</span>
          <va-button
            v-if="revision.changed_count"
            :id="'show-changes-' + revision.number"
            preset="plain"
            size="small"
            @click="toggle(revision, 'previous')"
          >{{ isOpen(revision, 'previous') ? $t('admin.plans.historyHideChanges') : $t('admin.plans.historyShowChanges') }}</va-button>
          <va-button
            v-if="! revision.current"
            :id="'compare-' + revision.number"
            preset="plain"
            size="small"
            @click="toggle(revision, 'current')"
          >{{ isOpen(revision, 'current') ? $t('admin.plans.historyHideCompare') : $t('admin.plans.historyCompare') }}</va-button>
        </div>

        <div v-if="open[revision.id]" class="plan-history__changes">
          <va-inner-loading :loading="open[revision.id].loading">
            <p v-if="open[revision.id].against === 'current'" class="va-text-secondary plan-history__note">{{ $t('admin.plans.historyCompareNote', { number: revision.number }) }}</p>
            <p v-if="! open[revision.id].loading && ! open[revision.id].rows.length" class="va-text-secondary">{{ $t('admin.plans.historyNoDifference') }}</p>
            <table v-else-if="open[revision.id].rows.length" class="plan-history__table">
              <thead>
                <tr>
                  <th>{{ $t('admin.plans.historySetting') }}</th>
                  <th>{{ open[revision.id].against === 'current' ? $t('admin.plans.historyThen', { number: revision.number }) : $t('admin.plans.historyBefore') }}</th>
                  <th>{{ open[revision.id].against === 'current' ? $t('admin.plans.historyNow') : $t('admin.plans.historyAfter') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in open[revision.id].rows" :key="row.path">
                  <td>
                    <div>{{ row.label }}</div>
                    <code class="plan-history__path">{{ row.path }}</code>
                  </td>
                  <td><em v-if="row.from === null" class="va-text-secondary">{{ $t('admin.plans.historyNotSet') }}</em><code v-else class="plan-history__value">{{ row.from }}</code></td>
                  <td><em v-if="row.to === null" class="va-text-secondary">{{ $t('admin.plans.historyNotSet') }}</em><code v-else class="plan-history__value">{{ row.to }}</code></td>
                </tr>
              </tbody>
            </table>
          </va-inner-loading>
        </div>
      </li>
    </ol>
  </settings-section>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(PlanLayout, () => page))
  },
  props: {
    app: Object,
    plan: Object,
    revisions: {
      type: Array,
      default: () => []
    }
  },
  data () {
    // What is open under each revision: which comparison, and its rows once they have come
    return { open: {} }
  },
  methods: {
    when (time) {
      return new Date(time).toLocaleString()
    },
    isOpen (revision, against) {
      return this.open[revision.id]?.against === against
    },
    async toggle (revision, against) {
      if (this.isOpen(revision, against)) {
        delete this.open[revision.id]
        return
      }

      this.open[revision.id] = { against, loading: true, rows: [] }

      try {
        const { data } = await axios.get('/admin/apps/' + this.app.slug + '/plans/' + this.plan.id + '/history/' + revision.id, { params: { against } })
        // Another one was opened meanwhile
        if (this.open[revision.id]?.against === against) this.open[revision.id] = { against, loading: false, rows: data.rows }
      } catch {
        delete this.open[revision.id]
      }
    }
  }
}
</script>

<style scoped>
.plan-history {
  margin: 0;
  padding: 0;
  list-style: none;
}

.plan-history__item {
  padding: 0.875rem 0;
  border-bottom: 1px solid var(--va-background-border);
}

.plan-history__head,
.plan-history__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.75rem;
}

.plan-history__note {
  margin: 0.25rem 0 0;
  font-size: 0.8125rem;
}

.plan-history__changes {
  margin-top: 0.5rem;
  overflow-x: auto;
}

.plan-history__table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
}

.plan-history__table th,
.plan-history__table td {
  padding: 0.375rem 0.75rem 0.375rem 0;
  text-align: left;
  vertical-align: top;
}

.plan-history__path {
  font-size: 0.75rem;
  color: var(--va-text-secondary);
  overflow-wrap: anywhere;
}

.plan-history__value {
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
</style>
