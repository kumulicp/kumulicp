<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import OrganizationFilterControl from '@/components/OrganizationFilterControl.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('organization.groups.groups') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('organization.groups.groups')"
      :subtitle="$t('organization.groups.groupCount', groups.length)"
      icon="groups"
    >
      <template #actions>
        <organization-filter-control :selected="organization_filter" />
        <list-search v-if="groups.length > 0" v-model="search" />
        <va-button v-if="$page.props.auth.status !== 'deactivated'" id="addGroup" icon="add" @click="showAddGroup = !showAddGroup">{{ $t('organization.groups.createGroup') }}</va-button>
      </template>
    </settings-header>

    <va-card-content>
      <div v-if="groups.length === 0" class="data-table-empty">
        <va-icon name="groups" size="2rem" />
        <div>{{ $t('organization.groups.noGroups') }}</div>
      </div>
      <div v-else-if="filteredGroups.length === 0" class="data-table-empty">
        <va-icon name="search_off" size="2rem" />
        <div>{{ $t('common.noMatches') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('common.name') }}</th>
              <th>{{ $t('organization.groups.category') }}</th>
              <th v-if="multiple_orgs">{{ $t('organization.organization') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="group in pagedGroups" :key="'group' + group.slug">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="groups" size="2.25rem" />
                  <Link :href="'/groups/'+group.slug+'?organization='+group.organization_id" class="data-table__name">{{ group.name }}</Link>
                </div>
              </td>
              <td>
                <va-chip size="small" outline color="textSecondary">{{ group.category }}</va-chip>
              </td>
              <td v-if="multiple_orgs" class="data-table__muted">{{ group.organization }}</td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <Link :href="'/groups/'+group.slug+'?organization='+group.organization_id">
                    <va-button
                      preset="plain"
                      icon="edit"
                      :title="$t('common.edit')"
                      :aria-label="$t('common.edit')"
                    />
                  </Link>
                  <va-button
                    :id="'delete-'+group.slug"
                    preset="plain"
                    color="danger"
                    icon="delete"
                    :title="$t('common.delete')"
                    :aria-label="$t('common.delete')"
                    @click="showRemoveGroupModal(group)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="pages" input />
    </va-card-content>
  </va-card>

  <va-modal v-model="showAddGroup" no-outside-dismiss no-padding>
    <template #content="{ ok }">
      <form @submit.prevent="save()">
        <va-card-title>{{ $t('organization.groups.addGroup') }}</va-card-title>
        <va-card-content>
          <va-input v-model="form.name"
            id="name"
            immediateValidation
            required-mark :label="$t('organization.groups.groupName')"
            class="mb-3"
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name" />
          <va-select v-model="form.category"
            id="category"
            required-mark
            immediateValidation
            :label="$t('organization.groups.groupType')"
            :options="categoryOptions"
            text-by="text"
            value-by="value"
            :placeholder="form.category.text"
            :error="$page.props.errors.category"
            :error-messages="$page.props.errors.category" />
          <va-select v-if="chooseOrganization"
            v-model="form.organization"
            id="organization"
            class="mt-3"
            :label="$t('organization.organization')"
            :options="organizationOptions"
            text-by="text"
            value-by="value"
            :error="$page.props.errors.organization"
            :error-messages="$page.props.errors.organization" />
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" id="submit" class="mr-2 mb-2" :disabled="form.processing">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>
  <va-modal v-model="showRemoveGroup" hide-default-actions :title="$t('organization.groups.removeTitle', { name: removeGroup.name })"
    :message="$t('organization.groups.removeMessage', { name: removeGroup.name })">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button color="danger"
        id="delete"
        @click="remove.delete('/groups/'+removeGroup.slug+'?organization='+removeGroup.organization_id); showRemoveGroup = !showRemoveGroup">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    categories: Object,
    multiple_orgs: Boolean,
    organization_filter: Number,
    errors: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 10,
      search: '',
      showAddGroup: false,
      showRemoveGroup: false,
      removeGroup: {},
      categoryOptions: [
        {
          text: this.$t('organization.groups.department'),
          value: 'departments'
        },
        {
          text: this.$t('organization.groups.team'),
          value: 'teams'
        },
        {
          text: this.$t('organization.groups.project'),
          value: 'projects'
        },
        {
          text: this.$t('organization.groups.ministry'),
          value: 'ministries'
        },
        {
          text: this.$t('organization.groups.other'),
          value: 'others'
        }
      ],
      form: useForm({
        name: '',
        category: '',
        // The organization the page is filtered to, else the user's own (the first option)
        organization: this.organization_filter ?? this.$page.props.org_filter?.options?.[0]?.id ?? null
      }),
      remove: useForm({})
    }
  },
  computed: {
    // Which organization the group is for is asked when none is chosen for every page
    chooseOrganization () {
      const filter = this.$page.props.org_filter
      return Boolean(filter?.enabled && !filter?.selected)
    },
    organizationOptions () {
      return (this.$page.props.org_filter?.options ?? []).map((option) => ({ text: option.name, value: option.id }))
    },
    groups () {
      const groups = []
      for (const category of Object.values(this.categories)) {
        for (const group of Object.values(category.groups)) {
          groups.push({
            slug: group.slug,
            name: group.name,
            category: category.name,
            organization_id: group.organization_id,
            organization: group.organization
          })
        }
      }
      return groups
    },
    // Every group whose name, category or organization has the search in it
    filteredGroups () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.groups
      }

      return this.groups.filter((group) => [group.name, group.category, group.organization]
        .some((value) => (value ?? '').toLowerCase().includes(search)))
    },
    pages () {
      return Math.ceil(this.filteredGroups.length / this.pageSize)
    },
    pagedGroups () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.filteredGroups.slice(start, start + this.pageSize)
    }
  },
  watch: {
    // A new search starts on its first page, which always exists
    search () {
      this.curPageValue = 1
    },
    // So does a list that got shorter (the last group on a page was removed)
    pages (value) {
      if (this.curPageValue > Math.max(1, value)) {
        this.curPageValue = Math.max(1, value)
      }
    }
  },
  methods: {
    save () {
      // With the filter set for every page, the server makes the group for that organization
      this.form.transform((data) => ({ ...data, organization: this.chooseOrganization ? data.organization : undefined })).post('/groups')
    },
    showRemoveGroupModal (group) {
      this.removeGroup = group
      this.showRemoveGroup = !this.showRemoveGroup
    }
  }
}
</script>
