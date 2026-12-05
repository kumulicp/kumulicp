<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import AppsLayout from '../AppsLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.roles.roles') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <p class="data-table__muted m-0">{{ $t('admin.roles.roleCount', roles.length) }}</p>
    <div class="list-toolbar__actions">
      <va-button id="addRole" icon="add" @click="showAddRole = !showAddRole">{{ $t('admin.roles.addRole') }}</va-button>
    </div>
  </div>
  <va-modal v-model="showAddRole" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/apps/'+app.slug+'/roles')">
        <va-card-title class="m-0">{{ $t('admin.roles.addRole') }}</va-card-title>
        <va-card-content class="m-0">
          <va-input v-model="form.sub_name"
            :label="$t('admin.roles.name')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.sub_name"
            :error-messages="$page.props.errors.sub_name"
            />
          <va-input v-model="form.category"
            :label="$t('admin.roles.category')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.category"
            :error-messages="$page.props.errors.category"
            />
          <va-input v-model="form.slug"
            :label="$t('admin.roles.slug')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.slug"
            :error-messages="$page.props.errors.slug"
            />
          <va-input v-model="form.description"
            :label="$t('admin.roles.description')"
            :messages="$t('admin.roles.descriptionCaption')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.description"
            :error-messages="$page.props.errors.description"
            />
          <va-input v-model="form.label"
            :label="$t('admin.roles.label')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.label"
            :error-messages="$page.props.errors.label"
            />
          <va-select v-model="form.access_type"
            :label="$t('admin.roles.accessType')"
            class="mb-3"
            required-mark
            :options="access_types"
            value-by="value"
            immediateValidation
            text-by="text"
            :error="$page.props.errors.access_type"
            :error-messages="$page.props.errors.access_type"
          />
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="form.processing" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <div v-if="roles.length === 0" class="data-table-empty">
    <va-icon name="badge" size="2rem" />
    <div>{{ $t('admin.roles.noRoles') }}</div>
  </div>
  <va-scroll-container v-else class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('admin.roles.name') }}</th>
          <th>{{ $t('admin.roles.accessType') }}</th>
          <th class="data-table__shrink">{{ $t('admin.apps.status') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="role in roles.slice((curPageValue - 1) * pageSize, curPageValue * pageSize)" :key="role.name">
          <td><Link :href="'/admin/apps/'+app.slug+'/roles/'+role.id+'/edit'" class="data-table__name">{{ role.name }}</Link></td>
          <td class="data-table__muted">{{ role.access_type }}</td>
          <td class="data-table__shrink data-table__nowrap">{{ role.status }}</td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>

  <va-pagination v-if="roles.length > pageSize" v-model="curPageValue" class="mt-4 justify-center" :total="roles.length" :direction-links="false" :page-size="pageSize" />
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(AppsLayout, () => page))
  },
  props: {
    app: Object,
    roles: Array,
    errors: Object
  },
  data () {
    return {
      access_types: [
        { value: 'minimal', text: this.$t('admin.roles.minimalUsers') },
        { value: 'basic', text: this.$t('admin.roles.basicUsers') },
        { value: 'standard', text: this.$t('admin.roles.standardUsers') }
      ],
      showAddRole: false,
      curPageValue: 1,
      pageSize: 10,
      form: useForm({
        label: '',
        sub_name: '',
        slug: '',
        description: '',
        category: '',
        access_type: 'minimal'
      })
    }
  }
}
</script>
