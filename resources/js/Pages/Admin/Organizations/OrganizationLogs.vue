<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import OrganizationLayout from './OrganizationLayout.vue'
import { router } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.organizations.logs') }} - Control Panel</title>
  </Head>
  <div v-if="logs.length === 0" class="data-table-empty">
    <va-icon name="receipt_long" size="2rem" />
    <div>{{ $t('admin.logs.noLogs') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable" id="logsList">
      <thead>
        <tr>
          <th>{{ $t('admin.organizations.level') }}</th>
          <th>{{ $t('admin.organizations.message') }}</th>
          <th>{{ $t('admin.organizations.time') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(log, index) in logs" :key="index">
          <td><va-chip size="small" :color="levelColor(log.level)" :outline="levelColor(log.level) === 'textSecondary'" class="log-level">{{ log.level }}</va-chip></td>
          <td class="log-message">{{ log.message }}</td>
          <td class="data-table__muted data-table__nowrap">{{ log.time }}</td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="meta.pages > 1" class="mt-4 justify-center" v-model="curPageValue" :pages="meta.pages" input @update:modelValue="changePage" />
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(OrganizationLayout, () => page))
  },
  props: {
    organization: Object,
    logs: Object,
    meta: Object
  },
  data () {
    return {
      curPageValue: this.meta.page
    }
  },
  watch: {
    // Inertia reuses this component between visits (e.g. the Logs tab), so keep in sync with the server.
    'meta.page' (page) {
      this.curPageValue = page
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
    changePage (page) {
      if (page === this.meta.page) {
        return
      }
      router.get(location.pathname, { page }, { preserveScroll: true, preserveState: true })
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
