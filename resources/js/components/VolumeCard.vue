<script setup lang="ts">
interface VolumeEffective {
  enabled: boolean
  size: number | null
  storage_class: string
  access_mode: string | null
  claim?: string | null
  sizing?: string | null
}

interface Volume {
  name: string
  label: string
  follows_quota: boolean
  takes_claim?: boolean
  effective: VolumeEffective
  claim_capacity?: number | null
  claim_problem?: string | null
  used_gi?: number | null
  measured_at?: string | null
  usage_problem?: string | null
  guaranteed_gi?: number | null
  pending_size?: number | null
  growth_problem?: string | null
  ceiling_gi?: number | null
}

// What a volume is given, as one outlined card in a grid of them. What can be done with it (set it up, change
// its claim) is the page's, in the `actions` slot; a note about it goes in `notice`.
defineProps<{
  volume: Volume
  idPrefix: string
  // What to say of the size of a volume that follows the quota: its own page knows what that is
  quotaText: string
}>()
</script>

<template>
  <va-card :id="idPrefix + volume.name" outlined class="volume-card">
    <va-card-title class="volume-card__title">
      <span>{{ $t(volume.label) }}</span>
      <va-chip size="small" :color="volume.effective.enabled ? 'success' : 'secondary'">
        {{ volume.effective.enabled ? $t('admin.volumes.on') : $t('admin.volumes.off') }}
      </va-chip>
    </va-card-title>
    <va-card-content class="volume-card__content">
      <dl v-if="volume.effective.enabled" class="volume-card__details">
        <dt>{{ $t('admin.volumes.size_label') }}</dt>
        <dd>{{ volume.follows_quota ? quotaText : `${volume.effective.size} Gi` }}</dd>
        <template v-if="volume.effective.sizing">
          <dt>{{ $t('admin.volumes.sizing_label') }}</dt>
          <dd>{{ $t('admin.volumes.sizing_' + volume.effective.sizing) }}</dd>
        </template>
        <template v-if="volume.effective.sizing === 'usage' && volume.guaranteed_gi !== null && volume.guaranteed_gi !== undefined">
          <dt>{{ $t('admin.volumes.guaranteed_label') }}</dt>
          <dd>{{ volume.guaranteed_gi }} Gi</dd>
          <dt>{{ $t('admin.volumes.ceiling_label') }}</dt>
          <dd>{{ volume.ceiling_gi }} Gi</dd>
        </template>
        <dt>{{ $t('admin.volumes.storage_class') }}</dt>
        <dd>{{ volume.effective.storage_class || $t('admin.volumes.default') }}</dd>
        <template v-if="volume.effective.access_mode">
          <dt>{{ $t('admin.volumes.access_mode') }}</dt>
          <dd>{{ volume.effective.access_mode }}</dd>
        </template>
        <template v-if="volume.takes_claim">
          <dt>{{ $t('admin.volumes.claim') }}</dt>
          <dd>{{ volume.effective.claim || $t('admin.volumes.none') }}</dd>
        </template>
        <template v-if="volume.claim_capacity !== null && volume.claim_capacity !== undefined">
          <dt>{{ $t('admin.volumes.claim_size_label') }}</dt>
          <dd>{{ volume.claim_capacity }} Gi</dd>
        </template>
        <template v-if="volume.used_gi !== null && volume.used_gi !== undefined">
          <dt>{{ $t('admin.volumes.used_label') }}</dt>
          <dd>
            {{ volume.used_gi }} Gi
            <span v-if="volume.measured_at" class="va-text-secondary">
              ({{ $t('admin.volumes.measured_at', { time: new Date(volume.measured_at).toLocaleString() }) }})
            </span>
          </dd>
        </template>
      </dl>
      <p v-else class="va-text-secondary">{{ $t('admin.volumes.not_enabled') }}</p>
      <va-alert v-if="volume.effective.claim && volume.claim_problem" color="warning" class="mt-3">
        {{ volume.claim_problem }}
      </va-alert>
      <va-alert v-if="volume.effective.enabled && volume.growth_problem" color="danger" class="mt-3">
        {{ volume.growth_problem }}
      </va-alert>
      <va-alert v-if="volume.effective.enabled && volume.pending_size" color="info" class="mt-3">
        {{ $t('admin.volumes.pending_size', { size: volume.pending_size }) }}
      </va-alert>
      <va-alert v-if="volume.effective.enabled && volume.usage_problem" color="warning" class="mt-3">
        {{ volume.usage_problem }}
      </va-alert>
      <div v-if="$slots.notice" class="va-text-secondary mt-3">
        <slot name="notice" />
      </div>
    </va-card-content>
    <va-card-actions v-if="$slots.actions" align="left">
      <slot name="actions" />
    </va-card-actions>
  </va-card>
</template>

<style>
/* The grid the cards are laid out in, wherever they are shown */
.volume-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr));
  gap: 1rem;
}
</style>

<style scoped>
.volume-card {
  height: 100%;
}

.volume-card__title {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
}

.volume-card__details {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 0.375rem 1rem;
  margin: 0;
}

.volume-card__details dt {
  font-weight: 600;
}

.volume-card__details dd {
  margin: 0;
  color: var(--va-text-secondary);
  overflow-wrap: anywhere;
}
</style>
