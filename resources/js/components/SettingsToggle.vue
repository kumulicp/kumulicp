<script setup lang="ts">
/*
 * A switch with its label and what it does, in a panel that is tinted while it is on. For a setting
 * that is turned on or off inside a <settings-section>.
 *
 *   <settings-toggle
 *     id="self_registration_enabled"
 *     v-model="form.self_registration_enabled"
 *     :label="..."
 *     :description="..."
 *     :error-messages="$page.props.errors.self_registration_enabled"
 *   />
 *
 * The id goes on the switch, so tests can click it the same as a bare <va-switch>. The #badge slot sits
 * beside the label, for a chip (Beta).
 */
defineOptions({ inheritAttrs: false })

defineProps({
  label: {
    type: String,
    required: true,
  },
  description: {
    type: String,
    default: '',
  },
  errorMessages: {
    type: [String, Array],
    default: '',
  },
})

const enabled = defineModel<boolean>({ default: false })
</script>

<template>
  <div class="settings-toggle" :class="{ 'settings-toggle--on': enabled }">
    <div class="min-w-0">
      <div class="settings-toggle__label">
        {{ label }}
        <slot name="badge"></slot>
      </div>
      <div v-if="description || $slots.description" class="settings-toggle__description">
        <slot name="description">{{ description }}</slot>
      </div>
    </div>
    <va-switch
      v-bind="$attrs"
      v-model="enabled"
      :error="!!errorMessages && errorMessages.length > 0"
      :error-messages="errorMessages"
    />
  </div>
</template>

<style lang="scss">
  .settings-toggle {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.5rem;
    padding: 1rem 1.25rem;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;
    transition: border-color 0.2s, background-color 0.2s;

    &--on {
      border-color: color-mix(in srgb, var(--va-primary) 40%, transparent);
      background: color-mix(in srgb, var(--va-primary) 5%, transparent);
    }

    &__label {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
      font-weight: 600;
      color: var(--va-text-primary);
    }

    &__description {
      margin-top: 0.125rem;
      font-size: 0.9rem;
      color: var(--va-text-secondary);
    }
  }
</style>
