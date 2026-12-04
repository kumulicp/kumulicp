<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import TaskList from '@/components/Tasks/TaskList.vue'
import TaskQueueActions from '@/components/Tasks/TaskQueueActions.vue'

</script>
<template>
  <Head>
    <title>{{ $t('admin.tasks.tasks') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.tasks.tasks')"
      :subtitle="total !== null ? $t('admin.tasks.taskCount', total) : ''"
      icon="assignment"
    >
      <template #actions>
        <va-switch
          v-model="liveMode"
          id="liveMode"
          size="small"
          :label="$t('admin.tasks.liveUpdates')"
        />
        <task-queue-actions />
      </template>
    </settings-header>

    <va-card-content>
      <task-list v-model:live="liveMode" :apps="apps" @loaded="total = $event.total" />
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    apps: Object
  },
  data () {
    return {
      liveMode: true,
      total: null
    }
  }
}
</script>
