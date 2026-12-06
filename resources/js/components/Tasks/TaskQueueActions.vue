<script setup lang="ts">
/*
 * The menu of things to do to the task queue as a whole: run what is scheduled, restart the queue
 * worker, add a dummy task to try it with.
 */
import { Link } from '@inertiajs/vue3'
</script>

<template>
  <va-button-dropdown
    id="taskActions"
    preset="secondary"
    border-color="primary"
    :label="$t('admin.tasks.actions')"
  >
    <div class="task-queue-actions">
      <Link href="/admin/server/tasks/run_schedule" method="post" as="button" class="task-queue-actions__item">{{ $t('admin.tasks.runScheduledTasks') }}</Link>
      <Link href="/admin/server/tasks/restart_queue" method="post" as="button" class="task-queue-actions__item">{{ $t('admin.tasks.restartQueue') }}</Link>
      <Link href="/admin/server/tasks/dummy" method="post" as="button" class="task-queue-actions__item">{{ $t('admin.tasks.addDummyTask') }}</Link>
    </div>
  </va-button-dropdown>
</template>

<style lang="scss">
  .task-queue-actions {
    display: flex;
    flex-direction: column;
    min-width: 12rem;
  }

  .task-queue-actions__item {
    padding: 0.5rem 0.25rem;
    text-align: left;
    color: var(--va-primary);
    cursor: pointer;

    &:hover {
      text-decoration: underline;
    }
  }
</style>
