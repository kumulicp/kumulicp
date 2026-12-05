<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import ChangeSummary from '@/components/updates/ChangeSummary.vue'
import EntityTile from '@/components/EntityTile.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsToggle from '@/components/SettingsToggle.vue'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'

</script>
<template>
  <Head>
    <title>{{ $t('admin.updates.title') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="$t('admin.updates.title')" icon="system_update">
      <template #subtitle>
        <span v-if="summary.instances > 0">
          <span id="summaryInstances">{{ $t('admin.updates.appInstances', { count: summary.instances }) }}</span>
          · {{ $t('admin.updates.organizations', { count: summary.organizations }) }}
          <template v-if="summary.since">· {{ $t('admin.updates.since', { date: formatDate(summary.since) }) }}</template>
        </span>
        <span v-else-if="subscriptions.total === 0" id="noUpdates">{{ $t('admin.updates.none') }}</span>
      </template>
      <template #actions>
        <va-button id="scan" preset="secondary" border-color="primary" icon="refresh" :loading="scanning" :disabled="scanning" @click="scan">
          {{ $t('admin.updates.checkAgain') }}
        </va-button>
      </template>
    </settings-header>

    <va-card-content>
      <!-- What is out of date, a row for each edit that put it there -->
      <settings-section
        v-if="!reviewing"
        id="groups"
        icon="difference"
        :title="$t('admin.updates.byChange')"
        :description="$t('admin.updates.description')"
        stacked
      >
        <div v-if="summary.aspects.length > 0" class="data-table__chips">
          <va-chip
            v-for="aspect in summary.aspects"
            :key="aspect.key"
            :id="'aspect-' + aspect.key"
            size="small"
            :color="filters.aspect === aspect.key ? 'primary' : 'textSecondary'"
            :outline="filters.aspect !== aspect.key"
            role="button"
            :aria-pressed="filters.aspect === aspect.key"
            class="updates__filter"
            @click="filter({ aspect: filters.aspect === aspect.key ? null : aspect.key })"
          >
            {{ aspect.label }} · {{ aspect.instances }}
          </va-chip>
        </div>

        <div v-if="summary.instances === 0" class="data-table-empty">
          <va-icon name="task_alt" size="2rem" />
          <div>{{ $t('admin.updates.none') }}</div>
        </div>
        <va-scroll-container v-else class="data-table-box" horizontal>
          <table class="data-table data-table--hoverable">
            <thead>
              <tr>
                <th>{{ $t('admin.updates.changed') }}</th>
                <th>{{ $t('admin.updates.outOfDate') }}</th>
                <th>{{ $t('admin.updates.instances') }}</th>
                <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.updates.actions') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="group in groups" :key="group.change ? group.change.id : 'none'">
                <td>
                  <div class="data-table__stack updates__change">
                    <span class="data-table__name"><ChangeSummary :change="group.change" /></span>
                    <span v-if="group.since" class="data-table__sub">{{ $t('admin.updates.since', { date: formatDate(group.since) }) }}</span>
                  </div>
                </td>
                <td>
                  <div class="data-table__chips">
                    <va-chip v-for="aspect in group.aspects" :key="aspect.key" size="small" color="warning">
                      {{ aspect.label }} · {{ aspect.instances }}
                    </va-chip>
                  </div>
                </td>
                <td class="data-table__nowrap">
                  <div class="data-table__stack">
                    <span>{{ $t('admin.updates.appInstances', { count: group.instances }) }}</span>
                    <span class="data-table__sub">{{ $t('admin.updates.organizations', { count: group.organizations }) }}</span>
                  </div>
                </td>
                <td class="data-table__shrink">
                  <div class="data-table__actions">
                    <va-button
                      preset="secondary"
                      size="small"
                      :class="'review-' + groupKey(group)"
                      @click="filter({ change: groupKey(group) })"
                    >{{ $t('admin.updates.review') }}</va-button>
                    <va-button
                      size="small"
                      :class="'apply-' + groupKey(group)"
                      @click="askToApply({ change: groupKey(group) })"
                    >{{ $t('admin.updates.updateThese') }}</va-button>
                    <va-button
                      preset="secondary"
                      size="small"
                      color="textSecondary"
                      :class="'dismiss-' + groupKey(group)"
                      @click="askToDismiss({ change: groupKey(group) })"
                    >{{ $t('admin.updates.dismiss') }}</va-button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>

      <!-- The app instances of one change or one kind of change, to update or pass over a few at a time -->
      <settings-section
        v-else
        id="instances"
        icon="apps"
        :title="$t('admin.updates.instances')"
        stacked
      >
        <template #description>
          <va-button id="backToChanges" preset="plain" icon="arrow_back" size="small" @click="filter({ change: null, aspect: null })">
            {{ $t('admin.updates.backToChanges') }}
          </va-button>
        </template>
        <template #actions>
          <span v-if="selected.length > 0" class="updates__selected">{{ $t('admin.updates.selectedCount', { count: selected.length }) }}</span>
          <va-button
            id="applySelected"
            size="small"
            :disabled="selected.length === 0"
            @click="askToApply({ instance_ids: selected })"
          >{{ $t('admin.updates.updateSelected') }}</va-button>
          <va-button
            id="dismissSelected"
            preset="secondary"
            size="small"
            color="textSecondary"
            :disabled="selected.length === 0"
            @click="askToDismiss({ instance_ids: selected })"
          >{{ $t('admin.updates.dismissSelected') }}</va-button>
        </template>

        <div v-if="instances.length === 0" class="data-table-empty">
          <va-icon name="search_off" size="2rem" />
          <div>{{ $t('admin.updates.noInstances') }}</div>
        </div>
        <va-scroll-container v-else class="data-table-box" horizontal>
          <table class="data-table data-table--hoverable">
            <thead>
              <tr>
                <th class="data-table__shrink">
                  <va-checkbox
                    id="selectAll"
                    :model-value="allSelected ? true : (selected.length > 0 ? null : false)"
                    indeterminate
                    :aria-label="$t('admin.updates.selectAll')"
                    @update:model-value="selectAll(!allSelected)"
                  />
                </th>
                <th>{{ $t('admin.updates.organization') }}</th>
                <th>{{ $t('admin.updates.application') }}</th>
                <th>{{ $t('admin.updates.version') }}</th>
                <th>{{ $t('admin.updates.outOfDate') }}</th>
                <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.updates.actions') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="instance in instances" :key="instance.id">
                <td class="data-table__shrink"><va-checkbox v-model="selected" :array-value="instance.id" :aria-label="instance.label" /></td>
                <td>
                  <div class="data-table__person">
                    <entity-tile icon="business" size="2.25rem" />
                    <span v-if="$page.props.tenancy.single" class="data-table__name">{{ instance.organization.name }}</span>
                    <Link v-else :href="'/admin/organizations/' + instance.organization.id" class="data-table__name">{{ instance.organization.name }}</Link>
                  </div>
                </td>
                <td>{{ instance.label }}</td>
                <td class="data-table__muted data-table__nowrap">{{ instance.version }}</td>
                <td>
                  <div v-for="aspect in instance.aspects" :key="aspect.key" class="updates__aspect">
                    <va-chip size="small" color="warning">{{ aspect.label }}</va-chip>
                    <span class="data-table__sub"><ChangeSummary :change="aspect.change" /></span>
                  </div>
                </td>
                <td class="data-table__shrink">
                  <div class="data-table__actions">
                    <Link :href="'/admin/organizations/' + instance.organization.id + '/apps/' + instance.id + '/edit'">
                      <va-button size="small" :class="'update-' + instance.id">{{ $t('admin.updates.update') }}</va-button>
                    </Link>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
        <va-pagination
          v-if="pagination && pagination.last_page > 1"
          class="justify-center"
          :model-value="pagination.current_page"
          :total="pagination.total"
          :page-size="pagination.per_page"
          :direction-links="false"
          @update:model-value="goToPage"
        />
      </settings-section>

      <!-- Organizations whose subscription no longer matches their plan -->
      <settings-section
        v-if="!reviewing && subscriptions.total > 0"
        id="subscriptions"
        icon="receipt_long"
        :title="$t('admin.updates.subscriptionsTitle')"
        :description="$t('admin.updates.subscriptionsHelp')"
        stacked
      >
        <template #actions>
          <span id="subscriptionsTotal" class="updates__selected">{{ $t('admin.updates.organizations', { count: subscriptions.total }) }}</span>
          <va-button id="updateAllSubscriptions" size="small" @click="applySubscriptions({ all: true })">
            {{ $t('admin.updates.updateAll') }}
          </va-button>
          <va-button
            id="dismissAllSubscriptions"
            preset="secondary"
            size="small"
            color="textSecondary"
            @click="askToDismiss({ all: true }, '/admin/server/updates/subscriptions/dismiss')"
          >{{ $t('admin.updates.dismissAll') }}</va-button>
        </template>
        <va-scroll-container class="data-table-box" horizontal>
          <table class="data-table data-table--hoverable">
            <thead>
              <tr>
                <th>{{ $t('admin.updates.organization') }}</th>
                <th>{{ $t('admin.updates.outOfDate') }}</th>
                <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.updates.actions') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="organization in subscriptions.items" :key="organization.id">
                <td>
                  <div class="data-table__person">
                    <entity-tile icon="business" size="2.25rem" />
                    <Link :href="'/admin/organizations/' + organization.id" class="data-table__name">{{ organization.name }}</Link>
                  </div>
                </td>
                <td>
                  <div v-for="aspect in organization.aspects" :key="aspect.key" class="updates__aspect">
                    <va-chip size="small" color="warning">{{ aspect.label }}</va-chip>
                    <span class="data-table__sub"><ChangeSummary :change="aspect.change" /></span>
                  </div>
                </td>
                <td class="data-table__shrink">
                  <div class="data-table__actions">
                    <va-button size="small" :class="'update-subscription-' + organization.id" @click="applySubscriptions({ organization_ids: [organization.id] })">
                      {{ $t('admin.updates.update') }}
                    </va-button>
                    <va-button
                      preset="secondary"
                      size="small"
                      color="textSecondary"
                      :class="'dismiss-subscription-' + organization.id"
                      @click="askToDismiss({ organization_ids: [organization.id] }, '/admin/server/updates/subscriptions/dismiss')"
                    >{{ $t('admin.updates.dismiss') }}</va-button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
        <p v-if="subscriptions.total > subscriptions.items.length" class="va-text-secondary m-0">
          {{ $t('admin.updates.andMore', { count: subscriptions.total - subscriptions.items.length }) }}
        </p>
      </settings-section>

      <settings-section
        id="policy"
        icon="autorenew"
        :title="$t('admin.updates.autoTitle')"
        :description="$t('admin.updates.autoHelp')"
      >
        <settings-toggle
          id="autoEnabled"
          :model-value="policy.enabled"
          :label="$t('admin.updates.autoSwitch')"
          @update:model-value="setAutoEnabled"
        />
        <div v-if="policy.enabled">
          <va-button id="autoChoose" preset="secondary" icon="tune" @click="showPolicyModal = true">
            {{ $t('admin.updates.autoChoose') }}
          </va-button>
        </div>
      </settings-section>
    </va-card-content>
  </va-card>

  <va-modal v-model="showPolicyModal" hide-default-actions no-padding class="p-0">
    <template #content="{ ok }">
      <va-card-title class="m-0">{{ $t('admin.updates.autoChoose') }}</va-card-title>
      <va-card-content id="policyAspects" class="m-0 updates__policy">
        <div v-for="group in policyGroups" :key="group.id" :class="'updates__policy-group policy-group-' + group.id">
          <h3 class="updates__policy-title">{{ group.name ?? $t('admin.updates.autoCore') }}</h3>
          <settings-toggle
            v-for="aspect in group.aspects"
            :key="aspect.key"
            :id="'auto-' + group.id + '-' + aspect.key"
            :model-value="aspect.mode === 'auto'"
            :label="aspect.label"
            :aria-label="$t('admin.updates.autoAspect') + ': ' + aspect.label"
            @update:model-value="setAspectMode(aspect, $event)"
          >
            <template v-if="aspect.disruptive" #badge>
              <va-chip size="small" color="warning">{{ $t('admin.updates.disruptiveTag') }}</va-chip>
            </template>
          </settings-toggle>
        </div>
      </va-card-content>
      <va-card-actions align="right">
        <va-button class="mr-2" @click="ok">{{ $t('admin.updates.autoClose') }}</va-button>
      </va-card-actions>
    </template>
  </va-modal>

  <va-modal v-model="showApplyModal" hide-default-actions no-padding class="p-0">
    <template #content="{ ok }">
      <va-card-title class="m-0">{{ $t('admin.updates.applyTitle') }}</va-card-title>
      <va-card-content class="m-0 updates__apply">
        <p v-if="!preview" class="va-text-secondary">{{ $t('admin.updates.applyLoading') }}</p>
        <p v-else-if="preview.instances === 0" id="applyNothing">{{ $t('admin.updates.applyNothing') }}</p>
        <template v-else>
          <p id="applySummary" class="m-0">{{ $t('admin.updates.applySummary', { count: preview.instances }) }}</p>
          <div class="data-table-box">
            <table class="data-table">
              <tbody>
                <tr v-for="step in preview.steps" :key="step.key">
                  <td>
                    <div class="data-table__chips">
                      {{ step.label }}
                      <va-chip v-if="step.disruptive" size="small" color="warning">{{ $t('admin.updates.disruptiveTag') }}</va-chip>
                    </div>
                  </td>
                  <td class="data-table__number data-table__nowrap">{{ $t('admin.updates.appInstances', { count: step.instances }) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <va-alert v-if="preview.disruptive" id="applyDisruptive" color="warning" icon="warning" class="full-width">
            {{ $t('admin.updates.applyDisruptive') }}
          </va-alert>
          <p v-if="preview.skipped.not_active" class="va-text-secondary m-0">{{ $t('admin.updates.applySkippedNotActive', { count: preview.skipped.not_active }) }}</p>
          <p v-if="preview.skipped.nothing_to_do" class="va-text-secondary m-0">{{ $t('admin.updates.applySkippedNothing', { count: preview.skipped.nothing_to_do }) }}</p>
          <p id="applyWaves" class="va-text-secondary m-0">{{ $t('admin.updates.applyWaves', { waves: preview.waves.join(', ') }) }}</p>
          <div class="settings-section__row">
            <va-input id="canary" v-model.number="rollout.canary" class="full-width" type="number" min="0" max="20" :label="$t('admin.updates.canary')" />
            <va-input id="batch" v-model.number="rollout.batch" class="full-width" type="number" min="1" max="100" :label="$t('admin.updates.batch')" />
          </div>
          <div class="settings-section__row">
            <va-input id="windowStart" v-model="rollout.start_time" class="full-width" type="time" :label="$t('admin.updates.windowStart')" />
            <va-input id="windowEnd" v-model="rollout.end_time" class="full-width" type="time" :label="$t('admin.updates.windowEnd')" />
          </div>
        </template>
      </va-card-content>
      <va-card-actions align="right">
        <va-button color="textInverted" :disabled="applying" @click="ok">{{ $t('common.cancel') }}</va-button>
        <va-button
          id="confirmApply"
          class="mr-2"
          :loading="applying"
          :disabled="applying || !preview || preview.instances === 0"
          @click="apply(ok)"
        >{{ $t('admin.updates.applyConfirm') }}</va-button>
      </va-card-actions>
    </template>
  </va-modal>

  <va-modal v-model="showDismissModal" hide-default-actions no-padding class="p-0">
    <template #content="{ ok }">
      <va-card-title class="m-0">{{ $t('admin.updates.dismissTitle') }}</va-card-title>
      <va-card-content class="m-0">
        <p>{{ $t('admin.updates.dismissText') }}</p>
      </va-card-content>
      <va-card-actions align="right">
        <va-button color="textInverted" :disabled="dismissing" @click="ok">{{ $t('common.cancel') }}</va-button>
        <va-button id="confirmDismiss" class="mr-2" color="warning" :loading="dismissing" :disabled="dismissing" @click="dismiss(ok)">
          {{ $t('admin.updates.dismissConfirm') }}
        </va-button>
      </va-card-actions>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    summary: Object,
    groups: Array,
    filters: Object,
    instances: Array,
    pagination: Object,
    policy: Object,
    subscriptions: Object
  },
  data () {
    return {
      selected: [],
      scanning: false,
      showPolicyModal: false,
      showDismissModal: false,
      dismissing: false,
      dismissTarget: null,
      dismissUrl: '/admin/server/updates/dismiss',
      showApplyModal: false,
      applying: false,
      applyTarget: null,
      preview: null,
      rollout: { canary: 1, batch: 10, start_time: '', end_time: '' }
    }
  },
  computed: {
    // Looking at the instances of one change or aspect, which is a page load of its own
    reviewing () {
      return this.filters.change !== null || this.filters.aspect !== null
    },
    // Core settings (what every app has) first, then each app with what is its own
    policyGroups () {
      const core = this.policy.aspects.filter(aspect => aspect.apps.length === 0)
      const apps = {}
      this.policy.aspects.forEach(aspect => {
        aspect.apps.forEach(app => { (apps[app] = apps[app] || []).push(aspect) })
      })

      const groups = Object.keys(apps).sort((a, b) => a.localeCompare(b)).map(name => ({ id: name, name, aspects: apps[name] }))

      return core.length > 0 ? [{ id: 'core', name: null, aspects: core }, ...groups] : groups
    },
    allSelected () {
      return this.instances.length > 0 && this.selected.length === this.instances.length
    }
  },
  watch: {
    // A new page, or another filter, is a new list
    instances () {
      this.selected = []
    },
    // How many are updated first or at a time changes the waves
    'rollout.canary' () {
      this.loadPreview()
    },
    'rollout.batch' () {
      this.loadPreview()
    }
  },
  methods: {
    formatDate (iso) {
      return new Date(iso).toLocaleDateString()
    },
    groupKey (group) {
      return group.change ? String(group.change.id) : 'none'
    },
    selectAll (selected) {
      this.selected = selected ? this.instances.map(instance => instance.id) : []
    },
    filter (changes) {
      const query = { change: this.filters.change, aspect: this.filters.aspect, ...changes }
      Object.keys(query).forEach(key => query[key] === null && delete query[key])

      router.get('/admin/server/updates', query, { preserveScroll: true })
    },
    goToPage (page) {
      const query = { change: this.filters.change, aspect: this.filters.aspect, page }
      Object.keys(query).forEach(key => query[key] === null && delete query[key])

      router.get('/admin/server/updates', query, { preserveScroll: true })
    },
    scan () {
      this.scanning = true
      router.post('/admin/server/updates/scan', {}, {
        preserveScroll: true,
        onFinish: () => { this.scanning = false }
      })
    },
    askToApply (target) {
      this.applyTarget = target
      this.preview = null
      this.showApplyModal = true
      this.loadPreview()
    },
    rolloutOptions () {
      const options = { canary: this.rollout.canary, batch: this.rollout.batch }
      if (this.rollout.start_time && this.rollout.end_time) {
        options.start_time = this.rollout.start_time
        options.end_time = this.rollout.end_time
      }

      return options
    },
    loadPreview () {
      if (!this.showApplyModal || !this.applyTarget) {
        return
      }

      const target = this.applyTarget
      axios.post('/admin/server/updates/preview', { ...target, ...this.rolloutOptions() }).then(response => {
        // Not the answer to a question that was asked before another
        if (target === this.applyTarget) {
          this.preview = response.data
        }
      })
    },
    apply (close) {
      this.applying = true
      router.post('/admin/server/updates/apply', { ...this.applyTarget, ...this.rolloutOptions() }, {
        preserveScroll: true,
        onSuccess: () => {
          this.selected = []
          close()
        },
        onFinish: () => { this.applying = false }
      })
    },
    setAutoEnabled (enabled) {
      router.post('/admin/server/updates/policy', { enabled }, { preserveScroll: true, preserveState: true })
    },
    setAspectMode (aspect, auto) {
      router.post('/admin/server/updates/policy', { aspect: aspect.key, mode: auto ? 'auto' : 'manual' }, { preserveScroll: true, preserveState: true })
    },
    applySubscriptions (target) {
      router.post('/admin/server/updates/subscriptions/apply', target, { preserveScroll: true })
    },
    askToDismiss (target, url = '/admin/server/updates/dismiss') {
      this.dismissUrl = url
      this.dismissTarget = target
      this.showDismissModal = true
    },
    dismiss (close) {
      this.dismissing = true
      router.post(this.dismissUrl, this.dismissTarget, {
        preserveScroll: true,
        onSuccess: () => {
          this.selected = []
          close()
        },
        onFinish: () => { this.dismissing = false }
      })
    }
  }
}
</script>

<style lang="scss">
  .updates__filter {
    cursor: pointer;
  }

  .updates__change {
    max-width: 26rem;
  }

  // One thing out of date: what it is, then the edit that did it
  .updates__aspect {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 0.5rem;

    & + & {
      margin-top: 0.375rem;
    }
  }

  .updates__selected {
    align-self: center;
    font-size: 0.875rem;
    color: var(--va-text-secondary);
  }

  .updates__policy {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: min(32rem, 80vw);
  }

  .updates__policy-group {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .updates__policy-title {
    margin: 0;
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: var(--va-text-secondary);
  }

  .updates__apply {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    min-width: min(32rem, 80vw);
  }
</style>
