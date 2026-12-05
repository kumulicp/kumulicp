<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import TinymceEditor from '@/components/FormInputs/TinymceEditor.vue'

</script>
<template>
  <Head>
    <title>{{ $t('admin.announcement.pageTitle') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="announcement.title" :subtitle="$t('admin.announcement.pageTitle')" icon="campaign">
      <template #actions>
        <Link href="/admin/service/announcements">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('admin.announcement.title') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <form @submit.prevent="form.put('/admin/service/announcements/'+announcement.id)">
        <settings-section icon="info" :title="$t('admin.announcement.details')" :description="$t('admin.announcement.detailsDescription')">
          <va-input v-model="form.title"
            id="title"
            class="full-width"
            :label="$t('admin.announcement.titleLabel')"
            immediateValidation
            :error="$page.props.errors.title"
            :error-messages="$page.props.errors.title"
          />
          <va-select v-model="form.apps"
            :options="apps"
            id="apps"
            class="full-width"
            :label="$t('admin.announcement.relevantApps')"
            value-by="name"
            text-by="name"
            multiple
            clearable
            immediateValidation
            :error="$page.props.errors.apps"
            :error-messages="$page.props.errors.apps"
          />
          <va-input v-model="form.short_description"
            id="shortDescription"
            class="full-width"
            :label="$t('admin.announcement.summary')"
            immediateValidation
            :error="$page.props.errors.short_description"
            :error-messages="$page.props.errors.short_description"
          />
        </settings-section>
        <settings-section icon="article" stacked :title="$t('admin.announcement.description')" :description="$t('admin.announcement.descriptionHelp')">
          <tinymce-editor v-model:htmlContent="form.description" />
        </settings-section>
        <settings-footer>
          <va-button type="submit"
            id="submit"
            :loading="form.processing"
            :disabled="form.processing"
          >
            {{ $t('common.update') }}
          </va-button>
        </settings-footer>
      </form>
    </va-card-content>
  </va-card>
</template>

<script>
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    apps: Object,
    announcement: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({
        title: this.announcement.title,
        short_description: this.announcement.short_description,
        description: this.announcement.description,
        apps: this.announcement.apps
      })
    }
  }
}
</script>
