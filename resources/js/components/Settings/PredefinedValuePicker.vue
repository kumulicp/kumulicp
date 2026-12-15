<template>
  <va-dropdown placement="bottom-end" :close-on-content-click="true">
    <template #anchor>
      <va-button
        size="small"
        preset="secondary"
        border-color="primary"
        class="predefined-picker__button"
        :title="$t('admin.plans.predefinedValues')"
        :aria-label="$t('admin.plans.predefinedValues')"
      >{ }</va-button>
    </template>

    <va-dropdown-content class="predefined-picker__content">
      <div class="va-text-secondary predefined-picker__intro">{{ $t('admin.plans.predefinedIntro') }}</div>
      <va-list class="predefined-picker__list">
        <va-list-item
          v-for="token in tokens"
          :key="token.token"
          clickable
          class="predefined-picker__item"
          :data-token="token.token"
          @click="emit('pick', token.token)"
        >
          <va-list-item-section>
            <va-list-item-label>
              <code class="predefined-picker__token">{{ '{' + token.token + '}' }}</code>
              <span class="predefined-picker__label">{{ token.label }}</span>
            </va-list-item-label>
            <va-list-item-label caption>
              {{ token.description }} {{ $t('admin.plans.predefinedExample', { value: token.example }) }}
            </va-list-item-label>
          </va-list-item-section>
        </va-list-item>
      </va-list>
    </va-dropdown-content>
  </va-dropdown>
</template>

<script setup>
// The button beside a text setting that lists the predefined values a plan can ask each app to fill in for itself
// ({url}, {domain}, ...). It only says which was chosen: where it goes in the text is the input's to decide.
defineProps({
  tokens: { type: Array, required: true }
})

const emit = defineEmits(['pick'])
</script>

<style scoped>
.predefined-picker__button {
  flex: 0 0 auto;
  white-space: nowrap;
}

.predefined-picker__content {
  max-width: 24rem;
  max-height: 20rem;
  overflow-y: auto;
}

.predefined-picker__intro {
  margin-bottom: 0.5rem;
  font-size: 0.8125rem;
}

.predefined-picker__item {
  cursor: pointer;
  border-radius: 0.375rem;
  transition: background-color 0.15s ease;
}

.predefined-picker__item:hover,
.predefined-picker__item:focus-visible {
  background: var(--va-background-element);
}

.predefined-picker__item:active {
  background: var(--va-background-border);
}

.predefined-picker__token {
  padding: 0.0625rem 0.25rem;
  border-radius: 0.25rem;
  transition: background-color 0.15s ease, color 0.15s ease;
}

.predefined-picker__item:hover .predefined-picker__token,
.predefined-picker__item:focus-visible .predefined-picker__token {
  color: var(--va-on-primary);
  background: var(--va-primary);
}

.predefined-picker__label {
  margin-left: 0.5rem;
}
</style>
