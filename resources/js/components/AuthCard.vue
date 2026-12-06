<script setup lang="ts">
import { computed } from 'vue'
import VuesticLogo from './VuesticLogo.vue'

// The card every signed-out page sits in: sign in, sign up, passwords,
// email verification, self-registration, first-run setup and error pages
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
  // A wider card for long forms and lists
  wide: {
    type: Boolean,
    default: false,
  },
})

const tone = computed(() => `var(--va-${props.color})`)
</script>

<template>
  <div class="auth-card">
    <div class="auth-card__brand">
      <vuestic-logo />
    </div>

    <va-card class="auth-card__card" :class="{ 'auth-card__card--wide': wide }">
      <div class="auth-card__header">
        <div class="auth-card__badge">
          <va-icon :name="icon" size="2rem" />
        </div>
        <h1 class="auth-card__title">{{ title }}</h1>
        <p v-if="subtitle" class="auth-card__subtitle">{{ subtitle }}</p>
      </div>

      <div class="auth-card__body">
        <slot></slot>
      </div>

      <div v-if="$slots.footer" class="auth-card__footer">
        <slot name="footer"></slot>
      </div>
    </va-card>
  </div>
</template>

<style lang="scss">
  .auth-card {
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

      &--wide {
        max-width: 600px;
      }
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

    // A small heading that splits a long form into parts
    &__section {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      margin: 1.5rem 0 1rem;
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: var(--va-text-secondary);

      &:first-child {
        margin-top: 0;
      }

      &::after {
        content: '';
        flex: 1;
        height: 1px;
        background: var(--va-background-border);
      }
    }

    // A row of controls, e.g. "keep me logged in" and "forgot password"
    &__options {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;

      &--start {
        flex-wrap: nowrap;
        justify-content: flex-start;
      }
    }

    // Buttons stacked one above another
    &__stack {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }

    // A row between two options, e.g. "or" above single sign-on buttons
    &__divider {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      margin: 1.5rem 0 1rem;
      font-size: 0.875rem;
      color: var(--va-text-secondary);

      &::before,
      &::after {
        content: '';
        flex: 1;
        height: 1px;
        background: var(--va-background-border);
      }
    }

    // A bordered list of rows, e.g. apps or system checks
    &__list {
      margin: 0;
      padding: 0;
      list-style: none;
      border: 1px solid var(--va-background-border);
      border-radius: 0.75rem;
      overflow: hidden;
    }

    &__row {
      display: flex;
      align-items: center;
      gap: 0.875rem;
      padding: 0.75rem 1rem;

      & + & {
        border-top: 1px solid var(--va-background-border);
      }
    }

    &__row-icon {
      flex: none;
      width: 2.5rem;
      height: 2.5rem;
      border-radius: 0.5rem;
      object-fit: contain;
    }

    &__row-text {
      flex: 1;
      min-width: 0;
    }

    &__row-title {
      font-weight: 600;
      color: var(--va-text-primary);
      overflow-wrap: anywhere;
    }

    &__row-sub {
      font-size: 0.875rem;
      color: var(--va-text-secondary);
    }

    &__footer {
      margin-top: 1.5rem;
      padding-top: 1.25rem;
      border-top: 1px solid var(--va-background-border);
      text-align: center;
      color: var(--va-text-secondary);
    }
  }
</style>
