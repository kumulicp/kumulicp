<script setup lang="ts">
import { computed } from 'vue'

/*
 * A status word in a small coloured chip, for the status column of a list: green for what is working,
 * orange for what is on its way or needs a look, red for what failed or is going away, grey outline for
 * anything else. Unlisted statuses are shown as they are.
 *
 *   <status-chip :status="organization.status" />
<<<<<<< HEAD
 *
 * Give `label` to show a translated word in place of the status, which still picks the colour.
=======
>>>>>>> 32d29752 (Migrate the admin list pages to the new list components)
 */
const props = defineProps({
  status: {
    type: String,
    default: '',
  },
<<<<<<< HEAD
  label: {
    type: String,
    default: '',
  },
=======
>>>>>>> 32d29752 (Migrate the admin list pages to the new list components)
})

const good = ['active', 'enabled', 'completed', 'complete', 'success', 'ready', 'done']
const waiting = ['activating', 'updating', 'pending', 'queued', 'scheduled', 'unavailable', 'in_progress', 'running', 'waiting', 'blocked']
const bad = ['deactivating', 'deactivated', 'deleting', 'failed', 'error', 'cancelled', 'canceled', 'expired']

const color = computed(() => {
  const status = props.status.toLowerCase()
  if (good.includes(status)) return 'success'
  if (waiting.includes(status)) return 'warning'
  if (bad.includes(status)) return 'danger'

  return 'textSecondary'
})

const known = computed(() => color.value !== 'textSecondary')
</script>

<template>
<<<<<<< HEAD
  <va-chip v-if="status" size="small" :color="color" :outline="!known" class="status-chip">{{ label || status.replace(/_/g, ' ') }}</va-chip>
=======
  <va-chip v-if="status" size="small" :color="color" :outline="!known" class="status-chip">{{ status.replace(/_/g, ' ') }}</va-chip>
>>>>>>> 32d29752 (Migrate the admin list pages to the new list components)
  <span v-else class="data-table__muted">—</span>
</template>

<style lang="scss">
  .status-chip {
    text-transform: capitalize;
  }
</style>
