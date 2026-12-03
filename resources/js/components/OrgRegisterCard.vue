<script setup lang="ts">
import { computed } from 'vue'
import VuesticLogo from './VuesticLogo.vue'

const props = defineProps({
  // Material icon that says at a glance what the page is about
  icon: {
    type: String,
    required: true,
  },
  // A theme colour: primary, success, warning, danger, secondary
  color: {
    type: String,
    default: 'primary',
  },
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: '',
  },
})

const tone = computed(() => `var(--va-${props.color})`)
</script>

<template>
  <div class="org-register">
    <div class="org-register__brand">
      <vuestic-logo />
    </div>

    <va-card class="org-register__card">
      <div class="org-register__header">
        <div class="org-register__badge">
          <va-icon :name="icon" size="2rem" />
        </div>
        <h1 class="org-register__title">{{ title }}</h1>
        <p v-if="subtitle" class="org-register__subtitle">{{ subtitle }}</p>
      </div>

      <div class="org-register__body">
        <slot></slot>
      </div>
    </va-card>
  </div>
</template>

<style lang="scss">
  .org-register {
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 2rem 1rem;
    background:
      radial-gradient(circle at top, color-mix(in srgb, var(--va-primary) 10%, transparent), transparent 60%),
      var(--va-background-primary);

    &__brand {
      margin-bottom: 1.5rem;
    }

    &__card {
      width: 100%;
      max-width: 480px;
      padding: 2.5rem 2rem 2rem;
      border-radius: 1rem !important;
    }

    &__header {
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
      margin-bottom: 1.75rem;
    }

    &__badge {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 4rem;
      height: 4rem;
      margin-bottom: 1.25rem;
      border-radius: 50%;
      color: v-bind(tone);
      background: color-mix(in srgb, v-bind(tone) 12%, transparent);
      box-shadow: 0 0 0 8px color-mix(in srgb, v-bind(tone) 5%, transparent);
    }

    &__title {
      margin: 0;
      font-size: 1.5rem;
      font-weight: 700;
      line-height: 1.25;
      color: var(--va-text-primary);
    }

    &__subtitle {
      margin: 0.5rem 0 0;
      color: var(--va-text-secondary);
      line-height: 1.5;
    }

    &__body {
      line-height: 1.5;
    }

    &__muted {
      color: var(--va-text-secondary);
      text-align: center;
    }
  }
</style>
