<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import SettingsSection from '@/components/SettingsSection.vue'

interface Step {
  key: string
  done: boolean
  optional: boolean
  label: string
  hint: string
  url: string
}

defineProps<{
  steps: Step[]
}>()
</script>

<template>
  <va-card id="getting-started">
    <va-card-content>
      <settings-section icon="flag" :title="$t('organization.dashboard.gettingStarted')" :description="$t('organization.dashboard.gettingStartedIntro')" stacked>
        <ol class="getting-started">
          <li
            v-for="step in steps"
            :id="'step-' + step.key"
            :key="step.key"
            class="getting-started__step"
            :class="{ 'getting-started__step--done': step.done }"
          >
            <va-icon
              :name="step.done ? 'check_circle' : 'radio_button_unchecked'"
              :color="step.done ? 'success' : 'textSecondary'"
              class="getting-started__icon"
            />
            <div class="getting-started__text">
              <div class="getting-started__label">
                <Link v-if="!step.done" :href="step.url">{{ step.label }}</Link>
                <span v-else class="getting-started__done">{{ step.label }}</span>
                <va-chip v-if="step.optional" size="small" outline>{{ $t('organization.dashboard.optional') }}</va-chip>
              </div>
              <p v-if="!step.done" class="getting-started__hint">{{ step.hint }}</p>
            </div>
          </li>
        </ol>
      </settings-section>
    </va-card-content>
  </va-card>
</template>

<style lang="scss">
  .getting-started {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr));
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;

    &__step {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
      padding: 0.875rem 1rem;
      border: 1px solid var(--va-background-border);
      border-radius: 0.75rem;

      &--done {
        background: var(--va-background-element);
      }
    }

    &__icon {
      flex: 0 0 auto;
    }

    &__text {
      min-width: 0;
    }

    &__label {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
      font-weight: 600;
    }

    &__hint {
      margin: 0.25rem 0 0;
      font-size: 0.875rem;
      color: var(--va-text-secondary);
    }

    &__done {
      text-decoration: line-through;
      opacity: 0.7;
    }
  }
</style>
