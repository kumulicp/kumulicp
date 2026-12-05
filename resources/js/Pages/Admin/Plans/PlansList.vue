<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import EntityTile from '@/components/EntityTile.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import { Link, useForm } from '@inertiajs/vue3'
import draggable from 'vuedraggable'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.plans') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.plans.plans')"
      :subtitle="$t('admin.plans.planCount', plans.length)"
      icon="workspace_premium"
    >
      <template #actions>
        <va-button id="addPlan" icon="add" @click="showAddPlan = !showAddPlan">{{ $t('admin.plans.addPlan') }}</va-button>
      </template>
    </settings-header>

    <va-card-content>
      <form @submit.prevent="order.post('/admin/service/plans/update_order')">
        <div v-if="plans.length === 0" class="data-table-empty">
          <va-icon name="workspace_premium" size="2rem" />
          <div>{{ $t('admin.plans.noPlans') }}</div>
        </div>
        <va-scroll-container v-else class="data-table-box" horizontal>
          <table class="data-table data-table--hoverable">
            <thead>
              <tr>
                <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.plans.changeOrder') }}</span></th>
                <th>{{ $t('admin.plans.name') }}</th>
                <th>{{ $t('admin.plans.planType') }}</th>
                <th>{{ $t('admin.plans.organizationType') }}</th>
                <th class="data-table__number">{{ $t('admin.plans.activeSubscribers') }}</th>
                <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
              </tr>
            </thead>
            <draggable v-model="order.plans" tag="tbody" item-key="id" handle=".plan-handle">
              <template #item="{ element }">
                <tr>
                  <td class="data-table__shrink">
                    <va-icon name="drag_indicator" class="plan-handle" color="textSecondary" :title="$t('admin.plans.changeOrder')" />
                  </td>
                  <td>
                    <div class="data-table__person">
                      <entity-tile icon="workspace_premium" size="2.25rem" />
                      <div class="data-table__stack">
                        <div class="data-table__chips">
                          <Link :href="'/admin/service/plans/'+element.id" class="data-table__name">{{ element.name }}</Link>
                          <va-chip v-if="element.is_default" size="small" color="success">{{ $t('admin.plans.default') }}</va-chip>
                        </div>
                        <span class="data-table__sub">{{ element.description }}</span>
                      </div>
                    </div>
                  </td>
                  <td>
                    <va-chip v-if="element.type" size="small" outline color="textSecondary">{{ planTypeLabel(element.type) }}</va-chip>
                    <span v-else class="data-table__muted">—</span>
                  </td>
                  <td class="data-table__muted">{{ element.org_type || '—' }}</td>
                  <td class="data-table__number">{{ element.active_subscribers }}</td>
                  <td class="data-table__shrink">
                    <div class="data-table__actions">
                      <va-button
                        :id="'clone-plan-'+element.id"
                        type="button"
                        size="small"
                        preset="secondary"
                        @click="openClone(element)"
                      >{{ $t('admin.plans.clone') }}</va-button>
                    </div>
                  </td>
                </tr>
              </template>
            </draggable>
          </table>
        </va-scroll-container>
        <div v-if="plans.length > 1" class="list-toolbar mt-4">
          <p class="data-table__muted m-0">{{ $t('admin.plans.changeOrder') }}</p>
          <va-button type="submit" preset="secondary" border-color="primary" icon="swap_vert" :disabled="order.processing">{{ $t('admin.plans.updateOrder') }}</va-button>
        </div>
      </form>

      <settings-section v-if="archived.length > 0" stacked class="mt-6" icon="inventory_2" :title="$t('admin.plans.archivedPlans')">
        <va-scroll-container class="data-table-box" horizontal>
          <table class="data-table data-table--hoverable">
            <thead>
              <tr>
                <th>{{ $t('admin.plans.archivedPlan') }}</th>
                <th class="data-table__number">{{ $t('admin.plans.activeSubscribers') }}</th>
                <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="plan in archived" :key="plan.id">
                <td>
                  <div class="data-table__person">
                    <entity-tile icon="workspace_premium" size="2.25rem" />
                    <div class="data-table__stack">
                      <Link :href="'/admin/service/plans/'+plan.id" class="data-table__name">{{ plan.name }}</Link>
                      <span class="data-table__sub">{{ plan.description }}</span>
                    </div>
                  </div>
                </td>
                <td class="data-table__number">{{ plan.active_subscribers }}</td>
                <td class="data-table__shrink">
                  <div class="data-table__actions">
                    <va-button
                      :id="'clone-plan-'+plan.id"
                      type="button"
                      size="small"
                      preset="secondary"
                      @click="openClone(plan)"
                    >{{ $t('admin.plans.clone') }}</va-button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>
    </va-card-content>
  </va-card>

  <va-modal v-model="showAddPlan" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/service/plans')">
        <va-card-title class="m-0"> {{ $t('admin.plans.addPlan') }} </va-card-title>
        <va-card-content class="m-0">
          <va-input id="planName" v-model="form.name"
            :label="$t('admin.plans.name')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name"
            />
          <va-input id="planDescription" v-model="form.description"
            :label="$t('admin.plans.description')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.description"
            :error-messages="$page.props.errors.description"
            />
          <va-select
            id="planType"
            v-model="form.type"
            :label="$t('admin.plans.planType')"
            class="mb-3"
            value-by="value"
            text-by="text"
            required-mark
            immediateValidation
            :options="planTypes"
            :error="$page.props.errors.type"
            :error-messages="$page.props.errors.type"
          />
          <p v-if="form.type" class="va-text-secondary mb-2" style="font-size:0.85rem;">
            {{ form.type === 'package' ? $t('admin.plans.packageDescription') : $t('admin.plans.payPerAppDescription') }}
          </p>
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button id="addPlanSubmit" type="submit" :disabled="form.processing" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal v-model="showClonePlan" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form v-if="cloneTarget" @submit.prevent="submitClone">
        <va-card-title class="m-0">{{ $t('admin.plans.clonePlanTitle', { name: cloneTarget.name }) }}</va-card-title>
        <va-card-content class="m-0">
          <p class="va-text-secondary mb-3">{{ $t('admin.plans.cloneHelp', { name: cloneTarget.name }) }}</p>
          <va-input id="cloneName" v-model="cloneForm.name"
            :label="$t('admin.plans.name')"
            class="mb-3"
            required-mark
            :error="!!cloneForm.errors.name"
            :error-messages="cloneForm.errors.name"
            />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="cloneForm.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button id="cloneSubmit" type="submit" :disabled="cloneForm.processing" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    plans: Object,
    archived: Object,
    errors: Object
  },
  data () {
    return {
      showAddPlan: false,
      showClonePlan: false,
      cloneTarget: null,
      cloneForm: useForm({
        name: ''
      }),
      planTypes: [
        { text: this.$t('admin.plans.package'), value: 'package' },
        { text: this.$t('admin.plans.payPerApp'), value: 'app' }
      ],
      form: useForm({
        name: '',
        description: '',
        type: 'package'
      }),
      order: useForm({
        plans: this.plans
      })
    }
  },
  methods: {
    planTypeLabel (type) {
      return type === 'package' ? this.$t('admin.plans.package') : this.$t('admin.plans.payPerApp')
    },
    openClone (plan) {
      this.cloneTarget = plan
      this.cloneForm.reset()
      this.cloneForm.clearErrors()
      this.cloneForm.name = this.$t('admin.plans.cloneNameDefault', { name: plan.name })
      this.showClonePlan = true
    },
    submitClone () {
      this.cloneForm.post(`/admin/service/plans/${this.cloneTarget.id}/clone`, {
        onSuccess: () => {
          this.showClonePlan = false
        }
      })
    }
  }
}
</script>

<style lang="scss">
  .plan-handle {
    cursor: grab;
  }
</style>
