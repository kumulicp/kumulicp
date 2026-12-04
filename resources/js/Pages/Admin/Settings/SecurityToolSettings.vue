<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from './SettingsLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { useForm } from '@inertiajs/vue3'
</script>
<template>
  <Head>
    <title>{{ $t('settings.securityTools') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="form.put('/admin/settings/security-tools')">
    <settings-section icon="security" :title="$t('settings.securityTools')" :description="$t('settings.securityToolsDescription')">
      <va-alert color="warning" icon="warning" outline>
        {{ $t('settings.securityToolsWarning') }}
      </va-alert>
      <va-input
        v-for="tool in tools"
        :key="tool.name"
        v-model="form.images[tool.name]"
        class="full-width"
        :label="tool.name"
        :placeholder="tool.default_image"
        :messages="[`${$t('settings.securityToolDefaultImage')}: ${tool.default_image}`]"
        :error="$page.props.errors[`images.${tool.name}`]"
        :error-messages="$page.props.errors[`images.${tool.name}`]"
      />
    </settings-section>

    <settings-footer>
      <va-button type="submit" id="submit" :disabled="form.processing" :loading="form.processing">{{ $t('common.update') }}</va-button>
    </settings-footer>
  </form>
</template>

<script>
export default {
  layout: (h, page) => h(AppLayout, () => h(SettingsLayout, () => page)),
  props: {
    tools: Array,
    errors: Object,
  },
  data () {
    const images = {}
    this.tools.forEach((tool) => {
      images[tool.name] = tool.image ?? ''
    })

    return {
      form: useForm({
        images,
      }),
    }
  },
}
</script>
