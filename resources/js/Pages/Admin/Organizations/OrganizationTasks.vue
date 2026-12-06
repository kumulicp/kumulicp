<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import OrganizationLayout from './OrganizationLayout.vue'
import TaskList from '@/components/Tasks/TaskList.vue'
import TaskQueueActions from '@/components/Tasks/TaskQueueActions.vue'

</script>
<template>
  <Head>
    <title>{{ organization.name }} {{ $t('admin.tasks.tasks') }} - Control Panel</title>
  </Head>
  <task-list v-model:live="liveMode" :apps="apps" :organization="organization.id" class="mt-4">
    <template #toolbar>
      <va-switch
        v-model="liveMode"
        id="liveMode"
        size="small"
        :label="$t('admin.tasks.liveUpdates')"
      />
      <task-queue-actions />
    </template>
  </task-list>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(OrganizationLayout, () => page))
  },
  props: {
    organization: Object,
    apps: Object
  },
  data () {
    return {
      liveMode: true
    }
  }
}
</script>
