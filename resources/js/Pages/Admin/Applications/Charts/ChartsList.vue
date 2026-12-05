<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppsLayout from '../AppsLayout.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ app.name }} - {{ $t('admin.charts.charts') }} - Control Panel</title>
  </Head>
  <p class="data-table__muted mt-0 mb-4">{{ $t('admin.charts.intro') }}</p>
  <div v-if="sources.length" class="charts-attach mb-4">
    <va-select
      v-model="attachForm.chart_source_id"
      id="chartSource"
      class="charts-attach__source"
      :label="$t('admin.charts.source')"
      :options="sources"
      value-by="id"
      text-by="name"
      :error="$page.props.errors.chart_source_id"
      :error-messages="$page.props.errors.chart_source_id"
    />
    <va-input
      v-model="attachForm.chart_name"
      id="chartName"
      class="charts-attach__name"
      :label="$t('admin.charts.chartName')"
      :placeholder="app.slug"
      :error="$page.props.errors.chart_name"
      :error-messages="$page.props.errors.chart_name"
    />
    <va-button
      id="attachChart"
      icon="add"
      :loading="attachForm.processing"
      :disabled="attachForm.processing || !attachForm.chart_source_id"
      @click="attachForm.post('/admin/apps/' + app.slug + '/charts')"
    >{{ $t('admin.charts.add') }}</va-button>
  </div>
  <div v-if="!charts.length" class="data-table-empty">
    <va-icon name="sailing" size="2rem" />
    <div>{{ $t('admin.charts.noCharts') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th class="data-table__shrink">{{ $t('admin.charts.inUse') }}</th>
          <th>{{ $t('admin.charts.name') }}</th>
          <th>{{ $t('admin.charts.chart') }}</th>
          <th>{{ $t('admin.charts.deployedBy') }}</th>
          <th>{{ $t('admin.charts.usage') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="chart in charts" :key="chart.id" :id="'chart' + chart.id">
          <td class="data-table__shrink">
            <va-icon
              :name="chart.in_use ? 'check_circle' : 'radio_button_unchecked'"
              :color="chart.in_use ? 'success' : 'textSecondary'"
              :title="chart.in_use ? $t('admin.charts.inUse') : ''"
            />
          </td>
          <td>
            <span class="data-table__name">{{ chart.name }}</span>
            <va-chip v-if="chart.is_default" size="small" color="info" class="ml-2">{{ $t('admin.charts.default') }}</va-chip>
          </td>
          <td>
            <div class="data-table__stack">
              <span class="font-mono">{{ chart.chart_name }}</span>
              <span class="data-table__sub">{{ chart.helm_repo }}</span>
            </div>
          </td>
          <td>{{ chart.source }}</td>
          <td class="data-table__muted">{{ $t('admin.charts.usageSummary', { groups: chart.groups, versions: chart.versions, plans: chart.plans }) }}</td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(AppsLayout, () => page))
  },
  props: {
    app: Object,
    charts: Array,
    sources: {
      type: Array,
      default: () => []
    },
    errors: Object
  },
  data () {
    return {
      attachForm: useForm({ chart_source_id: this.sources.length === 1 ? this.sources[0].id : null, chart_name: '' }),
    }
  }
}
</script>

<style lang="scss">
  .charts-attach {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.75rem;

    &__source {
      flex: 0 1 14rem;
    }

    &__name {
      flex: 1 1 14rem;
      max-width: 22rem;
    }
  }
</style>
