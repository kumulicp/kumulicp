<script setup lang="ts">
/*
 * A list of organizations to choose one from, as radio cards. In a <va-modal>, for the organization an app
 * is activated for and for the filter that narrows every page.
 *
 *   <organization-picker v-model="organization" :options="[{ id: 1, name: 'Acme' }, { id: 2, name: 'Acme West', disabled: true, note: 'Billed separately' }]" />
 *
 * An option that is `disabled` can't be picked, and its `note` says why, in red. The `note` of one that can be
 * picked is only a label, in muted text.
 */
defineProps({
  options: {
    type: Array as () => Array<{ id: number | string, name: string, disabled?: boolean, note?: string | null }>,
    required: true,
  },
  id: {
    type: String,
    default: 'availableOrganizations',
  },
})

const selected = defineModel<number | string | null>({ default: null })
</script>

<template>
  <div class="org-list" :id="id" role="radiogroup">
    <label
      v-for="option in options"
      :key="option.id"
      class="org-option"
      :class="{
        'org-option--selected': selected === option.id,
        'org-option--disabled': option.disabled
      }"
      :title="option.note || undefined"
    >
      <input
        v-model="selected"
        type="radio"
        name="organization"
        class="org-option__radio"
        :value="option.id"
        :disabled="option.disabled"
      />
      <span class="org-option__body">
        <span class="org-option__name">{{ option.name }}</span>
        <span v-if="option.note" :class="option.disabled ? 'org-option__reason' : 'org-option__note'">
          <va-icon v-if="option.disabled" name="info" size="small" />
          {{ option.note }}
        </span>
      </span>
    </label>
  </div>
</template>

<style lang="scss">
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

  .org-option__reason,
  .org-option__note {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.8125rem;
  }

  .org-option__reason {
    color: var(--va-danger);
  }

  .org-option__note {
    color: var(--va-text-secondary);
  }
</style>
