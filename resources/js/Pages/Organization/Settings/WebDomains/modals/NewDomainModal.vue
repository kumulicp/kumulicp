<script setup lang="ts">
import { Link } from '@inertiajs/vue3'

</script>
<template>
  <va-modal
    v-model="show"
    :title="$t('organization.webDomains.newDomain')"
    hide-default-actions
    >
    <template #default>
      <p class="data-table__muted mt-0 mb-4">{{ $t('organization.webDomains.chooseManage') }}</p>
      <div class="domain-choices">
        <Link id="register" href="/settings/domains/availability" class="domain-choice">
          <span class="domain-choice__icon"><va-icon name="travel_explore" size="1.5rem" /></span>
          <span class="domain-choice__text">
            <span class="domain-choice__title">{{ $t('organization.webDomains.registerDomain') }}</span>
            <span class="domain-choice__description">{{ $t('organization.webDomains.registerDomainDesc') }}</span>
          </span>
          <va-icon name="chevron_right" class="domain-choice__arrow" />
        </Link>
        <Link id="transfer" href="/settings/domains/transfer" class="domain-choice">
          <span class="domain-choice__icon"><va-icon name="move_down" size="1.5rem" /></span>
          <span class="domain-choice__text">
            <span class="domain-choice__title">{{ $t('organization.webDomains.transferDomain') }}</span>
            <span class="domain-choice__description">{{ $t('organization.webDomains.transferDomainDesc') }}</span>
          </span>
          <va-icon name="chevron_right" class="domain-choice__arrow" />
        </Link>
        <Link id="connect" href="/settings/domains/connect" class="domain-choice">
          <span class="domain-choice__icon"><va-icon name="link" size="1.5rem" /></span>
          <span class="domain-choice__text">
            <span class="domain-choice__title">{{ $t('organization.webDomains.connectExisting') }}</span>
            <span class="domain-choice__description">{{ $t('organization.webDomains.connectExistingDesc') }}</span>
          </span>
          <va-icon name="chevron_right" class="domain-choice__arrow" />
        </Link>
      </div>
    </template>
    <template #footer>
      <va-button
        color="textInverted"
        @click="show = !show"
        >
        {{ $t('common.cancel') }}
      </va-button>
    </template>
  </va-modal>
</template>
<script lang="ts">
export default {
  props: {
    showModal: Boolean
  },
  emits: ['update:showModal'],
  computed: {
    show: {
      get () {
        return this.showModal
      },
      set (value) {
        this.$emit('update:showModal', value)
      }
    }
  }
}
</script>

<style lang="scss">
  .domain-choices {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .domain-choice {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 1rem;
    color: inherit;
    border: 1px solid var(--va-background-border);
    border-radius: 0.75rem;
    transition: border-color 0.15s, background-color 0.15s;

    &:hover {
      color: inherit;
      border-color: var(--va-primary);
      background: var(--va-background-element);
    }

    &__icon {
      display: flex;
      flex: 0 0 auto;
      align-items: center;
      justify-content: center;
      width: 2.75rem;
      height: 2.75rem;
      color: var(--va-primary);
      background: var(--va-background-element);
      border-radius: 0.75rem;
    }

    &__text {
      display: flex;
      flex: 1 1 auto;
      flex-direction: column;
      gap: 0.25rem;
      min-width: 0;
    }

    &__title {
      font-weight: 700;
    }

    &__description {
      font-size: 0.875rem;
      color: var(--va-text-secondary);
    }

    &__arrow {
      flex: 0 0 auto;
      color: var(--va-text-secondary);
    }
  }
</style>
