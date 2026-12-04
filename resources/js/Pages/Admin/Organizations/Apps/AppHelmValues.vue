<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppsLayout from './AppsLayout.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { stringify } from 'yaml'

</script>
<template>
  <Head>
    <title>{{ $t('admin.apps.helmValuesPageTitle') }}</title>
  </Head>
  <div v-if="!charts.length" class="data-table-empty">
    <va-icon name="code" size="2rem" />
    <div>{{ $t('admin.apps.helmValuesEmpty') }}</div>
  </div>
  <settings-section
    v-for="chart in charts"
    :key="chart.name"
    stacked
    icon="code"
    :title="chart.name"
    :description="$t('admin.apps.helmValuesDescription')"
  >
    <pre class="helm-values">{{ toYaml(chart.values) }}</pre>
  </settings-section>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(AppsLayout, () => page))
  },
  props: {
    app: Object,
    organization: Object,
    charts: Array
  },
  methods: {
    toYaml (values) {
      return stringify(values ?? {})
    }
  }
}
</script>

<style lang="scss">
  .helm-values {
    max-height: 600px;
    margin: 0;
    padding: 1rem;
    overflow: auto;
    font-size: 0.8125rem;
    line-height: 1.5;
    white-space: pre-wrap;
    word-break: break-word;
    border: 1px solid var(--va-background-border);
    border-radius: 0.5rem;
    background: var(--va-background-element);
  }
</style>
