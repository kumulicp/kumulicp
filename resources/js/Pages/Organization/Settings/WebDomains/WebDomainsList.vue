<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import OrganizationFilterControl from '@/components/OrganizationFilterControl.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link, router } from '@inertiajs/vue3'
import NewDomainModal from './modals/NewDomainModal.vue'

</script>
<template>
  <Head>
    <title>{{ $t('organization.webDomains.domains') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('organization.webDomains.webDomains')"
      :subtitle="$t('organization.webDomains.domainCount', meta.total)"
      icon="language"
    >
      <template #actions>
        <organization-filter-control :selected="organization_filter" />
        <template v-if="addMode">
          <va-button v-if="addMode === 'modal'" id="addDomain" icon="add" @click="showAddDomain = !showAddDomain">{{ $t('organization.webDomains.addDomain') }}</va-button>
          <Link v-else id="connect" href="/settings/domains/connect">
            <va-button id="addDomain" icon="add">{{ $t('organization.webDomains.addDomain') }}</va-button>
          </Link>
        </template>
      </template>
    </settings-header>

    <va-card-content>
      <div v-if="domains.length === 0" class="data-table-empty">
        <va-icon name="language" size="2rem" />
        <div>{{ $t('organization.webDomains.noDomains') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('organization.webDomains.domainName') }}</th>
              <th>{{ $t('organization.webDomains.pointsTo') }}</th>
              <th v-if="suborganization_count > 0">{{ $t('organization.organization') }}</th>
              <th>{{ $t('organization.webDomains.registered') }}</th>
              <th>{{ $t('organization.webDomains.expires') }}</th>
              <th>{{ $t('admin.apps.status') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="domain in domains" :key="domain.name">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="language" size="2.25rem" />
                  <div class="data-table__stack">
                    <Link :href="'/settings/domains/'+domain.name" class="data-table__name">{{ domain.name }}</Link>
                    <span v-if="domain.email_status === 'activating'" class="data-table__sub">
                      {{ $t('organization.webDomains.emailActivating') }}<template v-if="domain.type === 'custom'">. {{ $t('organization.webDomains.confirmDnsSettings') }}</template>
                    </span>
                    <span v-else-if="domain.email_status === 'waiting_dns' && domain.type === 'organization'" class="data-table__sub">
                      {{ $t('organization.webDomains.waitingDns') }}
                    </span>
                  </div>
                </div>
              </td>
              <td>
                <Link v-if="domain.app?.id" :href="'/apps/'+domain.app.id+'/edit'">{{ domain.app.name }}</Link>
                <span v-else class="data-table__muted">—</span>
              </td>
              <td v-if="suborganization_count > 0" class="data-table__muted">{{ domain.organization.name }}</td>
              <td class="data-table__muted">{{ domain.registered || '—' }}</td>
              <td class="data-table__muted">{{ domain.expires || '—' }}</td>
              <td>
                <va-chip size="small" :color="statusColor(domain.status)" class="domain-status">{{ domain.status }}</va-chip>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="meta.pages" input @update:modelValue="changePage" />
    </va-card-content>
  </va-card>

  <new-domain-modal v-if="can.register_domains || can.transfer_domains" :showModal="showAddDomain" @update:showModal="showAddDomain = $event" />
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => page)
  },
  props: {
    domains: Object,
    can: Object,
    suborganization_count: Number,
    organization_filter: Number,
    meta: Object
  },
  data () {
    return {
      curPageValue: this.meta.page,
      showAddDomain: false
    }
  },
  computed: {
    // How a new domain is added: registering or transferring one opens a dialog, connecting one has a page
    addMode () {
      if (this.can.register_domains || this.can.transfer_domains) {
        return this.can.add_domains ? 'modal' : null
      }

      return this.can.connect_domains ? 'connect' : null
    }
  },
  methods: {
    // Green once it works, orange while something is still happening to it
    statusColor (status) {
      return status === 'active' ? 'success' : 'warning'
    },
    changePage () {
      const url = location.protocol + '//' + location.host + location.pathname
      // The page's own organization filter stays set on the next page
      const organization = this.organization_filter ? '&organization=' + this.organization_filter : ''
      router.visit(url + '?page=' + this.curPageValue + organization, { method: 'get', preserveScroll: true })
    }
  }
}
</script>

<style lang="scss">
  .domain-status {
    text-transform: capitalize;
  }
</style>
