<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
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
    :title="$t('organization.discover.chooseOrganization')"
    :ok-text="$t('organization.discover.continue')"
    :ok-disabled="!selectedOrganization"
    size="small"
    @ok="continueWithOrganization"
  >
    <p class="org-modal__intro">{{ $t('organization.discover.chooseOrganizationMessage') }}</p>
    <div class="org-list" id="availableOrganizations" role="radiogroup">
      <label
        v-for="option in organizations"
        :key="option.id"
        class="org-option"
        :class="{
          'org-option--selected': selectedOrganization === option.id,
          'org-option--disabled': option.disabled
        }"
        :title="option.note || undefined"
      >
        <input
          type="radio"
          name="organization"
          class="org-option__radio"
          :value="option.id"
          :disabled="option.disabled"
          v-model="selectedOrganization"
        />
        <span class="org-option__body">
          <span class="org-option__name">{{ option.name }}</span>
          <span v-if="option.note" class="org-option__reason">
            <va-icon name="info" size="small" />
            {{ option.note }}
          </span>
        </span>
      </label>
    </div>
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

  .org-modal__intro {
    margin-bottom: 1rem;
    color: var(--va-text-secondary);
  }

  .org-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    max-height: 50vh;
    overflow-y: auto;
    padding: 2px;
  }

  .org-option {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.5rem;
    cursor: pointer;
    transition: border-color 0.15s, background-color 0.15s;
  }

  .org-option:hover:not(.org-option--disabled) {
    border-color: var(--va-primary);
  }

  .org-option--selected {
    border-color: var(--va-primary);
    background-color: color-mix(in srgb, var(--va-primary) 8%, transparent);
    box-shadow: 0 0 0 1px var(--va-primary);
  }

  .org-option--disabled {
    cursor: not-allowed;
    opacity: 0.6;
    background-color: var(--va-background-element);
  }

  .org-option__radio {
    margin-top: 0.3rem;
    accent-color: var(--va-primary);
  }

  .org-option__body {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
  }

  .org-option__name {
    font-weight: 600;
  }

  .org-option__reason {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.8125rem;
    color: var(--va-danger);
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
