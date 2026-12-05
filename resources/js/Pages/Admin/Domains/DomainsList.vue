<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import DomainsLayout from './DomainsLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import { Link } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('admin.domains.domains') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <list-search v-if="domains.length > 0" v-model="search" />
    <p class="data-table__muted m-0 list-toolbar__actions">{{ $t('admin.domains.domainCount', domains.length) }}</p>
  </div>

  <div v-if="domains.length === 0" class="data-table-empty">
    <va-icon name="language" size="2rem" />
    <div>{{ $t('admin.domains.noDomains') }}</div>
  </div>
  <div v-else-if="filteredDomains.length === 0" class="data-table-empty">
    <va-icon name="search_off" size="2rem" />
    <div>{{ $t('common.noMatches') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('admin.domains.domainName') }}</th>
          <th>{{ $t('admin.domains.user') }}</th>
          <th>{{ $t('admin.domains.created') }}</th>
          <th>{{ $t('admin.domains.expires') }}</th>
          <th class="text-center">{{ $t('admin.domains.isLocked') }}</th>
          <th class="text-center">{{ $t('admin.domains.autoRenew') }}</th>
          <th class="text-center">{{ $t('admin.domains.whoisGuard') }}</th>
          <th class="text-center">{{ $t('admin.domains.isPremium') }}</th>
          <th class="text-center">{{ $t('admin.domains.isNamecheapDns') }}</th>
          <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="domain in pagedDomains" :key="domain.id">
          <td>
            <div class="data-table__person">
              <entity-tile icon="language" size="2.25rem" />
              <div class="data-table__stack">
                <Link :href="'/admin/service/domains/'+domain.id" class="data-table__name">{{ domain.name }}</Link>
                <span class="data-table__sub">{{ $t('admin.domains.id') }} {{ domain.id }}</span>
              </div>
            </div>
          </td>
          <td class="data-table__nowrap">{{ domain.user }}</td>
          <td class="data-table__muted data-table__nowrap">{{ domain.created }}</td>
          <td class="data-table__nowrap">
            <div class="data-table__stack">
              <span :class="{ 'data-table__muted': !isOn(domain.is_expired) }">{{ domain.expires }}</span>
              <va-chip v-if="isOn(domain.is_expired)" size="small" color="danger">{{ $t('admin.domains.isExpired') }}</va-chip>
            </div>
          </td>
          <td v-for="flag in ['is_locked', 'auto_renew', 'whois_guard', 'is_premium', 'is_our_dns']" :key="flag" class="text-center">
            <va-icon v-if="isOn(domain[flag])" name="check" color="success" size="1.25rem" />
            <span v-else class="data-table__muted">—</span>
          </td>
          <td class="data-table__shrink">
            <div class="data-table__actions">
              <Link :href="'/admin/service/domains/'+domain.name">
                <va-button
                  preset="plain"
                  icon="sync"
                  :title="$t('admin.domains.updateDb')"
                  :aria-label="$t('admin.domains.updateDb')"
                />
              </Link>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="pages" input />
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(DomainsLayout, () => page))
  },
  props: {
    domains: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 20,
      search: ''
    }
  },
  computed: {
    // Every domain whose name, id or user has the search in it
    filteredDomains () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.domains
      }

      return this.domains.filter((domain) => [domain.name, domain.id, domain.user]
        .some((value) => String(value ?? '').toLowerCase().includes(search)))
    },
    pages () {
      return Math.ceil(this.filteredDomains.length / this.pageSize)
    },
    pagedDomains () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.filteredDomains.slice(start, start + this.pageSize)
    }
  },
  watch: {
    // A new search starts on its first page, which always exists
    search () {
      this.curPageValue = 1
    }
  },
  methods: {
    // The registrars say yes with a boolean or with the word
    isOn (value) {
      return value === true || String(value).toLowerCase() === 'true'
    }
  }
}
</script>
