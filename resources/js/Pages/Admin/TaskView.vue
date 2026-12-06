<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import { useToast } from 'vuestic-ui'

</script>
<template>
  <Head>
    <title>{{ $t('admin.tasks.task') }} #{{ task.id }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="task.description" icon="task_alt">
      <template #subtitle>
        <div class="task-view__subtitle">
          <span>{{ $t('admin.tasks.task') }} #{{ task.id }}</span>
          <va-chip size="small" :color="statusColor(task.status)">{{ statusLabel(task.status) }}</va-chip>
        </div>
      </template>
      <template #actions>
        <Link href="/admin/server/tasks">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('admin.tasks.back') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <settings-section icon="info" :title="$t('admin.tasks.task')">
        <template #actions>
          <va-button
            preset="secondary"
            size="small"
            icon="restart_alt"
            :disabled="!task.can_retry"
            @click="retry"
          >
            {{ $t('admin.tasks.retry') }}
          </va-button>
          <va-button
            preset="secondary"
            size="small"
            icon="cancel"
            :disabled="!task.can_cancel"
            @click="cancel"
          >
            {{ $t('admin.tasks.cancel') }}
          </va-button>
          <va-button
            preset="secondary"
            size="small"
            icon="delete"
            color="danger"
            :disabled="!task.can_delete"
            @click="destroy"
          >
            {{ $t('admin.tasks.delete') }}
          </va-button>
        </template>

        <va-alert v-if="task.error_message" color="warning" icon="warning" class="w-full">
          <b v-if="task.error_code">{{ task.error_code }}:</b> {{ task.error_message }}
        </va-alert>

        <dl class="settings-facts">
          <dt>{{ $t('admin.tasks.action') }}</dt>
          <dd class="font-mono">{{ task.action }}</dd>
          <template v-if="task.organization">
            <dt>{{ $t('admin.tasks.organization') }}</dt>
            <dd>
              <template v-if="$page.props.tenancy.single">{{ task.organization.name }}</template>
              <Link v-else :href="'/admin/organizations/' + task.organization.id">{{ task.organization.name }}</Link>
            </dd>
          </template>
          <template v-if="task.application">
            <dt>{{ $t('admin.tasks.application') }}</dt>
            <dd>{{ task.application }}</dd>
          </template>
          <template v-if="task.app_instance">
            <dt>{{ $t('admin.tasks.appInstance') }}</dt>
            <dd>{{ task.app_instance }}</dd>
          </template>
          <dt>{{ $t('admin.tasks.attempts') }}</dt>
          <dd>{{ task.attempts }}</dd>
          <template v-if="task.blocked_from">
            <dt>{{ $t('admin.tasks.blockedFrom') }}</dt>
            <dd>{{ task.blocked_from }}</dd>
          </template>
          <template v-for="field in dates" :key="field.key">
            <dt>{{ $t('admin.tasks.' + field.label) }}</dt>
            <dd>{{ formatDate(task[field.key]) || '—' }}</dd>
          </template>
        </dl>
      </settings-section>

      <settings-section icon="history" :title="$t('admin.tasks.timeline')" stacked>
        <div v-if="events.length === 0" class="data-table-empty">
          <va-icon name="history" size="2rem" />
          <div>{{ $t('admin.tasks.nothingYet') }}</div>
        </div>
        <va-scroll-container v-else class="data-table-box" horizontal>
          <table class="data-table">
            <thead>
              <tr>
                <th>{{ $t('admin.tasks.when') }}</th>
                <th>{{ $t('admin.tasks.event') }}</th>
                <th>{{ $t('admin.tasks.change') }}</th>
                <th class="data-table__number">{{ $t('admin.tasks.attempt') }}</th>
                <th>{{ $t('admin.tasks.message') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="event in events" :key="event.id">
                <td class="data-table__muted data-table__nowrap">{{ formatDate(event.created_at) }}</td>
                <td>{{ event.type }}</td>
                <td class="data-table__nowrap">
                  <span v-if="event.from_status">{{ statusLabel(event.from_status) }} &rarr; </span>{{ event.to_status ? statusLabel(event.to_status) : '' }}
                </td>
                <td class="data-table__number">{{ event.attempt }}</td>
                <td>
                  <div class="data-table__stack">
                    <span>{{ event.message }}</span>
                    <span v-if="contextText(event.context)" class="data-table__sub">{{ contextText(event.context) }}</span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>

      <settings-section v-if="steps.length > 0" icon="checklist" :title="$t('admin.tasks.steps')" stacked>
        <va-scroll-container class="data-table-box" horizontal>
          <table class="data-table">
            <thead>
              <tr>
                <th>{{ $t('admin.tasks.step') }}</th>
                <th>{{ $t('admin.tasks.status') }}</th>
                <th>{{ $t('admin.tasks.started') }}</th>
                <th class="data-table__number">{{ $t('admin.tasks.took') }}</th>
                <th>{{ $t('admin.tasks.error') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="step in steps" :key="step.name">
                <td class="data-table__name">{{ step.name }}</td>
                <td>{{ step.status }}</td>
                <td class="data-table__muted data-table__nowrap">{{ formatDate(step.started_at) }}</td>
                <td class="data-table__number">{{ step.seconds === null ? '' : step.seconds + 's' }}</td>
                <td>{{ step.error }}</td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>

      <settings-section icon="account_tree" :title="$t('admin.tasks.dependencies')">
        <div>
          <h3 class="task-view__heading">{{ $t('admin.tasks.waitingFor') }}</h3>
          <p v-if="waiting_for.length === 0" class="data-table__muted m-0">{{ $t('admin.tasks.none') }}</p>
          <ul v-else class="task-view__deps">
            <li v-for="other in waiting_for" :key="'for-' + other.id + other.gate">
              <Link :href="'/admin/server/tasks/' + other.id">#{{ other.id }} {{ other.description }}</Link>
              <va-chip size="small" :color="statusColor(other.status)">{{ statusLabel(other.status) }}</va-chip>
              <span class="data-table__muted">{{ $t(other.gate === 'start' ? 'admin.tasks.gateStart' : 'admin.tasks.gateFinish') }}</span>
            </li>
          </ul>
        </div>
        <div>
          <h3 class="task-view__heading">{{ $t('admin.tasks.waitedOnBy') }}</h3>
          <p v-if="waited_on_by.length === 0" class="data-table__muted m-0">{{ $t('admin.tasks.none') }}</p>
          <ul v-else class="task-view__deps">
            <li v-for="other in waited_on_by" :key="'by-' + other.id + other.gate">
              <Link :href="'/admin/server/tasks/' + other.id">#{{ other.id }} {{ other.description }}</Link>
              <va-chip size="small" :color="statusColor(other.status)">{{ statusLabel(other.status) }}</va-chip>
            </li>
          </ul>
        </div>
      </settings-section>

      <settings-section icon="data_object" :title="$t('admin.tasks.values')" stacked>
        <p v-if="Object.keys(values).length === 0" class="data-table__muted m-0">{{ $t('admin.tasks.none') }}</p>
        <pre v-else class="task-values">{{ JSON.stringify(values, null, 2) }}</pre>
      </settings-section>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    task: Object,
    events: Array,
    steps: Array,
    waiting_for: Array,
    waited_on_by: Array,
    values: Object
  },
  data () {
    return {
      toast: useToast(),
      dates: [
        { key: 'created_at', label: 'created' },
        { key: 'updated_at', label: 'updated' },
        { key: 'queued_at', label: 'queuedAt' },
        { key: 'claimed_at', label: 'claimedAt' },
        { key: 'next_attempt_at', label: 'nextAttempt' },
        { key: 'deadline_at', label: 'deadline' }
      ],
      statuses: {
        pending: this.$t('admin.tasks.pending'),
        ready: this.$t('admin.tasks.ready'),
        queued: this.$t('admin.tasks.queued'),
        in_progress: this.$t('admin.tasks.inProgress'),
        blocked: this.$t('admin.tasks.blocked'),
        complete: this.$t('admin.tasks.completed'),
        failed: this.$t('admin.tasks.failed'),
        cancelled: this.$t('admin.tasks.cancelled')
      }
    }
  },
  methods: {
    statusLabel (status) {
      return this.statuses[status] || status
    },
    statusColor (status) {
      return {
        complete: 'success',
        failed: 'danger',
        blocked: 'danger',
        in_progress: 'info',
        ready: 'info',
        pending: 'warning',
        queued: 'warning'
      }[status] || 'textSecondary'
    },
    formatDate (value) {
      return value ? new Date(value).toLocaleString() : ''
    },
    contextText (context) {
      if (!context || Object.keys(context).length === 0) {
        return ''
      }

      return Object.entries(context).map(([key, value]) => key + ': ' + value).join(', ')
    },
    operate (method, url, then) {
      axios({ method, url })
        .then(then)
        .catch((error) => {
          this.toast.init({
            message: error.response?.data?.message || error.message,
            color: 'danger',
            duration: 10000
          })
        })
    },
    retry () {
      this.operate('post', '/admin/server/tasks/' + this.task.id + '/retry', () => router.reload())
    },
    cancel () {
      if (!window.confirm(this.$t('admin.tasks.confirmCancel'))) {
        return
      }
      this.operate('post', '/admin/server/tasks/' + this.task.id + '/cancel', () => router.reload())
    },
    destroy () {
      if (!window.confirm(this.$t('admin.tasks.confirmDelete'))) {
        return
      }
      this.operate('delete', '/admin/server/tasks/' + this.task.id, () => router.visit('/admin/server/tasks'))
    }
  }
}
</script>

<style lang="scss">
.task-view {
  &__subtitle {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
  }

  &__heading {
    margin: 0 0 0.5rem;
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: var(--va-text-secondary);
  }

  &__deps {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    margin: 0;
    padding: 0;
    list-style: none;

    li {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
    }
  }
}

.task-values {
  margin: 0;
  padding: 0.75rem;
  background: var(--va-background-element);
  border-radius: 0.5rem;
  white-space: pre-wrap;
  word-break: break-word;
  max-height: 24rem;
  overflow: auto;
}
</style>
