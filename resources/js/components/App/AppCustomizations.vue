<script setup lang="ts">
/*
 * The optional features of an app that are chosen when it is activated or its plan is changed, one
 * switch each, with the price of the ones that cost extra. Goes in a <settings-section>.
 *
 *   <app-customizations
 *     :customizations="customizations"
 *     :customizations_form="form.customizations"
 *     @update:customizations="form.customizations = $event"
 *   />
 */
import SettingsToggle from '@/components/SettingsToggle.vue'

const props = defineProps({
  customizations: {
    type: Object,
    required: true,
  },
  customizations_form: {
    type: Object,
    required: true,
  },
})

const emit = defineEmits(['update:customizations'])

function update(name: string, value: boolean) {
  emit('update:customizations', { ...props.customizations_form, [name]: value })
}
</script>

<template>
  <div class="app-customizations">
    <settings-toggle
      v-for="customization in customizations"
      :id="customization.name"
      :key="customization.name"
      :model-value="!!customizations_form[customization.name]"
      :label="customization.label"
      :description="customization.description"
      @update:model-value="update(customization.name, $event)"
    >
      <template v-if="customization.price" #badge>
        <va-chip size="small" color="primary" outline>+{{ customization.price }}</va-chip>
      </template>
    </settings-toggle>
  </div>
</template>

<style lang="scss">
  .app-customizations {
    display: grid;
    gap: 0.75rem;
  }
</style>
