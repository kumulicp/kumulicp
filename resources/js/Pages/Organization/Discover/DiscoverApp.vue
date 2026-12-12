<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import OrganizationPicker from '@/components/OrganizationPicker.vue'
import PlanCard from '@/components/cards/PlanCard.vue'
import AppReadiness from '@/components/App/AppReadiness.vue'
import ScreenshotGallery from '@/components/ScreenshotGallery.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link, router } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.discover.discoverApp') }} - Control Panel</title>
  </Head>
  <div :class="{ 'aside-layout': can.activate && app.plan_count == 1 }">
    <va-card class="mb-4">
      <settings-header :title="app.name" :image="'/images/'+app.slug+'.png'" icon="apps">
        <template #subtitle>
          <span v-if="app.count > 0" class="discover-app__count">
            <va-icon name="check_circle" size="1rem" color="success" />
            {{ app.count }} <template v-if="app.count === 1">{{ $t('organization.discover.instance') }}</template><template v-else>{{ $t('organization.discover.instances') }}</template> {{ $t('organization.discover.activated') }}
          </span>
          <span v-else>{{ $t('organization.discover.discoverApp') }}</span>
        </template>
        <template v-if="can.activate" #actions>
          <va-button v-if="can.choose_organization" id="select-plan" @click="openOrganizationModal">
            {{ app.plan_count == 1 ? $t('organization.discover.select') : $t('organization.discover.chooseYourPlan') }}
          </va-button>
          <template v-else>
            <Link v-if="app.plan_count == 1" id="select-plan" :href="plan.url"><va-button>{{ $t('organization.discover.select') }}</va-button></Link>
            <Link v-if="app.plan_count > 1" :href="app.plans_url"><va-button>{{ $t('organization.discover.chooseYourPlan') }}</va-button></Link>
          </template>
        </template>
      </settings-header>
      <va-card-content>
        <app-readiness :readiness="readiness" />
        <va-alert
          v-if="authorization.deny.message && authorization.deny.code !== 'app_not_ready'"
          color="info"
          icon="info"
          class="w-full mb-4"
        >
          <div class="discover-app__deny">
            <span>{{ authorization.deny.message }}</span>
            <Link v-if="authorization.deny.code == 'missing_parent_app'" :href="'/discover/'+app.parent_app.slug">
              <va-button size="small">
                {{ $t('organization.discover.activateParentApp', { name: app.parent_app.name }) }}
              </va-button>
            </Link>
            <Link v-else-if="authorization.deny.code == 'plan_limit_reached'" href="/subscription/options">
              <va-button size="small">
                {{ $t('organization.discover.upgradePlanHere') }}
              </va-button>
            </Link>
          </div>
        </va-alert>
        <div v-if="can.activate && can.has_suborganizations && !can.choose_organization" id="activating-for" class="discover-app__target">
          <va-icon name="info" size="1rem" />
          <span>
            {{ $t('organization.discover.activatingFor', { name: target.name }) }}.
            {{ $t('organization.discover.otherOrganizationsUnavailable') }}
          </span>
        </div>
        <div id="description" class="discover-app__description" v-html="app.description"></div>
        <screenshot-gallery :screenshots="app.screenshots" class="mt-4" />
      </va-card-content>
    </va-card>
    <div v-if="can.activate && app.plan_count == 1" class="aside-layout__aside">
      <plan-card :plan="plan" select :emit-select="can.choose_organization" @select="openOrganizationModal" />
    </div>
  </div>
  <va-modal
    v-model="showOrganizationModal"
    hide-default-actions
    :title="$t('organization.discover.chooseOrganization')"
    size="small"
  >
    <p class="org-modal__intro">{{ $t('organization.discover.chooseOrganizationMessage') }}</p>
    <organization-picker v-model="selectedOrganization" :options="organizations" />
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">{{ $t('common.cancel') }}</va-button>
      <va-button id="continueWithOrganization" :disabled="!selectedOrganization" @click="continueWithOrganization">{{ $t('organization.discover.continue') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    organization: Object,
    organizations: Array,
    target: Object,
    app: Object,
    plan: Object,
    readiness: Object,
    can: Object,
    authorization: Object
  },
  data () {
    return {
      showOrganizationModal: false,
      selectedOrganization: null
    }
  },
  methods: {
    openOrganizationModal () {
      this.selectedOrganization = null
      this.showOrganizationModal = true
    },
    // The plans on offer are the chosen organization's own, so the plans (or the plan, when it has one) come after
    continueWithOrganization () {
      this.showOrganizationModal = false
      router.visit('/discover/' + this.app.slug + '/plans?organization=' + this.selectedOrganization)
    }
  }
}
</script>

<style lang="scss">
  .discover-app {
    &__count {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
    }

    &__deny {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem 1rem;
    }

    &__target {
      display: flex;
      align-items: flex-start;
      gap: 0.5rem;
      margin-bottom: 1rem;
      font-size: 0.9rem;
      color: var(--va-text-secondary);
    }

    &__description {
      max-width: 56rem;
      overflow-x: auto;
      overflow-y: hidden;
      line-height: 1.6;
    }
  }

  .va-table {
    width: 100%;
  }
  #description ol,
  #description li,
  #description ul {
    all: revert
  }
  #description hr {
    border-color: #DEE5F2;
    background-color: #DEE5F2;
    color: #DEE5F2;
    border-bottom: 0px
  }
</style>
