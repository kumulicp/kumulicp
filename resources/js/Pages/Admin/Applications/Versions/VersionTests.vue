<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import VersionLayout from './VersionLayout.vue'
import BypassTestsModal from '@/components/BypassTestsModal.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.versionTests.title', { version: version.version }) }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <h2 class="version-tests__title">{{ $t('admin.versionTests.history') }}</h2>
    <div class="list-toolbar__actions">
      <va-button v-if="version.can_bypass" id="bypassTests" preset="secondary" border-color="danger" color="danger" @click="showBypass = true">{{ $t('admin.versions.bypassTests') }}</va-button>
      <va-button
        v-if="version.gate !== 'running' && !active_run"
        id="runTests"
        icon="play_arrow"
        :loading="startForm.processing"
        :disabled="startForm.processing"
        @click="startForm.post('/admin/apps/' + app.slug + '/versions/' +version.id + '/tests')"
      >{{ $t('admin.versions.runTests') }}</va-button>
    </div>
  </div>
  <BypassTestsModal v-model="showBypass" :app="app" :version="version" />
  <va-alert v-if="active_run" id="activeRun" color="info" icon="info" class="w-full mb-4">
    {{ $t('admin.versionTests.activeElsewhere', { app: active_run.app, version: active_run.version }) }}
    <Link :href="active_run.url">{{ $t('admin.versionTests.openActive') }}</Link>
  </va-alert>
  <div v-if="runs.length === 0" id="noRuns" class="data-table-empty">
    <va-icon name="science" size="2rem" />
    <div>{{ $t('admin.versionTests.noRuns') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('admin.versionTests.run') }}</th>
          <th>{{ $t('admin.versionTests.result') }}</th>
          <th class="data-table__number">{{ $t('admin.versionTests.stepsCount') }}</th>
          <th>{{ $t('admin.versionTests.startedBy') }}</th>
          <th>{{ $t('admin.versionTests.started') }}</th>
          <th>{{ $t('admin.versionTests.finished') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="run in runs" :key="run.id">
          <td><Link :href="'/admin/apps/' + app.slug + '/versions/' +version.id + '/tests/' + run.id" class="data-table__name">#{{ run.id }}</Link></td>
          <td><va-chip size="small" :color="statusColor(run.status)">{{ $t('admin.versionTests.status.' + run.status) }}</va-chip></td>
          <td class="data-table__number">{{ run.steps }}</td>
          <td>{{ run.started_by }}</td>
          <td class="data-table__muted data-table__nowrap">{{ run.created_at }}</td>
          <td class="data-table__muted data-table__nowrap">{{ run.finished_at }}</td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>
</template>

<script>
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(VersionLayout, () => page))
  },
  props: {
    app: Object,
    version: Object,
    runs: Array,
    active_run: Object,
    errors: Object
  },
  data () {
    return {
      showBypass: false,
      startForm: useForm({})
    }
  },
  methods: {
    statusColor (status) {
      return { running: 'info', passed: 'success', bypassed: 'warning', failed: 'danger', cancelled: 'textSecondary' }[status] || 'textSecondary'
    }
  }
}
</script>

<style lang="scss">
  .version-tests__title {
    margin: 0;
    font-size: 1.0625rem;
    font-weight: 700;
  }
</style>
