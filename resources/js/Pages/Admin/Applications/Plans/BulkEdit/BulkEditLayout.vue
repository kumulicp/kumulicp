<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'

</script>
<template>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.plans.bulkEdit')"
      :subtitle="$page.props.app.name + ' · ' + $t('admin.plans.planCount', planCount)"
      :image="'/images/' + $page.props.app.slug + '.png'"
    >
      <template #actions>
        <Link :href="'/admin/apps/' + $page.props.app.slug + '/plans'">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('admin.plans.plans') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <va-tabs v-model="value" hide-slider>
        <template #tabs>
          <Link v-for="(tab, index) in tabs" :href="tab.url" :key="index">
            <va-tab :key="tab.title" :name="tab.title">{{ tab.title }}</va-tab>
          </Link>
        </template>
      </va-tabs>
      <va-separator class="mb-4" />
      <slot></slot>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  data () {
    const app = this.$page.props.app
    const planIds: number[] = this.$page.props.plan_ids ?? []
    const queryString = planIds.map((id: number) => `plans[]=${id}`).join('&')
    const basePath = '/admin/apps/' + app.slug + '/plans/bulk-edit'
    const pathname = (new URL(window.location.href)).pathname

    const tabs = [
      {
        title: this.$t('common.view'),
        url: basePath + '?' + queryString
      },
      {
        title: this.$t('admin.plans.settings'),
        url: basePath + '/edit?' + queryString
      },
      // Which features are on is chosen when the app is activated in a single-organization install
      ...(this.$page.props.tenancy.single
        ? []
        : [{
            title: this.$t('admin.plans.features'),
            url: basePath + '/features?' + queryString
          }]),
      {
        title: this.$t('admin.plans.helmChartValues'),
        url: basePath + '/configurations?' + queryString
      }
    ]

    // Every tab's address starts with the View tab's, so compare the whole path
    const value = tabs.find(tab => tab.url.split('?')[0] === pathname)?.title ?? this.$t('common.view')

    return {
      tabs,
      value,
      planCount: planIds.length
    }
  }
}
</script>

<style lang="scss">
  // A setting per row, a plan per column; the setting names stay put while the plans scroll sideways
  .bulk-edit-table {
    th,
    td {
      vertical-align: middle;
    }

    .setting-col,
    .setting-label {
      position: sticky;
      left: 0;
      z-index: 1;
      min-width: 220px;
    }

    .setting-label {
      background: var(--va-background-primary);
      font-weight: 600;
    }

    .plan-col {
      min-width: 220px;
    }

    .section-header td {
      background: var(--va-background-element);
      font-size: 0.75rem;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      color: var(--va-text-secondary);
    }

    .pl-4 {
      padding-left: 2rem !important;
    }
  }

  .bulk-edit {
    &__actions,
    &__buttons {
      display: flex;
      flex-wrap: wrap;
      gap: 0.5rem;
    }

    &__actions {
      margin-top: 1.25rem;
    }

    &__block {
      margin-top: 2rem;
    }

    &__heading {
      margin: 0 0 0.25rem;
      font-size: 1.0625rem;
      font-weight: 700;
    }

    &__plans {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr));
      gap: 1rem;
    }

    &__plan,
    &__new-config {
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      padding: 1rem 1.25rem;
      border: 1px solid var(--va-background-border);
      border-radius: 0.75rem;
    }

    &__new-config {
      margin-top: 1.25rem;
    }

    &__feature {
      display: grid;
      grid-template-columns: minmax(0, 2fr) minmax(0, 3fr) auto;
      align-items: end;
      gap: 0.5rem;
    }

    &__new-config-fields {
      display: grid;
      grid-template-columns: minmax(0, 1fr);
      align-items: start;
      gap: 1rem;

      @media (min-width: 768px) {
        grid-template-columns: repeat(3, minmax(0, 1fr));
      }
    }
  }
</style>
