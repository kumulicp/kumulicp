<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import ServerLayout from './ServerLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('admin.servers.serverValues') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="form.put('/admin/server/servers/'+server.id)">
    <v-ace-editor
        v-model:value="form.chart"
        lang="yaml"
        theme="chrome"
        style="height: 500px" />
    <settings-footer>
      <va-button type="submit"
        id="submit"
        :disabled="form.processing"
        :loading="form.processing"
      >
        {{ $t('common.update') }}
      </va-button>
    </settings-footer>
  </form>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(ServerLayout, () => page))
  },
  props: {
    server: Object,
    configs: Object,
    errors: Object
  },
  data () {
    return {
      form: useForm({
        chart: this.server.chart
      })
    }
  }
}
</script>
