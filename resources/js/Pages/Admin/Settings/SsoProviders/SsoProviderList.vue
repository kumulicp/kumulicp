<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from '../SettingsLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.ssoProviders.ssoProviders') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <p class="data-table__muted m-0">{{ $t('admin.ssoProviders.providerCount', providers.length) }}</p>
    <div class="list-toolbar__actions">
      <va-button id="createProvider" icon="add" @click="showAddProvider = !showAddProvider">{{ $t('admin.ssoProviders.addSsoProvider') }}</va-button>
    </div>
  </div>

  <va-modal v-model="showAddProvider" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/settings/sso-providers')">
        <va-card-title class="m-0"> {{ $t('admin.ssoProviders.addSsoProvider') }} </va-card-title>
        <va-card-content class="m-0">
          <va-input v-model="form.name"
            immediateValidation
            id="name"
            required-mark
            :label="$t('admin.ssoProviders.name')"
            class="mb-3"
            :messages="$t('admin.ssoProviders.nameMessage')"
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name" />
          <va-input v-model="form.label"
            immediateValidation
            id="label"
            required-mark
            :label="$t('admin.ssoProviders.label')"
            class="mb-3"
            :messages="$t('admin.ssoProviders.labelMessage')"
            :error="$page.props.errors.label"
            :error-messages="$page.props.errors.label" />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="form.processing" id="submit" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <div v-if="providers.length === 0" class="data-table-empty">
    <va-icon name="key" size="2rem" />
    <div>{{ $t('admin.ssoProviders.noProviders') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('admin.ssoProviders.name') }}</th>
          <th>{{ $t('admin.apps.status') }}</th>
          <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="provider in pagedProviders" :key="provider.id">
          <td>
            <div class="data-table__person">
              <entity-tile icon="key" size="2.25rem" />
              <Link :href="'/admin/settings/sso-providers/'+provider.id" class="data-table__name">{{ provider.label }}</Link>
            </div>
          </td>
          <td>
            <va-chip v-if="provider.enabled" size="small" color="success">{{ $t('status.enabled') }}</va-chip>
            <va-chip v-else size="small" outline color="textSecondary">{{ $t('status.disabled') }}</va-chip>
          </td>
          <td class="data-table__shrink">
            <div class="data-table__actions">
              <Link :href="'/admin/settings/sso-providers/'+provider.id">
                <va-button
                  preset="plain"
                  icon="edit"
                  :title="$t('common.edit')"
                  :aria-label="$t('common.edit')"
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
    return h(AppLayout, () => h(SettingsLayout, () => page))
  },
  props: {
    providers: Object,
    errors: Object
  },
  data () {
    return {
      curPageValue: 1,
      pageSize: 20,
      showAddProvider: false,
      form: useForm({
        name: '',
        label: ''
      })
    }
  },
  computed: {
    pages () {
      return Math.ceil(this.providers.length / this.pageSize)
    },
    pagedProviders () {
      const start = (this.curPageValue - 1) * this.pageSize

      return this.providers.slice(start, start + this.pageSize)
    }
  }
}
</script>
