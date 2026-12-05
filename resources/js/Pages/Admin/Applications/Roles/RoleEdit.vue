<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsToggle from '@/components/SettingsToggle.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.roles.editRole') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('common.edit') + ' ' + role.name"
      :subtitle="app.name"
      icon="badge"
    />
    <va-card-content>
      <form @submit.prevent="form.post('/admin/apps/'+app.slug+'/roles/'+role.id)">
        <settings-section
          icon="info"
          :title="$t('admin.roles.details')"
          :description="$t('admin.roles.detailsDescription')"
        >
          <va-input v-model="form.sub_name"
            :label="$t('admin.roles.name')"
            :messages="''"
            class="full-width"
            required-mark
            immediateValidation
            :error="$page.props.errors.sub_name"
            :error-messages="$page.props.errors.sub_name"
            />
          <va-textarea v-model="form.description"
            :label="$t('admin.roles.description')"
            :messages="$t('admin.roles.descriptionCaption')"
            :maxLength="500"
            class="full-width"
            immediateValidation
            :error="$page.props.errors.description"
            :error-messages="$page.props.errors.description"
            />
          <va-input v-model="form.category"
            :label="$t('admin.roles.category')"
            :messages="[$t('admin.roles.categoryCaption1'), $t('admin.roles.categoryCaption2')]"
            class="full-width"
            immediateValidation
            :error="$page.props.errors.category"
            :error-messages="$page.props.errors.category"
            />
        </settings-section>

        <settings-section icon="tune" :title="$t('admin.roles.access')" :description="$t('admin.roles.accessDescription')">
          <div class="settings-section__row">
            <va-input v-model="form.label"
              :label="$t('admin.roles.label')"
              :messages="$t('admin.roles.labelCaption')"
              class="full-width"
              immediateValidation
              :error="$page.props.errors.label"
              :error-messages="$page.props.errors.label"
              />
            <va-input v-model="form.slug"
              :label="$t('admin.roles.slug')"
              :messages="''"
              class="full-width"
              required-mark
              immediateValidation
              :error="$page.props.errors.slug"
              :error-messages="$page.props.errors.slug"
              />
          </div>
          <va-select v-model="form.access_type"
            :label="$t('admin.roles.accessType')"
            :messages="$t('admin.roles.accessTypeCaption')"
            :options="access_types"
            class="full-width"
            value-by="value"
            text-by="text"
            immediateValidation
            :error="$page.props.errors.access_type"
            :error-messages="$page.props.errors.access_type"
          />
          <settings-toggle v-model="form.ignore_role"
            :label="$t('admin.roles.ignoreRole')"
            :description="$t('admin.roles.ignoreRoleCaption')"
            :error-messages="$page.props.errors.ignore_role"
            />
        </settings-section>

        <settings-section icon="account_tree" :title="$t('admin.roles.relationships')" :description="$t('admin.roles.relationshipsDescription')">
          <va-select v-model="form.required_features"
            :label="$t('admin.roles.requiresFeature')"
            :messages="$t('admin.roles.requiresFeatureCaption')"
            :options="features"
            class="full-width"
            value-by="value"
            text-by="text"
            multiple
            clearable
            immediateValidation
            :error="$page.props.errors.required_features"
            :error-messages="$page.props.errors.required_features"
          />
          <va-select v-model="form.implied_roles"
            :label="$t('admin.roles.impliedRoles')"
            :messages="$t('admin.roles.impliedRolesCaption')"
            :options="roles"
            class="full-width"
            value-by="id"
            text-by="label"
            multiple
            clearable
            immediateValidation
            :error="$page.props.errors.implied_roles"
            :error-messages="$page.props.errors.implied_roles"
          />
        </settings-section>

        <settings-footer>
          <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
        </settings-footer>
      </form>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    role: Object,
    errors: Object,
    features: Object,
    app: Object,
    roles: Object
  },
  data () {
    return {
      access_types: [
        { value: 'minimal', text: this.$t('admin.roles.minimalUsers') },
        { value: 'basic', text: this.$t('admin.roles.basicUsers') },
        { value: 'standard', text: this.$t('admin.roles.standardUsers') }
      ],
      form: useForm({
        label: this.role.label,
        sub_name: this.role.name,
        slug: this.role.slug,
        description: this.role.description,
        category: this.role.category,
        access_type: this.role.access_type,
        ignore_role: this.role.ignore_role,
        required_features: this.role.required_features,
        implied_roles: this.role.implied_roles
      })
    }
  }
}
</script>
