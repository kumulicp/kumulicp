<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from './SettingsLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsToggle from '@/components/SettingsToggle.vue'
import { useForm } from '@inertiajs/vue3'
</script>

<template>
  <Head>
    <title>{{ $t('settings.features') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="form.put('/admin/settings/features')">
    <settings-section icon="toggle_on" :title="$t('settings.features')">
      <template #description>
        {{ $t('settings.featuresDescription') }}
        <span class="block mt-2">{{ $t('settings.featuresEnvNote') }}</span>
      </template>

      <va-alert v-if="hasBeta" color="warning" icon="warning" outline>
        {{ $t('settings.betaWarning') }}
      </va-alert>

      <div
        v-for="feature in features"
        :key="feature.key"
        :id="`feature-row-${feature.key}`"
      >
        <settings-toggle
          v-model="form.features[feature.key]"
          :id="`feature-${feature.key}`"
          :label="feature.label"
          :description="feature.description"
          :error-messages="$page.props.errors[`features.${feature.key}`]"
        >
          <template v-if="feature.beta" #badge>
            <va-chip size="small" color="warning">{{ $t('settings.betaBadge') }}</va-chip>
          </template>
        </settings-toggle>
      </div>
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
    features: Array,
    errors: Object
  },
  data () {
    const states = {}
    this.features.forEach((feature) => {
      states[feature.key] = feature.enabled
    })

    return {
      form: useForm({
        features: states
      })
    }
  },
  computed: {
    hasBeta () {
      return this.features.some((feature) => feature.beta)
    }
  }
}
</script>
