<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import { Link } from '@inertiajs/vue3'
import SupportLayout from './SupportLayout.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SupportSubheader from '@/components/tickets/SupportSubheader.vue'
</script>
<template>
  <Head>
    <title>{{ integration ? integration.name : driver.label }} - Control Panel</title>
  </Head>
  <SupportSubheader
    :title="integration ? integration.name : $t('tickets.integrations.newOfType', { type: driver.label })"
    back="/admin/support/integrations"
    :back-label="$t('tickets.integrations.title')"
  >
    <template #meta>
      <va-chip size="small" color="info">{{ driver.label }}</va-chip>
      <va-chip v-if="integration" size="small" :color="integration.enabled ? 'success' : 'textSecondary'">
        {{ integration.enabled ? $t('tickets.integrations.on') : $t('tickets.integrations.off') }}
      </va-chip>
    </template>
    <template v-if="integration" #actions>
      <Link :href="`/admin/support/integrations/${integration.id}/deliveries`">
        <va-button preset="secondary" border-color="primary" icon="outbox">{{ $t('tickets.integrations.deliveries') }}</va-button>
      </Link>
    </template>
  </SupportSubheader>

  <div v-if="(revealed && Object.keys(revealed).length) || integration?.disabled_reason" class="integration-edit__alerts">
    <va-alert v-if="revealed && Object.keys(revealed).length" color="warning" id="revealed" class="w-full">
      <div><strong>{{ $t('tickets.integrations.secretShown') }}</strong></div>
      <div v-for="(value, key) in revealed" :key="key" class="integration-secret">
        <code>{{ value }}</code>
        <va-button size="small" preset="plain" @click="copy(value)">{{ $t('tickets.integrations.copy') }}</va-button>
      </div>
    </va-alert>

    <va-alert v-if="integration && integration.disabled_reason" color="danger" class="w-full">
      {{ integration.disabled_reason }}
    </va-alert>
  </div>

  <div>
    <form class="t-stack integration-edit__form" @submit.prevent="save">
      <div>
        <settings-section icon="link" :title="$t('tickets.integrations.connection')" :description="$t('tickets.integrations.connectionDescription')">
          <va-input
            v-model="form.name"
            id="name"
            :label="$t('tickets.integrations.name')"
            required-mark
            :error="!!form.errors.name"
            :error-messages="form.errors.name"
          />

        <!-- The driver's own settings: the form is built from its schema -->
        <template v-for="field in driver.schema" :key="field.key">
          <template v-if="field.type === 'secret' && field.generated">
            <div v-if="integration">
              <div class="va-input-label">{{ field.label }}</div>
              <div class="t-muted">{{ field.help }}</div>
              <div class="t-actions mt-2">
                <va-button size="small" preset="secondary" border-color="primary" @click.prevent="reveal">{{ $t('tickets.integrations.reveal') }}</va-button>
                <va-button v-if="integration.has_generated_secret" size="small" color="warning" @click.prevent="rotate">{{ $t('tickets.integrations.rotate') }}</va-button>
              </div>
            </div>
            <div v-else class="t-muted">{{ $t('tickets.integrations.secretWillBeGenerated') }}</div>
          </template>

          <va-input
            v-else-if="field.type === 'secret'"
            v-model="form.config[field.key]"
            type="password"
            autocomplete="new-password"
            :label="field.label"
            :placeholder="integration && integration.secrets_set[field.key] ? $t('tickets.integrations.secretSaved') : ''"
            :messages="field.help"
            :required-mark="field.required && !(integration && integration.secrets_set[field.key])"
            :error="!!form.errors['config.' + field.key]"
            :error-messages="form.errors['config.' + field.key]"
          />

          <va-switch v-else-if="field.type === 'toggle'" v-model="form.config[field.key]" :label="field.label" />

          <va-select
            v-else-if="field.type === 'select'"
            v-model="form.config[field.key]"
            :label="field.label"
            :options="field.options"
            value-by="value"
            text-by="text"
            :messages="field.help"
          />

          <va-input
            v-else
            v-model="form.config[field.key]"
            :label="field.label"
            :type="field.type === 'number' ? 'number' : 'text'"
            :placeholder="field.default || ''"
            :messages="field.help"
            :required-mark="field.required"
            :error="!!form.errors['config.' + field.key]"
            :error-messages="form.errors['config.' + field.key]"
          />
        </template>

          <va-switch v-if="!integration" v-model="form.enabled" :label="$t('tickets.integrations.startOn')" />
        </settings-section>

        <!-- Which events a webhook wants -->
        <settings-section v-if="driver.kind === 'webhook'" icon="notifications" :title="$t('tickets.integrations.eventsLabel')" :description="$t('tickets.integrations.eventsDescription')">
          <div>
            <va-checkbox
              v-for="event in driver.events"
              :key="event"
              v-model="form.events"
              :array-value="event"
              :label="$t(`tickets.integrations.eventNames.${event.replace('.', '_')}`)"
              class="d-block mb-2"
            />
            <div v-if="form.errors.events" class="text-danger">{{ form.errors.events }}</div>
          </div>
        </settings-section>

        <!-- How a tracker follows the ticket -->
        <settings-section v-if="driver.kind === 'tracker'" icon="sync" :title="$t('tickets.integrations.syncTitle')" :description="$t('tickets.integrations.syncDescription')">
          <va-switch v-model="form.options.auto_create" class="d-block" :label="$t('tickets.integrations.autoCreate')" />
          <va-switch v-model="form.options.sync_state" class="d-block" :label="$t('tickets.integrations.syncState')" />
          <va-switch v-model="form.options.sync_time" class="d-block" :label="timeLabel" />
        </settings-section>

        <!-- What the tracker may send back -->
        <settings-section v-if="driver.inbound" icon="call_received" :title="$t('tickets.integrations.inbound.title')" :description="$t('tickets.integrations.inbound.help')">
          <div v-if="integration && integration.inbound_url" id="inboundUrl">
            <div class="t-muted">{{ $t('tickets.integrations.inbound.url') }}</div>
            <div class="integration-secret">
              <code>{{ integration.inbound_url }}</code>
              <va-button size="small" preset="plain" @click.prevent="copy(integration.inbound_url)">{{ $t('tickets.integrations.copy') }}</va-button>
            </div>
          </div>
          <div v-else class="t-muted">{{ $t('tickets.integrations.inbound.urlAfterSave') }}</div>
          <va-switch v-model="form.options.inbound_comments" class="d-block" :label="$t('tickets.integrations.inbound.comments')" />
          <va-switch v-model="form.options.inbound_resolve" class="d-block" :label="$t('tickets.integrations.inbound.resolve')" />
        </settings-section>

        <!-- Which tickets -->
        <settings-section icon="filter_alt" :title="$t('tickets.integrations.filtersLabel')" :description="$t('tickets.integrations.filtersHelp')">
          <va-select v-model="form.filters.types" :label="$t('tickets.type')" :options="choices.types" value-by="value" text-by="text" multiple clearable />
          <va-select v-model="form.filters.priorities" :label="$t('tickets.priorityLabel')" :options="choices.priorities" value-by="value" text-by="text" multiple clearable />
          <va-select v-model="form.filters.categories" :label="$t('tickets.category')" :options="choices.categories" value-by="value" text-by="text" multiple clearable />
        </settings-section>

        <!-- What is allowed to leave, and where it may go -->
        <settings-section icon="shield" :title="$t('tickets.integrations.privacyTitle')" :description="$t('tickets.integrations.privacyHelp')">
          <va-switch v-model="form.options.include_requester" class="d-block" :label="$t('tickets.integrations.includeRequester')" />
          <div>
            <va-switch v-model="form.options.allow_internal" class="d-block" :label="$t('tickets.integrations.allowInternal')" />
            <div class="t-muted t-danger-text mt-1">{{ $t('tickets.integrations.allowInternalHelp') }}</div>
          </div>
        </settings-section>
      </div>

      <div class="t-actions t-actions--stack integration-edit__save" :class="{ 'integration-edit__save--divided': integration }">
        <va-button type="submit" id="save" :disabled="form.processing">{{ $t('common.save') }}</va-button>
        <Link href="/admin/support/integrations"><va-button preset="secondary" border-color="primary">{{ $t('common.cancel') }}</va-button></Link>
      </div>
    </form>

    <settings-section v-if="integration" icon="build" :title="$t('tickets.integrations.manage')" :description="$t('tickets.integrations.manageDescription')">
      <div class="t-actions t-actions--stack">
        <va-button preset="secondary" border-color="primary" :disabled="testing" @click="test">{{ $t('tickets.integrations.test') }}</va-button>
        <span v-if="testResult" :class="testResult.ok ? 'text-success' : 'text-danger'">{{ testResult.message }}</span>
      </div>
      <div class="t-actions t-actions--stack">
        <va-button :color="integration.enabled ? 'warning' : 'success'" @click="toggleEnabled">
          {{ integration.enabled ? $t('tickets.integrations.switchOff') : $t('tickets.integrations.switchOn') }}
        </va-button>
        <va-button preset="secondary" border-color="danger" color="danger" @click="showDelete = true">{{ $t('common.delete') }}</va-button>
      </div>
    </settings-section>
  </div>

  <va-modal v-model="showDelete" size="small" hide-default-actions :title="$t('tickets.integrations.deleteTitle')" :message="$t('tickets.integrations.deleteMessage')">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">{{ $t('common.cancel') }}</va-button>
      <va-button color="danger" @click="destroy">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>
