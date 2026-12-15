<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

// Which copy of the plan's settings is being edited (docs/plan-config-drafts-plan.md, section 4): the live plan, or its
// draft for the next version, with what can be done to the draft. The page below saves to the copy chosen here.
const props = defineProps({
  app: { type: Object, required: true },
  plan: { type: Object, required: true },
  copy: { type: String, required: true },
  drafts: { type: Object, required: true }
})

const { t } = useI18n()
const base = computed(() => '/admin/apps/' + props.app.slug + '/plans/' + props.plan.id)
const draft = computed(() => props.drafts.draft)
const behind = computed(() => (draft.value?.live_changes ?? 0) > 0)
const canPublish = computed(() => !! draft.value?.enabled && ! behind.value)

const options = computed(() => [
  { value: 'live', text: t('admin.plans.draftLive', { version: props.drafts.live_version ?? '-' }) },
  ...(draft.value ? [{ value: 'draft', text: t('admin.plans.draftFor', { version: draft.value.version.name }) }] : [])
])

const version = ref(props.drafts.candidates[0]?.id ?? null)
const busy = ref(false)
const showDiscard = ref(false)
const showConflicts = ref(false)
const conflicts = ref<any[]>([])
const take = ref<Record<string, string>>({})
const unresolved = computed(() => conflicts.value.some(row => ! take.value[row.path]))

const choose = (value: string) => router.get(base.value + '/configurations', value === 'draft' ? { for: 'draft' } : {})
const create = () => router.post(base.value + '/draft', { version_id: version.value })
const discard = () => router.delete(base.value + '/draft', { onFinish: () => { showDiscard.value = false } })
const publish = () => router.post(base.value + '/draft/publish')

// Carries the draft onto the live plan as it is. A setting changed both ways asks which side wins first.
async function rebase () {
  busy.value = true

  try {
    const { data } = await axios.post(base.value + '/draft/rebase', { take: take.value })

    if (data.rebased) {
      showConflicts.value = false
      router.reload()
      return
    }

    conflicts.value = (await axios.get(base.value + '/draft')).data.conflicts
    showConflicts.value = true
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="plan-draft">
    <div class="plan-draft__bar">
      <va-select
        id="plan-copy"
        class="plan-draft__select"
        :model-value="copy"
        :options="options"
        value-by="value"
        text-by="text"
        :label="$t('admin.plans.draftSettingsFor')"
        @update:model-value="choose"
      />
      <template v-if="! draft && drafts.candidates.length">
        <va-select
          id="draft-version"
          v-model="version"
          class="plan-draft__select"
          :options="drafts.candidates"
          value-by="id"
          text-by="name"
          :label="$t('admin.plans.draftVersion')"
        />
        <va-button id="create-draft" preset="secondary" border-color="primary" :disabled="! version" @click="create">{{ $t('admin.plans.draftCreate') }}</va-button>
      </template>
    </div>

    <va-alert v-if="copy === 'draft' && draft" id="draft-banner" color="warning" class="plan-draft__banner" :title="$t('admin.plans.draftEditing', { version: draft.version.name })">
      <p>{{ $t('admin.plans.draftNote') }}</p>
      <p v-if="behind" class="mt-1">{{ $t('admin.plans.draftBehind', draft.live_changes) }}</p>
      <p v-else-if="! draft.enabled" class="mt-1">{{ $t('admin.plans.draftPublishedWithVersion', { version: draft.version.name }) }}</p>
      <div class="plan-draft__actions">
        <va-button v-if="behind" id="rebase-draft" size="small" :loading="busy" @click="rebase">{{ $t('admin.plans.draftRebase') }}</va-button>
        <va-button id="publish-draft" size="small" :disabled="! canPublish" @click="publish">{{ $t('admin.plans.draftPublish') }}</va-button>
        <va-button id="discard-draft" size="small" color="danger" preset="secondary" @click="showDiscard = true">{{ $t('admin.plans.draftDiscard') }}</va-button>
      </div>
    </va-alert>
  </div>

  <va-modal v-model="showDiscard" hide-default-actions size="small" :title="$t('admin.plans.draftDiscardTitle')">
    <p>{{ $t('admin.plans.draftDiscardNote') }}</p>
    <template #footer>
      <va-button preset="secondary" @click="showDiscard = false">{{ $t('common.cancel') }}</va-button>
      <va-button id="confirm-discard-draft" color="danger" @click="discard">{{ $t('admin.plans.draftDiscard') }}</va-button>
    </template>
  </va-modal>

  <va-modal v-model="showConflicts" hide-default-actions size="medium" :title="$t('admin.plans.draftConflictsTitle')">
    <p class="mb-3">{{ $t('admin.plans.draftConflictsNote') }}</p>
    <div v-for="row in conflicts" :key="row.path" class="plan-draft__conflict">
      <div>{{ row.label }}</div>
      <code class="plan-draft__path">{{ row.path }}</code>
      <va-radio v-model="take[row.path]" option="live" :label="$t('admin.plans.draftTakeLive') + ': ' + row.from" />
      <va-radio v-model="take[row.path]" option="draft" :label="$t('admin.plans.draftTakeDraft') + ': ' + row.to" />
    </div>
    <template #footer>
      <va-button preset="secondary" @click="showConflicts = false">{{ $t('common.cancel') }}</va-button>
      <va-button id="confirm-rebase-draft" :disabled="unresolved || busy" @click="rebase">{{ $t('admin.plans.draftRebase') }}</va-button>
    </template>
  </va-modal>
</template>

<style scoped>
.plan-draft {
  margin-bottom: 1rem;
}

.plan-draft__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 0.75rem;
}

.plan-draft__select {
  min-width: 14rem;
}

.plan-draft__banner {
  margin-top: 0.75rem;
}

.plan-draft__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 0.75rem;
}

.plan-draft__conflict {
  padding: 0.5rem 0;
  border-bottom: 1px solid var(--va-background-border);
}

.plan-draft__path {
  display: block;
  font-size: 0.75rem;
  color: var(--va-text-secondary);
  overflow-wrap: anywhere;
}
</style>
