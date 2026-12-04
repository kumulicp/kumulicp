<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import DomainsLayout from './DomainsLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import { Link, useForm, router } from '@inertiajs/vue3'

</script>

<template>
  <Head>
    <title>{{ $t('admin.domains.tlds') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <p class="data-table__muted m-0">{{ $t('admin.domains.tldCount', meta.total) }}</p>
    <div class="list-toolbar__actions">
      <Link :href="'/admin/service/domains/tlds/refresh'"><va-button preset="secondary" border-color="primary" icon="refresh">{{ $t('admin.domains.refreshList') }}</va-button></Link>
      <va-button id="addTld" icon="add" @click="showAddTldModal = ! showAddTldModal">{{ $t('admin.domains.addTld') }}</va-button>
    </div>
  </div>

  <va-modal v-model="showAddTldModal" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/service/domains/tlds')">
        <va-card-title class="m-0">{{ $t('admin.domains.addTld') }}</va-card-title>
        <va-card-content class="m-0">
          <va-input v-model="form.tld"
            immediateValidation
            id="tld"
            required-mark
            :label="$t('admin.domains.tlds')"
            class="mb-3"
            :error="$page.props.errors.tld"
            :error-messages="$page.props.errors.tld" />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="form.processing" id="submit" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <div v-if="tlds.length === 0" class="data-table-empty">
    <va-icon name="dns" size="2rem" />
    <div>{{ $t('admin.domains.noTlds') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('admin.domains.tlds') }}</th>
          <th class="data-table__number">{{ $t('admin.domains.standardPrice') }}</th>
          <th>{{ $t('admin.domains.registrationAllowed') }}</th>
          <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="tld in tlds" :key="tld.id">
          <td>
            <div class="data-table__person">
              <entity-tile icon="dns" size="2.25rem" />
              <Link :href="'/admin/service/domains/tlds/'+tld.id" class="data-table__name">{{ tld.name }}</Link>
            </div>
          </td>
          <td class="data-table__number">{{ tld.standard_price }}</td>
          <td>
            <va-icon v-if="tld.registration_allowed" name="check" color="success" size="1.25rem" />
            <span v-else class="data-table__muted">—</span>
          </td>
          <td class="data-table__shrink">
            <div class="data-table__actions">
              <Link :href="'/admin/service/domains/tlds/'+tld.id">
                <va-button
                  preset="plain"
                  icon="edit"
                  :title="$t('common.edit')"
                  :aria-label="$t('common.edit')"
                />
              </Link>
              <va-button
                :id="'delete'+tld.id"
                preset="plain"
                color="danger"
                icon="delete"
                :title="$t('common.delete')"
                :aria-label="$t('common.delete')"
                @click="showRemoveTldModal(tld)"
              />
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="meta.pages" input @update:modelValue="changePage" />

  <va-modal v-model="showRemoveTld" hide-default-actions :title="$t('admin.domains.removeTitle', { name: removeTld.name })"
    :message="$t('admin.domains.removeMessage', { name: removeTld.name })">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/admin/service/domains/tlds/' + removeTld.id); showRemoveTld = !showRemoveTld">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(DomainsLayout, () => page))
  },
  props: {
    tlds: Object,
    meta: Object
  },
  data () {
    return {
      curPageValue: this.meta.page,
      removeTld: {},
      showRemoveTld: false,
      showAddTldModal: false,
      remove: useForm({}),
      form: useForm({
        tld: ''
      })
    }
  },
  methods: {
    showRemoveTldModal (tld) {
      this.showRemoveTld = true
      this.removeTld = tld
    },
    changePage () {
      const url = location.protocol + '//' + location.host + location.pathname
      router.visit(url + '?page=' + this.curPageValue, { method: 'get', preserveScroll: true })
    }
  }
}
</script>
