<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import VersionLayout from './VersionLayout.vue'
import SharedAppLayout from '../../SharedApps/SharedAppLayout.vue'
import BypassTestsModal from '@/components/BypassTestsModal.vue'
import { Link, useForm, usePoll } from '@inertiajs/vue3'
import { watch } from 'vue'

const props = defineProps({
  app: Object,
  version: Object,
  run: Object,
  steps: Array,
  current_step: Object,
  failing_step: Object,
  can: Object,
  polling: Boolean,
  events: Array
})

// While a test org is being built or deleted there is nothing to do but wait,
// so the page keeps itself up to date until it is the admin's turn again.
const { start, stop } = usePoll(4000, { only: ['run', 'steps', 'current_step', 'failing_step', 'can', 'polling', 'events'] }, { autoStart: false })

watch(() => props.polling, (polling) => polling ? start() : stop(), { immediate: true })
</script>
<template>
  <Head>
    <title>{{ $t('admin.versionTests.runNumber', { id: run.id }) }} - Control Panel</title>
  </Head>
  <div class="test-run">
    <div class="test-run__head">
      <div>
        <div class="test-run__title">
          <h2>{{ $t('admin.versionTests.runNumber', { id: run.id }) }}</h2>
          <va-chip id="runStatus" size="small" :color="statusColor(run.status)">{{ $t('admin.versionTests.status.' + run.status) }}</va-chip>
        </div>
        <div class="data-table__muted">
          <div>{{ $t('admin.versionTests.startedBy') }}: {{ run.started_by }} ({{ run.created_at }})</div>
          <div v-if="run.baseline">{{ $t('admin.versionTests.baseline') }}: {{ run.baseline }}</div>
          <div v-else-if="run.status !== 'bypassed'">{{ $t('admin.versionTests.noBaseline') }}</div>
        </div>
      </div>
      <div class="test-run__buttons">
        <va-button v-if="can.cancel" id="cancelRun" preset="secondary" border-color="primary" :disabled="cancelForm.processing" @click="cancelForm.post(runUrl + '/cancel', { preserveScroll: true })">{{ $t('admin.versionTests.cancel') }}</va-button>
        <va-button v-if="run.status === 'running' && run.can_bypass" id="bypassTests" preset="secondary" border-color="danger" color="danger" @click="showBypass = true">{{ $t('admin.versions.bypassTests') }}</va-button>
        <va-button v-if="can.retry_step_id" id="retryStep" color="warning" icon="replay" @click="retryForm.post(stepUrl(can.retry_step_id, 'retry'), { preserveScroll: true })" :disabled="retryForm.processing">{{ $t('admin.versionTests.retryStep') }}</va-button>
        <va-button v-if="can.start_next" id="runNext" icon="play_arrow" :loading="nextForm.processing" :disabled="nextForm.processing" @click="nextForm.post(runUrl + '/next', { preserveScroll: true })">{{ $t('admin.versionTests.runNext') }}</va-button>
      </div>
    </div>
    <p v-if="can.start_next" class="data-table__muted m-0">{{ $t('admin.versionTests.runNextHint') }}</p>

    <va-alert v-if="run.status === 'passed'" id="runPassed" color="success" border="top" border-color="success" class="w-full">
      {{ $t('admin.versionTests.runPassed') }}
      <Link :href="'/admin/apps/' + app.slug + '/versions/' +version.id">{{ $t('admin.versions.version') }} {{ version.version }}</Link>
    </va-alert>
    <va-alert v-if="run.status === 'failed'" id="runFailed" color="danger" border="top" border-color="danger" class="w-full">
      {{ $t('admin.versionTests.runFailed') }}
    </va-alert>
    <va-alert v-if="run.status === 'bypassed'" id="runBypassed" color="warning" border="top" border-color="warning" class="w-full">
      {{ $t('admin.versionTests.bypassedNotice', { name: run.bypassed_by, reason: run.bypass_reason }) }}
    </va-alert>

    <!-- The admin's turn: try the test organization and say whether it works -->
    <section v-if="current_step" id="currentStep" class="test-run__panel">
      <h3 class="test-run__panel-title">{{ $t('admin.versionTests.readyTitle', { plan: current_step.plan }) }}</h3>
      <p v-if="current_step.stage === 'core'" id="coreStage" class="m-0">{{ $t('admin.versionTests.readyCore') }}</p>
      <p v-else-if="current_step.stage === 'site'" id="siteStage" class="m-0">{{ $t('admin.versionTests.readySite') }}</p>
      <p v-else class="m-0">{{ current_step.type === 'upgrade' ? $t('admin.versionTests.readyUpgrade', { plan: current_step.plan }) : $t('admin.versionTests.readyFreshInstall', { plan: current_step.plan }) }}</p>
      <p class="data-table__muted m-0">{{ current_step.stage === 'core' ? $t('admin.versionTests.readyCoreInstructions') : $t('admin.versionTests.readyInstructions') }}</p>
      <div v-if="current_step.stage !== 'core'" class="test-run__accounts">
        <dl class="settings-facts">
          <dt>{{ $t('admin.versionTests.appUrl') }}</dt>
          <dd><a v-if="current_step.app_url" id="testAppUrl" :href="current_step.app_url" target="_blank" rel="noopener noreferrer">{{ current_step.app_url }}</a></dd>
        </dl>
        <div v-if="current_step.admin_account">
          <h4 class="test-run__account-title">{{ $t('admin.versionTests.adminAccount') }}</h4>
          <dl class="settings-facts">
            <dt>{{ $t('admin.versionTests.username') }}</dt>
            <dd><code id="testAdminUsername">{{ current_step.admin_account.username }}</code></dd>
            <dt>{{ $t('admin.versionTests.password') }}</dt>
            <dd><code id="testAdminPassword">{{ current_step.admin_account.password }}</code></dd>
          </dl>
        </div>
        <div>
          <h4 class="test-run__account-title">{{ $t('admin.versionTests.ldapAccount') }}</h4>
          <dl class="settings-facts">
            <dt>{{ $t('admin.versionTests.username') }}</dt>
            <dd><code id="testUsername">{{ current_step.username }}</code></dd>
            <dt>{{ $t('admin.versionTests.password') }}</dt>
            <dd><code id="testPassword">{{ current_step.password }}</code></dd>
          </dl>
        </div>
      </div>
      <div class="test-run__buttons">
        <va-button id="itWorked" color="success" icon="check" :loading="confirmForm.processing" :disabled="confirmForm.processing" @click="confirmForm.post(stepUrl(current_step.id, 'confirm'), { preserveScroll: true })">{{ current_step.stage === 'core' ? $t('admin.versionTests.coreWorked') : $t('admin.versionTests.itWorked') }}</va-button>
        <va-button id="itDidNotWork" color="danger" preset="secondary" border-color="danger" @click="showFail = true">{{ $t('admin.versionTests.itDidNotWork') }}</va-button>
      </div>
    </section>

    <section v-if="failing_step" id="failingStep" class="test-run__panel test-run__panel--danger">
      <h3 class="test-run__panel-title">{{ $t('admin.versionTests.failingTitle', { plan: failing_step.plan }) }}</h3>
      <va-alert color="danger" outline class="w-full" id="failingReason">{{ failing_step.reason }}</va-alert>
      <p class="data-table__muted m-0">{{ $t('admin.versionTests.failingText') }}</p>
      <div class="test-run__buttons">
        <va-button id="ignoreFailure" color="warning" :loading="ignoreForm.processing" :disabled="ignoreForm.processing" @click="ignoreForm.post(stepUrl(failing_step.id, 'ignore'), { preserveScroll: true })">{{ $t('admin.versionTests.ignoreFailure') }}</va-button>
        <va-button id="abandonStep" color="danger" preset="secondary" border-color="danger" :disabled="abandonForm.processing" @click="abandonForm.post(stepUrl(failing_step.id, 'abandon'), { preserveScroll: true })">{{ $t('admin.versionTests.abandon') }}</va-button>
        <Link v-if="failing_step.task_id" id="viewFailedTask" href="/admin/tasks">{{ $t('admin.versionTests.viewTask') }} #{{ failing_step.task_id }}</Link>
      </div>
    </section>

    <va-alert v-if="polling && !current_step && !failing_step" id="waitingHint" color="info" outline class="w-full">
      {{ steps.some((step) => step.status === 'clearing') ? $t('admin.versionTests.clearingHint') : (steps.some((step) => step.stage === 'site' && step.status === 'provisioning') ? $t('admin.versionTests.siteHint') : $t('admin.versionTests.provisioningHint')) }}
    </va-alert>

    <div>
      <h3 class="test-run__heading">{{ $t('admin.versionTests.steps') }}</h3>
      <va-scroll-container class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable" id="steps">
          <thead>
            <tr>
              <th class="data-table__shrink">#</th>
              <th>{{ $t('admin.versionTests.plan') }}</th>
              <th>{{ $t('admin.versionTests.test') }}</th>
              <th>{{ $t('admin.versionTests.result') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.key" :id="row.id">
              <td class="data-table__shrink data-table__muted">{{ row.position }}</td>
              <td>{{ row.plan }}</td>
              <td>{{ row.label }}</td>
              <td>
                <div class="data-table__stack">
                  <span><va-chip size="small" :color="stepColor(row.status)">{{ $t('admin.versionTests.stepStatus.' + row.status) }}</va-chip></span>
                  <span v-if="row.failure_reason" class="data-table__sub">{{ row.failure_reason }}</span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>
    </div>

    <div>
      <h3 class="test-run__heading">{{ $t('admin.versionTests.log') }}</h3>
      <div v-if="events.length === 0" class="data-table-empty">{{ $t('admin.versionTests.noEvents') }}</div>
      <ul v-else id="eventLog" class="test-run__log">
        <li v-for="event in events" :key="event.id">
          <span class="data-table__muted data-table__nowrap">{{ event.created_at }}</span>
          <div>
            {{ eventText(event) }}
            <span class="data-table__muted">({{ event.user || $t('admin.versionTests.system') }})</span>
            <div v-if="event.message" class="data-table__sub">{{ event.message }}</div>
          </div>
        </li>
      </ul>
    </div>
  </div>

  <va-modal v-model="showFail" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="failForm.post(stepUrl(current_step.id, 'fail'), { preserveScroll: true, onSuccess: () => showFail = false })">
        <va-card-title class="m-0">{{ $t('admin.versionTests.confirmFailTitle') }}</va-card-title>
        <va-card-content class="m-0">
          <p class="mb-3">{{ $t('admin.versionTests.confirmFailText') }}</p>
          <va-textarea v-model="failForm.reason" id="failReason" :label="$t('admin.versionTests.failReason')" :min-rows="3" class="full-width" />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="failForm.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" id="confirmFail" color="danger" :disabled="failForm.processing" class="mr-2 mb-2">{{ $t('admin.versionTests.itDidNotWork') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>
  <BypassTestsModal v-model="showBypass" :app="app" :version="version" />
</template>

<script>
export default {
  layout: (h, page) => {
    // A run of a shared app's plan is one of its pages
    return h(AppLayout, () => h(SharedAppLayout, () => h(VersionLayout, () => page)))
  },
  data () {
    return {
      showFail: false,
      showBypass: false,
      confirmForm: useForm({}),
      nextForm: useForm({}),
      retryForm: useForm({}),
      ignoreForm: useForm({}),
      abandonForm: useForm({}),
      cancelForm: useForm({}),
      failForm: useForm({ reason: '' })
    }
  },
  computed: {
    // A shared app's plan is two tests, one after the other: the shared app itself,
    // and then a site added to it. They are one step as far as the org goes.
    rows () {
      return this.steps.flatMap((step) => {
        const label = this.$t('admin.versionTests.types.' + step.type, { from: step.from_version })

        if (!this.run.staged) {
          return [{ key: step.id, id: 'step' + step.id, position: step.position, plan: step.plan, label, status: step.status, failure_reason: step.failure_reason }]
        }

        const inSite = step.stage === 'site'
        const sharedStatus = inSite ? 'passed' : step.status
        const siteStatus = inSite ? step.status : 'pending'

        return [
          { key: step.id + '-core', id: 'step' + step.id, position: step.position, plan: step.plan, label: label + ' · ' + this.$t('admin.versionTests.stages.core'), status: sharedStatus, failure_reason: inSite ? null : step.failure_reason },
          { key: step.id + '-site', id: 'step' + step.id + 'Site', position: '', plan: step.plan, label: this.$t('admin.versionTests.stages.site'), status: siteStatus, failure_reason: inSite ? step.failure_reason : null }
        ]
      })
    },
    runUrl () {
      return '/admin/apps/' + this.app.slug + '/versions/' +this.version.id + '/tests/' + this.run.id
    }
  },
  methods: {
    stepUrl (id, action) {
      return this.runUrl + '/steps/' + id + '/' + action
    },
    statusColor (status) {
      return { running: 'info', passed: 'success', bypassed: 'warning', failed: 'danger', cancelled: 'textSecondary' }[status] || 'textSecondary'
    },
    stepColor (status) {
      return { pending: 'textSecondary', provisioning: 'info', needs_attention: 'danger', awaiting_confirmation: 'warning', clearing: 'info', passed: 'success', failed: 'danger' }[status] || 'textSecondary'
    },
    eventText (event) {
      return this.$t('admin.versionTests.events.' + event.type, {
        steps: event.context.steps,
        version: event.context.version || this.version.version,
        step: event.step_type ? this.$t('admin.versionTests.stepTypes.' + event.step_type) : '',
        plan: event.plan || ''
      })
    }
  }
}
</script>

<style lang="scss">
  .test-run {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;

    &__head {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-start;
      justify-content: space-between;
      gap: 1rem;
    }

    &__title {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      margin-bottom: 0.25rem;

      h2 {
        margin: 0;
        font-size: 1.25rem;
        font-weight: 700;
      }
    }

    &__buttons {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
    }

    &__panel {
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      padding: 1.25rem;
      border: 1px solid var(--va-primary);
      border-radius: 0.75rem;

      &--danger {
        border-color: var(--va-danger);
      }
    }

    &__panel-title {
      margin: 0;
      font-size: 1.0625rem;
      font-weight: 700;
    }

    &__accounts {
      display: flex;
      flex-direction: column;
      gap: 1rem;
    }

    &__account-title {
      margin: 0 0 0.5rem;
      font-size: 0.875rem;
      font-weight: 700;
    }

    &__heading {
      margin: 0 0 0.75rem;
      font-size: 1.0625rem;
      font-weight: 700;
    }

    &__log {
      display: flex;
      flex-direction: column;
      margin: 0;
      padding: 0;
      list-style: none;

      li {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 0.125rem 1rem;
        padding: 0.625rem 0;
        border-bottom: 1px solid var(--va-background-border);

        @media (min-width: 640px) {
          grid-template-columns: 11rem minmax(0, 1fr);
        }
      }
    }
  }
</style>
