<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import SupportLayout from './SupportLayout.vue'
</script>
<template>
  <Head>
    <title>{{ $t('tickets.reports.title') }} - Control Panel</title>
  </Head>

  <div class="list-toolbar">
    <div class="report-period">
      <va-select v-model="days" class="report-period__select" :label="$t('tickets.reports.period')" :options="periodOptions" value-by="value" text-by="text" @update:model-value="reload" />
      <span class="t-muted">{{ report.period.from }} → {{ report.period.to }}</span>
    </div>
    <div class="list-toolbar__actions">
      <a :href="exportUrl" class="t-link-reset"><va-button preset="secondary" border-color="primary" icon="download">{{ $t('tickets.reports.exportCsv') }}</va-button></a>
    </div>
  </div>

  <div class="t-tiles">
    <div v-for="tile in tiles" :key="tile.label" class="t-tile">
      <div class="t-tile__value">{{ tile.value }}</div>
      <div class="t-muted">{{ tile.label }}</div>
    </div>
  </div>

  <section class="report-panel report-gap">
    <h2 class="report-panel__title">{{ $t('tickets.reports.perDay') }}</h2>
    <div class="report-panel__box">
      <div class="report-bars" role="img" :aria-label="$t('tickets.reports.perDay')">
        <div v-for="day in report.per_day" :key="day.date" class="report-bars__day" :title="`${day.date}: ${day.created} / ${day.resolved}`">
          <div class="report-bars__bar report-bars__bar--created" :style="{ height: barHeight(day.created) }"></div>
          <div class="report-bars__bar report-bars__bar--resolved" :style="{ height: barHeight(day.resolved) }"></div>
        </div>
      </div>
      <div class="t-muted mt-2">
        <span class="report-key report-key--created"></span>{{ $t('tickets.reports.created') }}
        <span class="report-key report-key--resolved ml-3"></span>{{ $t('tickets.reports.resolved') }}
      </div>
    </div>
  </section>

  <div class="t-cols report-gap">
    <section class="report-panel">
      <h2 class="report-panel__title">{{ $t('tickets.reports.satisfaction') }}</h2>
      <div v-if="report.csat.count" class="report-panel__box">
        <div v-for="score in [5, 4, 3, 2, 1]" :key="score" class="report-row">
          <span class="report-row__label">{{ score }} ★</span>
          <span class="report-row__bar"><span :style="{ width: share(report.csat.distribution[score], report.csat.count) }"></span></span>
          <span class="report-row__value">{{ report.csat.distribution[score] }}</span>
        </div>
      </div>
      <div v-else class="data-table-empty">{{ $t('tickets.reports.noRatings') }}</div>
    </section>

    <section class="report-panel">
      <h2 class="report-panel__title">{{ $t('tickets.reports.timeLogged') }}</h2>
      <va-scroll-container v-if="report.time.total" class="data-table-box" horizontal>
        <table class="data-table">
          <thead>
            <tr>
              <th>{{ $t('tickets.organization') }}</th>
              <th class="data-table__number">{{ $t('tickets.reports.total') }}</th>
              <th class="data-table__number">{{ $t('tickets.time.billable') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in report.time.by_organization" :key="row.name">
              <td>{{ row.name }}</td>
              <td class="data-table__number">{{ fmt(row.minutes) }}</td>
              <td class="data-table__number">{{ fmt(row.billable) }}</td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>
      <div v-else class="data-table-empty">{{ $t('tickets.reports.noTime') }}</div>
    </section>

    <section v-for="table in tables" :key="table.key" class="report-panel">
      <h2 class="report-panel__title">{{ table.title }}</h2>
      <va-scroll-container class="data-table-box" horizontal>
        <table class="data-table">
          <thead>
            <tr>
              <th>{{ $t('tickets.reports.name') }}</th>
              <th class="data-table__number">{{ $t('tickets.reports.tickets') }}</th>
              <th class="data-table__number">{{ $t('tickets.reports.firstResponse') }}</th>
              <th class="data-table__number">{{ $t('tickets.reports.rating') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in table.rows" :key="row.name">
              <td>{{ row.name }}</td>
              <td class="data-table__number">{{ row.tickets }}</td>
              <td class="data-table__number">{{ fmt(row.first_response) }}</td>
              <td class="data-table__number">{{ row.csat ?? '-' }}</td>
            </tr>
            <tr v-if="!table.rows.length"><td colspan="4" class="data-table__muted">-</td></tr>
          </tbody>
        </table>
      </va-scroll-container>
    </section>
  </div>
</template>
<script>
import { router } from '@inertiajs/vue3'

export default {
  layout: (h, page) => h(AppLayout, () => h(SupportLayout, () => page)),
  props: {
    report: Object,
    range: Number,
  },
  data () {
    return { days: this.range ?? 30 }
  },
  computed: {
    periodOptions () {
      return [7, 30, 90, 365].map(value => ({ value, text: this.$t('tickets.reports.lastDays', { count: value }) }))
    },
    exportUrl () {
      return `/admin/support/reports/export.csv?from=${this.report.period.from}&to=${this.report.period.to}`
    },
    tiles () {
      const r = this.report
      const percent = value => value === null ? '-' : `${value}%`
      return [
        { label: this.$t('tickets.reports.created'), value: r.totals.created },
        { label: this.$t('tickets.reports.resolved'), value: r.totals.resolved },
        { label: this.$t('tickets.reports.openNow'), value: r.totals.open_now },
        { label: this.$t('tickets.reports.unassigned'), value: r.totals.unassigned_now },
        { label: this.$t('tickets.reports.firstResponseMedian'), value: this.fmt(r.first_response.median) },
        { label: this.$t('tickets.reports.resolutionMedian'), value: this.fmt(r.resolution.median) },
        { label: this.$t('tickets.reports.slaFirst'), value: percent(r.sla.first_response.percent) },
        { label: this.$t('tickets.reports.slaResolution'), value: percent(r.sla.resolution.percent) },
        { label: this.$t('tickets.reports.satisfactionAverage'), value: r.csat.average ?? '-' },
      ]
    },
    tables () {
      return [
        { key: 'priority', title: this.$t('tickets.reports.byPriority'), rows: this.report.by_priority },
        { key: 'category', title: this.$t('tickets.reports.byCategory'), rows: this.report.by_category },
        { key: 'assignee', title: this.$t('tickets.reports.byAssignee'), rows: this.report.by_assignee },
        { key: 'organization', title: this.$t('tickets.reports.byOrganization'), rows: this.report.by_organization },
      ]
    },
    peak () {
      return Math.max(1, ...this.report.per_day.map(day => Math.max(day.created, day.resolved)))
    },
  },
  methods: {
    reload () {
      router.get('/admin/support/reports', { days: this.days }, { preserveState: true, replace: true })
    },
    fmt (minutes) {
      if (minutes === null || minutes === undefined) return '-'
      const hours = Math.floor(minutes / 60)
      const rest = minutes % 60
      if (hours === 0) return `${rest}m`
      return rest ? `${hours}h ${rest}m` : `${hours}h`
    },
    barHeight (count) {
      return `${Math.round((count / this.peak) * 100)}%`
    },
    share (count, total) {
      return `${Math.round((count / total) * 100)}%`
    },
  },
}
</script>
<style lang="scss">
  .report-period {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.5rem 1rem;

    &__select {
      width: 14rem;
    }

    .t-muted {
      padding-bottom: 0.5rem;
    }
  }

  .report-gap {
    margin-top: 1.5rem;
  }

  .report-panel {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    min-width: 0;

    &__title {
      margin: 0;
      font-size: 1.0625rem;
      font-weight: 700;
    }

    &__box {
      padding: 1rem 1.25rem;
      border: 1px solid var(--va-background-border);
      border-radius: 0.75rem;
    }
  }

  .report-bars {
    display: flex;
    align-items: flex-end;
    gap: 2px;
    height: 8rem;
    padding: 0 0 1px;
    border-bottom: 1px solid var(--va-background-border);

    &__day { flex: 1; display: flex; align-items: flex-end; gap: 1px; height: 100%; min-width: 2px; }
    &__bar { flex: 1; min-height: 1px; border-radius: 1px 1px 0 0; }
    &__bar--created { background: var(--va-primary); }
    &__bar--resolved { background: var(--va-success); }
  }

  .report-key {
    display: inline-block;
    width: 0.8em;
    height: 0.8em;
    margin-right: 0.3em;
    border-radius: 2px;

    &--created { background: var(--va-primary); }
    &--resolved { background: var(--va-success); }
  }

  .report-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.4rem;

    &__label { width: 3em; }
    &__bar { flex: 1; height: 0.8rem; background: var(--va-background-secondary); border-radius: 3px; overflow: hidden; }
    &__bar > span { display: block; height: 100%; background: var(--va-warning); }
    &__value { width: 2.5em; text-align: right; }
  }
</style>
