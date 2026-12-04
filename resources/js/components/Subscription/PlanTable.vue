<script setup lang="ts">
import EntityTile from '@/components/EntityTile.vue'
import { Link } from '@inertiajs/vue3'

/*
 * One organization's plans: the base plan and each app's, with its status and what can be done to it. The
 * page decides what the buttons do: this says which plan, and the page knows which organization.
 */
defineProps({
  plans: {
    type: Array as () => Array<Record<string, any>>,
    default: () => [],
  },
})

defineEmits(['unsubscribe', 'resubscribe', 'deactivate', 'reactivate'])

// A colour and an icon for the status, so it never reads by colour alone. Anything else is shown neutral
const statusStyles: Record<string, { color: string, icon: string }> = {
  active: { color: 'success', icon: 'check_circle' },
  deactivating: { color: 'warning', icon: 'schedule' },
  deactivated: { color: 'danger', icon: 'cancel' },
  unsubscribed: { color: 'warning', icon: 'remove_circle' },
  retired: { color: 'textSecondary', icon: 'archive' },
}

const statusStyle = (plan: Record<string, any>) => statusStyles[plan.status_key] ?? { color: 'primary', icon: 'info' }
</script>

<template>
  <va-scroll-container class="data-table-box" horizontal>
    <table class="data-table data-table--hoverable">
      <thead>
        <tr>
          <th>{{ $t('organization.subscription.baseAppName') }}</th>
          <th>{{ $t('organization.subscription.plan') }}</th>
          <th>{{ $t('admin.apps.status') }}</th>
          <th colspan="2"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(plan, i) in plans" :key="i">
          <td>
            <div class="data-table__person">
              <entity-tile v-if="plan.entity.slug" :image="'/images/' + plan.entity.slug + '.png'" :name="plan.entity.name" size="2.25rem" />
              <entity-tile v-else icon="workspace_premium" size="2.25rem" />
              <Link v-if="plan.entity.id" :href="'/apps/'+plan.entity.id+'/edit'" class="data-table__name">{{ plan.entity.name }}</Link>
              <span v-else class="data-table__name">{{ plan.entity.name }}</span>
            </div>
          </td>
          <td>
            <div class="data-table__stack">
              <span>{{ plan.name }}<span v-if="plan.status_key === 'retired'" class="data-table__muted"> ({{ $t('organization.subscription.retired') }})</span></span>
              <span v-if="plan.notice" class="data-table__sub plan-notice">{{ plan.notice }}</span>
            </div>
          </td>
          <td>
            <va-chip size="small" :color="statusStyle(plan).color" :icon="statusStyle(plan).icon">{{ plan.status }}</va-chip>
          </td>
          <!-- Two columns, so the same button is in the same place on every row -->
          <td class="plan-table__action plan-table__action--first">
            <Link v-if="plan.can.change_plan" :href="plan.plans_url"><va-button size="small">{{ $t('plan.change') }}</va-button></Link>
            <va-button v-else size="small" disabled>{{ $t('plan.change') }}</va-button>
          </td>
          <td class="plan-table__action">
            <va-button v-if="plan.can.unsubscribe && plan.type === 'base'" size="small" preset="secondary" color="danger" @click="$emit('unsubscribe', plan)">{{ $t('plan.unsubscribe') }}</va-button>
            <va-button v-if="plan.can.resubscribe && plan.type === 'base'" size="small" preset="secondary" color="success" @click="$emit('resubscribe', plan)">{{ $t('plan.resubscribe') }}</va-button>
            <va-button v-if="plan.can.unsubscribe && plan.type === 'app'" size="small" preset="secondary" color="danger" @click="$emit('deactivate', plan)">{{ $t('plan.deactivate') }}</va-button>
            <va-button v-if="plan.can.resubscribe && plan.type === 'app'" size="small" preset="secondary" color="success" @click="$emit('reactivate', plan)">{{ $t('plan.reactivate') }}</va-button>
          </td>
        </tr>
      </tbody>
    </table>
  </va-scroll-container>
</template>

<style lang="scss">
  .plan-notice {
    white-space: pre-line;
  }

  // As narrow as the buttons, and left-aligned, so each column's buttons start in the same place
  .data-table td.plan-table__action {
    width: 1%;
    white-space: nowrap;
    text-align: left;
    padding-left: 0.25rem;

    &--first {
      padding-right: 0.25rem;
    }
  }
</style>
