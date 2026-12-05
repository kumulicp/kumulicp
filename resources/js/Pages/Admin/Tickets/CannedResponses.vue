<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import SupportLayout from './SupportLayout.vue'
import TicketEditor from '@/components/tickets/TicketEditor.vue'
</script>
<template>
  <Head>
    <title>{{ $t('tickets.canned.title') }} - Control Panel</title>
  </Head>

  <div class="list-toolbar">
    <div class="canned-intro">
      <p class="t-muted">{{ $t('tickets.canned.intro') }}</p>
      <p class="t-chips">
        <code v-for="variable in variables" :key="variable" class="canned-variable">&#123;&#123;{{ variable }}&#125;&#125;</code>
      </p>
    </div>
    <div class="list-toolbar__actions">
      <va-button id="newCanned" icon="add" @click="openNew">{{ $t('tickets.canned.new') }}</va-button>
    </div>
  </div>

  <div v-if="!responses.length" class="data-table-empty">
    <va-icon name="quickreply" size="2rem" />
    <p>{{ $t('tickets.canned.none') }}</p>
  </div>
  <div v-else class="canned-list">
    <article v-for="response in responses" :key="response.id" class="canned-item">
      <div class="canned-item__head">
        <strong class="canned-item__title">{{ response.title }}</strong>
        <va-chip size="small" :color="response.scope === 'shared' ? 'primary' : 'info'">{{ $t(`tickets.canned.scopes.${response.scope}`) }}</va-chip>
      </div>
      <div class="canned-preview" v-html="response.body_html"></div>
      <div v-if="response.can_change" class="t-actions">
        <va-button size="small" preset="secondary" border-color="primary" icon="edit" @click="openEdit(response)">{{ $t('common.edit') }}</va-button>
        <va-button size="small" preset="plain" color="danger" @click="confirmDelete(response)">{{ $t('common.delete') }}</va-button>
      </div>
    </article>
  </div>

  <va-modal v-model="showForm" hide-default-actions no-padding size="large" mobile-fullscreen>
    <template #content>
      <va-card-title>{{ editing ? $t('tickets.canned.edit') : $t('tickets.canned.new') }}</va-card-title>
      <form @submit.prevent="save">
        <va-card-content class="t-stack">
          <va-input v-model="form.title" :label="$t('tickets.canned.titleLabel')" maxlength="120" :error="!!form.errors.title" :error-messages="form.errors.title" />
          <va-select v-model="form.scope" :label="$t('tickets.canned.scope')" :options="scopeOptions" value-by="value" text-by="text" />
          <TicketEditor v-if="showForm" v-model="form.body" :images="false" :error="form.errors.body" />
        </va-card-content>
        <va-card-actions align="right">
          <va-button color="textInverted" @click="showForm = false">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="form.processing">{{ $t('common.save') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal v-model="showDelete" size="small" hide-default-actions :title="$t('tickets.canned.deleteTitle')">
    <template #footer="{ cancel }">
      <va-button color="backgroundSecondary" @click="cancel">{{ $t('common.cancel') }}</va-button>
      <va-button color="danger" @click="destroy">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>
<script>
import { router, useForm } from '@inertiajs/vue3'

export default {
  layout: (h, page) => h(AppLayout, () => h(SupportLayout, () => page)),
  props: {
    responses: Array,
    variables: Array,
  },
  data () {
    return {
      showForm: false,
      showDelete: false,
      editing: null,
      deleting: null,
      form: useForm({ title: '', body: '', scope: 'shared' }),
    }
  },
  computed: {
    scopeOptions () {
      return ['shared', 'personal'].map(value => ({ value, text: this.$t(`tickets.canned.scopes.${value}`) }))
    },
  },
  methods: {
    openNew () {
      this.editing = null
      this.form.reset()
      this.form.clearErrors()
      this.showForm = true
    },
    openEdit (response) {
      this.editing = response
      this.form.title = response.title
      this.form.body = response.body_html
      this.form.scope = response.scope
      this.form.clearErrors()
      this.showForm = true
    },
    save () {
      const options = { preserveScroll: true, onSuccess: () => { this.showForm = false } }
      if (this.editing) {
        this.form.put(`/admin/support/canned/${this.editing.id}`, options)
      } else {
        this.form.post('/admin/support/canned', options)
      }
    },
    confirmDelete (response) {
      this.deleting = response
      this.showDelete = true
    },
    destroy () {
      router.delete(`/admin/support/canned/${this.deleting.id}`, { preserveScroll: true, onSuccess: () => { this.showDelete = false } })
    },
  },
}
</script>
<style lang="scss">
  .canned-variable {
    display: inline-block;
    margin: 0 0.4em 0.3em 0;
    padding: 0 0.4em;
    background: var(--va-background-secondary);
    border-radius: 3px;
    font-size: 0.85em;
  }

  .canned-intro {
    flex: 1 1 24rem;
    min-width: 0;

    .t-muted {
      margin-bottom: 0.5rem;
    }
  }

  // Wide enough to read a reply, side by side when there is room
  .canned-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr));
    gap: 1rem;
  }

  .canned-item {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    min-width: 0;
    padding: 1rem 1.25rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;

    // The scope chip drops under a long title instead of squeezing it
    &__head {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem 0.75rem;

      .va-chip {
        white-space: nowrap;
      }
    }

    &__title {
      min-width: 0;
      overflow-wrap: anywhere;
    }

    .t-actions {
      margin-top: auto;
    }
  }

  .canned-preview {
    max-height: 10em;
    overflow: auto;
    color: var(--va-text-secondary);
  }
</style>
