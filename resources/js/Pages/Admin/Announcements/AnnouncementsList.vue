<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import ListSearch from '@/components/ListSearch.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('admin.announcement.title') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.announcement.title')"
      :subtitle="$t('admin.announcement.announcementCount', announcements.length)"
      icon="campaign"
    >
      <template #actions>
        <list-search v-if="announcements.length > 0" v-model="search" />
        <va-button id="addAnnouncement" icon="add" @click="showAddAnnouncement = !showAddAnnouncement">{{ $t('admin.announcement.addAnnouncement') }}</va-button>
      </template>
    </settings-header>

    <va-card-content>
      <div v-if="announcements.length === 0" class="data-table-empty">
        <va-icon name="campaign" size="2rem" />
        <div>{{ $t('admin.announcement.noAnnouncements') }}</div>
      </div>
      <div v-else-if="filteredAnnouncements.length === 0" class="data-table-empty">
        <va-icon name="search_off" size="2rem" />
        <div>{{ $t('common.noMatches') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('admin.announcement.title') }}</th>
              <th>{{ $t('admin.announcement.summary') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="announcement in pagedAnnouncements" :key="announcement.id">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="campaign" size="2.25rem" />
                  <Link :href="'/admin/service/announcements/'+announcement.id+'/edit'" class="data-table__name">{{ announcement.title }}</Link>
                </div>
              </td>
              <td class="data-table__muted">{{ announcement.short_description }}</td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <Link :href="'/admin/service/announcements/'+announcement.id+'/edit'">
                    <va-button
                      preset="plain"
                      icon="edit"
                      :title="$t('common.edit')"
                      :aria-label="$t('common.edit')"
                    />
                  </Link>
                  <va-button
                    :id="'delete'+announcement.id"
                    preset="plain"
                    color="danger"
                    icon="delete"
                    :title="$t('common.delete')"
                    :aria-label="$t('common.delete')"
                    @click="showRemoveAnnouncementModal(announcement)"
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

  <va-modal v-model="showAddAnnouncement"
    hide-default-actions
    no-padding
    class="p-0"
    >
    <template #content="{ ok }">
      <va-card-title class="m-0">{{ $t('admin.announcement.addAnnouncement') }}</va-card-title>
      <form @submit.prevent="form.post('/admin/service/announcements')">
        <va-card-content class="m-0 p-0">
          <va-input v-model="form.title"
            id="title"
            required-mark
            immediateValidation
            :label="$t('admin.announcement.titleLabel')"
            :error="$page.props.errors.title"
            :error-messages="$page.props.errors.title"
          />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" id="submit" class="mr-2 mb-2" :disabled="form.processing">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal v-model="showRemoveAnnouncement" hide-default-actions :title="$t('admin.announcement.removeTitle', { name: removeAnnouncement.title })"
    :message="$t('admin.announcement.removeMessage', { name: removeAnnouncement.title })">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/admin/service/announcements/' + removeAnnouncement.id); showRemoveAnnouncement = !showRemoveAnnouncement">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    interfaces: Object,
    announcements: Object,
    errors: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 20,
      search: '',
      showAddAnnouncement: false,
      showRemoveAnnouncement: false,
      removeAnnouncement: {},
      form: useForm({
        title: ''
      }),
      remove: useForm({})
    }
  },
  computed: {
    // Every announcement whose title or summary has the search in it
    filteredAnnouncements () {
      const search = this.search.trim().toLowerCase()
      if (search === '') {
        return this.announcements
      }

      return this.announcements.filter((announcement) => [announcement.title, announcement.short_description]
        .some((value) => (value ?? '').toLowerCase().includes(search)))
    },
    pages () {
      return Math.ceil(this.filteredAnnouncements.length / this.pageSize)
    },
    pagedAnnouncements () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.filteredAnnouncements.slice(start, start + this.pageSize)
    }
  },
  watch: {
    // A new search starts on its first page, which always exists
    search () {
      this.curPageValue = 1
    },
    // So does a list that got shorter (the last announcement on a page was removed)
    pages (value) {
      if (this.curPageValue > Math.max(1, value)) {
        this.curPageValue = Math.max(1, value)
      }
    }
  },
  methods: {
    showRemoveAnnouncementModal (announcement) {
      this.removeAnnouncement = announcement
      this.showRemoveAnnouncement = !this.showRemoveAnnouncement
    }
  }
}
</script>
