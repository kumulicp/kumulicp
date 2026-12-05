<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { router } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.logs.logs') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.logs.logs')"
      :subtitle="$t('admin.logs.logCount', meta.total)"
      icon="receipt_long"
    />

    <va-card-content>
      <div v-if="logs.length === 0" class="data-table-empty">
        <va-icon name="receipt_long" size="2rem" />
        <div>{{ $t('admin.logs.noLogs') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('admin.logs.level') }}</th>
              <th>{{ $t('admin.logs.organization') }}</th>
              <th>{{ $t('admin.logs.message') }}</th>
              <th>{{ $t('admin.logs.time') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(log, index) in logs" :key="index">
              <td><va-chip size="small" :color="levelColor(log.level)" :outline="levelColor(log.level) === 'textSecondary'" class="log-level">{{ log.level }}</va-chip></td>
              <td class="data-table__muted">{{ log.organization || '—' }}</td>
              <td class="log-message">{{ log.message }}</td>
              <td class="data-table__muted data-table__nowrap">{{ log.time }}</td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="meta.pages" input @update:modelValue="changePage" />
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    logs: Object,
    meta: Object
  },
  data () {
    return {
      curPageValue: this.meta.page
    }
  },
  methods: {
    // Monolog's level names: the ones that need someone to look are coloured
    levelColor (level) {
      const name = String(level ?? '').toLowerCase()
      if (['emergency', 'alert', 'critical', 'error'].includes(name)) return 'danger'
      if (name === 'warning') return 'warning'
      if (['notice', 'info'].includes(name)) return 'info'

      return 'textSecondary'
    },
    changePage () {
      const url = location.protocol + '//' + location.host + location.pathname
      router.visit(url + '?page=' + this.curPageValue, { method: 'get', preserveScroll: true })
    }
  }
}
</script>

<style lang="scss">
  .log-level {
    text-transform: capitalize;
  }

  .log-message {
    min-width: 16rem;
    overflow-wrap: anywhere;
  }
</style>