<script>
import { router, useForm } from '@inertiajs/vue3'
import { useToast } from 'vuestic-ui'
import axios from 'axios'

export default {
  layout: (h, page) => h(AppLayout, () => h(SupportLayout, () => page)),
  props: {
    integration: Object,
    driver: Object,
    choices: Object,
    revealed: Object,
  },
  data () {
    const integration = this.integration
    const defaults = {}
    for (const field of this.driver.schema) {
      defaults[field.key] = field.type === 'secret' ? '' : (field.default ?? '')
    }

    return {
      form: useForm({
        driver: this.driver.key,
        name: integration?.name ?? this.driver.label,
        enabled: true,
        config: { ...defaults, ...(integration?.config ?? {}) },
        events: integration?.events ?? [...this.driver.events],
        filters: integration?.filters ?? { types: [], priorities: [], categories: [] },
        options: {
          auto_create: false,
          sync_state: true,
          sync_time: true,
          include_requester: false,
          allow_internal: false,
          inbound_comments: true,
          inbound_resolve: false,
          ...(integration?.options ?? {}),
        },
      }),
      testing: false,
      testResult: null,
      showDelete: false,
      toast: useToast(),
    }
  },
  computed: {
    timeLabel () {
      return this.driver.capabilities.includes('time_tracking')
        ? this.$t('tickets.integrations.syncTimeNative')
        : this.$t('tickets.integrations.syncTimeComment')
    },
  },
  methods: {
    save () {
      if (this.integration) {
        this.form.put(`/admin/support/integrations/${this.integration.id}`, { preserveScroll: true })
      } else {
        this.form.post('/admin/support/integrations')
      }
    },
    async test () {
      this.testing = true
      this.testResult = null
      try {
        const { data } = await axios.post(`/admin/support/integrations/${this.integration.id}/test`)
        this.testResult = data
      } catch {
        this.testResult = { ok: false, message: this.$t('tickets.integrations.testFailed') }
      } finally {
        this.testing = false
      }
    },
    toggleEnabled () {
      router.put(`/admin/support/integrations/${this.integration.id}/enabled`, { enabled: !this.integration.enabled }, { preserveScroll: true })
    },
    rotate () {
      router.post(`/admin/support/integrations/${this.integration.id}/secret/rotate`, {}, { preserveScroll: true })
    },
    async reveal () {
      try {
        const { data } = await axios.post(`/admin/support/integrations/${this.integration.id}/secret/reveal`)
        const secrets = Object.values(data).filter(value => !!value)
        this.toast.init({ message: secrets.join('  ·  '), color: 'info', duration: 20000 })
      } catch {
        this.toast.init({ message: this.$t('tickets.integrations.testFailed'), color: 'danger' })
      }
    },
    copy (value) {
      try {
        navigator.clipboard.writeText(value)
      } catch {
        // Copying is a convenience; the secret is on screen
      }
    },
    destroy () {
      router.delete(`/admin/support/integrations/${this.integration.id}`)
    },
  },
}
</script>
<style lang="scss">
  .integration-secret {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 0.5rem;
    margin-top: 0.5rem;
    overflow-wrap: anywhere;

    code {
      min-width: 0;
      overflow-wrap: anywhere;
    }
  }

  .d-block {
    display: block;
  }

  .integration-edit__alerts {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  // Saving belongs to the sections above it; Manage acts on its own
  .integration-edit__save {
    padding-top: 0.5rem;

    &--divided {
      padding-bottom: 1.25rem;
      border-bottom: 1px solid var(--va-background-border);
    }
  }

</style>
