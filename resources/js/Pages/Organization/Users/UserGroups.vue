<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import UserLayout from './UserLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.users.userGroups') }} - Control Panel</title>
  </Head>
  <div class="user-groups">
    <div v-if="groups.length === 0" class="data-table-empty">
      <va-icon name="groups" size="2rem" />
      <div>{{ $t('organization.groups.noGroupsAvailable') }}</div>
      <div class="text-sm">{{ $t('organization.users.noGroupsDescription') }}</div>
      <Link href="/groups"><va-button icon="add">{{ $t('organization.groups.addGroupsHere') }}</va-button></Link>
    </div>
    <template v-else>
      <div class="list-toolbar">
        <list-search v-model="search" />
      </div>

      <div v-if="filteredGroups.length === 0" class="data-table-empty">
        <va-icon name="search_off" size="2rem" />
        <div>{{ $t('common.noMatches') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal style="height: auto">
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('organization.groups.groupName') }}</th>
              <th>{{ $t('admin.apps.status') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="group in filteredGroups" :key="group.slug">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="groups" size="2.25rem" />
                  <span class="data-table__name">{{ group.name }}</span>
                </div>
              </td>
              <td>
                <va-chip v-if="user_groups.includes(group.slug)" size="small" color="success" icon="check_circle">{{ $t('organization.groups.member') }}</va-chip>
                <va-chip v-else size="small" outline color="textSecondary">{{ $t('organization.groups.notMember') }}</va-chip>
              </td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <Link v-if="user_groups.includes(group.slug)" :href="'/users/'+user.id+'/groups/'+group.slug+'/remove'">
                    <va-button size="small" preset="secondary" color="danger" class="user-groups__toggle">{{ $t('organization.groups.removeFromGroup') }}</va-button>
                  </Link>
                  <Link v-else :href="'/users/'+user.id+'/groups/'+group.slug+'/add'">
                    <va-button size="small" class="user-groups__toggle">{{ $t('organization.groups.addToGroup') }}</va-button>
                  </Link>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>
    </template>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(UserLayout, () => page))
  },
  props: {
    user: Object,
    groups: Object
  },
  data () {
    const groups = []
    for (const group of this.user.groups) {
      groups.push(group.slug)
    }

    return {
      user_groups: groups,
      search: ''
    }
  },
  computed: {
    filteredGroups () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.groups
      }

      return this.groups.filter((group) => (group.name ?? '').toLowerCase().includes(search))
    }
  }
}
</script>

<style lang="scss">
  // Add and remove are the same width, so the buttons line up down the page
  .user-groups__toggle {
    min-width: 10.5rem;
  }
</style>
