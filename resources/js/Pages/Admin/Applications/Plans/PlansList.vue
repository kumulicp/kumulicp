<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import AppsLayout from '../AppsLayout.vue'
import { Link, useForm, router } from '@inertiajs/vue3'
import draggable from 'vuedraggable'

</script>
<template>
  <Head>
    <title>{{ $t('admin.plans.plans') }} - Control Panel</title>
  </Head>
  <div class="list-toolbar">
    <p class="data-table__muted m-0">{{ $t('admin.plans.planCount', order.plans.length) }}</p>
    <div class="list-toolbar__actions">
      <va-button
        v-if="selectedPlans.length > 0"
        id="bulkEditButton"
        preset="secondary"
        border-color="primary"
        icon="edit_note"
        @click="bulkEdit"
      >{{ $t('admin.plans.bulkEdit') }} ({{ selectedPlans.length }})</va-button>
      <va-button id="addPlan" icon="add" @click="showAddPlan = !showAddPlan">{{ $t('admin.plans.addPlan') }}</va-button>
    </div>
  </div>

  <va-modal v-model="showAddPlan" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/admin/apps/'+app.slug+'/plans')">
        <va-card-title class="m-0">{{ $t('admin.plans.addPlan') }}</va-card-title>
        <va-card-content class="m-0">
          <va-input v-model="form.name"
            id="name"
            :label="$t('common.name')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.name"
            :error-messages="$page.props.errors.name"
            />
          <va-input v-model="form.description"
            id="description"
            :label="$t('admin.plans.description')"
            class="mb-3"
            required-mark
            immediateValidation
            :error="$page.props.errors.description"
            :error-messages="$page.props.errors.description"
            />
          <va-select v-if="version_groups.length > 1"
            v-model="form.version_group_id"
            id="versionGroup"
            :label="$t('admin.plans.versionGroup')"
            :messages="$t('admin.plans.versionGroupCaption')"
            class="mb-3"
            clearable
            value-by="value"
            text-by="text"
            :placeholder="$t('admin.plans.versionGroupDefault')"
            :options="version_groups"
            :error="!!$page.props.errors.version_group_id"
            :error-messages="$page.props.errors.version_group_id"
          />
          <template v-if="canChooseServerType">
            <va-select v-model="form.server_type"
              id="serverType"
              :label="$t('admin.plans.serverType')"
              :messages="$t('admin.plans.serverTypeCaption')"
              class="mb-3"
              value-by="value"
              text-by="text"
              :options="serverTypes"
              :error="!!$page.props.errors.server_type"
              :error-messages="$page.props.errors.server_type"
            />
            <va-select v-if="form.server_type === 'shared'"
              v-model="form.shared_app"
              id="sharedApp"
              :label="$t('admin.plans.sharedApp')"
              class="mb-3"
              required-mark
              value-by="id"
              text-by="name"
              :options="shared_apps || []"
              :error="!!$page.props.errors.shared_app"
              :error-messages="$page.props.errors.shared_app"
            />
          </template>
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" id="submit" :disabled="form.processing" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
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
          <va-input v-model="cloneForm.name"
            id="cloneName"
            :label="$t('common.name')"
            class="mb-3"
            required-mark
            :error="!!cloneForm.errors.name"
            :error-messages="cloneForm.errors.name"
            />
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="cloneForm.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" id="cloneSubmit" :disabled="cloneForm.processing" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <div v-if="order.plans.length === 0" class="data-table-empty">
    <va-icon name="sell" size="2rem" />
    <div>{{ $t('admin.plans.noPlans') }}</div>
  </div>
  <form v-else @submit.prevent="order.post('/admin/apps/'+app.slug+'/plans/update_order')">
    <va-scroll-container class="data-table-box" horizontal>
      <table class="data-table data-table--hoverable">
        <thead>
          <tr>
            <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.plans.changeOrder') }}</span></th>
            <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.plans.bulkEdit') }}</span></th>
            <th class="data-table__shrink">{{ $t('admin.plans.default') }}</th>
            <th>{{ $t('admin.plans.name') }}</th>
            <th>{{ $t('admin.plans.description')}}</th>
            <th class="data-table__number">{{ $t('admin.plans.activeSubscribers') }}</th>
            <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.plans.clone') }}</span></th>
          </tr>
        </thead>
        <draggable v-model="order.plans" tag="tbody" item-key="id" handle=".plans-list__handle">
          <template #item="{ element }">
            <tr class="plans-list__row">
              <td class="data-table__shrink">
                <va-icon name="drag_indicator" size="1.25rem" color="textSecondary" class="plans-list__handle" :title="$t('admin.plans.changeOrder')" />
              </td>
              <td class="data-table__shrink">
                <va-checkbox
                  :id="'plan-checkbox-'+element.id"
                  :model-value="selectedPlans.includes(element.id)"
                  @update:model-value="togglePlan(element.id)"
                />
              </td>
              <td class="data-table__shrink text-center"><va-icon v-if="element.is_default" name="check" color="success" size="1.25rem" /></td>
              <td><Link :href="'/admin/apps/'+app.slug+'/plans/'+element.id" class="data-table__name">{{ element.name }}</Link></td>
              <td class="data-table__muted">{{ element.description }}</td>
              <td class="data-table__number">{{ element.active_subscribers }}</td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <va-button
                    :id="'clone-plan-'+element.id"
                    type="button"
                    size="small"
                    preset="secondary"
                    border-color="primary"
                    icon="content_copy"
                    @click="openClone(element)"
                  >{{ $t('admin.plans.clone') }}</va-button>
                </div>
              </td>
            </tr>
          </template>
        </draggable>
      </table>
    </va-scroll-container>
    <div class="plans-list__order">
      <p class="data-table__muted m-0">
        <va-icon name="drag_indicator" size="1.1rem" />
        {{ $t('admin.plans.changeOrder') }}
      </p>
      <va-button type="submit" preset="secondary" border-color="primary" :disabled="order.processing">{{ $t('admin.plans.updateOrder') }}</va-button>
    </div>
  </form>
  <div v-if="archived.length > 0" class="plans-list__archived">
    <h2 class="plans-list__heading">{{ $t('admin.plans.archivedPlans') }}</h2>
    <va-scroll-container class="data-table-box" horizontal>
      <table class="data-table data-table--hoverable">
        <thead>
          <tr>
            <th>{{ $t('admin.plans.archivedPlan') }}</th>
            <th>{{ $t('admin.plans.description') }}</th>
            <th class="data-table__number">{{ $t('admin.plans.activeSubscribers') }}</th>
            <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.plans.clone') }}</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(plan, index) in archived" :key="index">
            <td><Link :href="'/admin/apps/'+app.slug+'/plans/'+plan.id" class="data-table__name">{{ plan.name }}</Link></td>
            <td class="data-table__muted">{{ plan.description }}</td>
            <td class="data-table__number">{{ plan.active_subscribers }}</td>
            <td class="data-table__shrink">
              <div class="data-table__actions">
                <va-button
                  :id="'clone-plan-'+plan.id"
                  type="button"
                  size="small"
                  preset="secondary"
                  border-color="primary"
                  icon="content_copy"
                  @click="openClone(plan)"
                >{{ $t('admin.plans.clone') }}</va-button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </va-scroll-container>
  </div>
</template>

<script>
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(AppsLayout, () => page))
  },
  props: {
    app: Object,
    plans: Array,
    archived: Array,
    shared_apps: Array,
    version_groups: {
      type: Array,
      default: () => []
    },
    errors: Object
  },
  data() {
    return {
      serverTypes: [
        { text: this.$t('admin.plans.serverTypeSeparate'), value: 'separate' },
        { text: this.$t('admin.plans.serverTypeShared'), value: 'shared' }
      ],
      showAddPlan: false,
      showClonePlan: false,
      cloneTarget: null,
      cloneForm: useForm({
        name: ''
      }),
      curPageValue: 1,
      pageSize: 10,
      selectedPlans: [],
      form: useForm({
        name: '',
        description: '',
        server_type: 'separate',
        shared_app: null,
        version_group_id: null
      }),
      order: useForm({
        plans: this.plans
      })
    }
  },
  computed: {
    // Only an app that can be shared has a choice of server type
    canChooseServerType () {
      return this.app.can?.shareable && this.$page.props.flags?.sharedApps
    }
  },
  methods: {
    togglePlan (id) {
      const idx = this.selectedPlans.indexOf(id)
      if (idx === -1) {
        this.selectedPlans.push(id)
      } else {
        this.selectedPlans.splice(idx, 1)
      }
    },
    openClone (plan) {
      this.cloneTarget = plan
      this.cloneForm.reset()
      this.cloneForm.clearErrors()
      this.cloneForm.name = this.$t('admin.plans.cloneNameDefault', { name: plan.name })
      this.showClonePlan = true
    },
    submitClone () {
      this.cloneForm.post(`/admin/apps/${this.app.slug}/plans/${this.cloneTarget.id}/clone`, {
        onSuccess: () => {
          this.showClonePlan = false
        }
      })
    },
    bulkEdit () {
      if (this.selectedPlans.length === 0) return
      const params = this.selectedPlans.map(id => `plans[]=${id}`).join('&')
      router.visit(`/admin/apps/${this.app.slug}/plans/bulk-edit/edit?${params}`)
    }
  }
}
</script>
<style lang="scss">
  .plans-list {
    &__handle {
      cursor: grab;
      vertical-align: middle;
    }

    &__order {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      margin-top: 0.75rem;

      p {
        display: flex;
        align-items: center;
        gap: 0.25rem;
      }
    }

    &__archived {
      margin-top: 2rem;
    }

    &__heading {
      margin: 0 0 0.75rem;
      font-size: 1.0625rem;
      font-weight: 700;
    }
  }
</style>
