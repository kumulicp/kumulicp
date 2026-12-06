<script setup lang="ts">
import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import SettingsSection from '@/components/SettingsSection.vue'

interface PendingRegistration {
  id: number
  name: string
  email: string
  username: string
  submitted_at: string
  approve_url: string
  reject_url: string
}

defineProps<{
  registrations: PendingRegistration[]
}>()

const page = usePage()
const error = computed(() => (page.props.errors as Record<string, string> | undefined)?.approval)

// The registration being answered, so its buttons wait and it cannot be answered twice
const answering = ref<number | null>(null)

function answer(registration: PendingRegistration, url: string) {
  answering.value = registration.id
  router.post(url, {}, {
    preserveScroll: true,
    onFinish: () => { answering.value = null },
  })
}
</script>
<template>
  <va-card>
    <va-card-content>
      <settings-section
        icon="how_to_reg"
        :title="$t('organization.dashboard.pendingRegistrations')"
        :description="$t('organization.dashboard.pendingRegistrationsDescription')"
        stacked
      >
        <va-alert v-if="error" color="danger" class="mb-3" data-test="approval-error">{{ error }}</va-alert>
        <ul class="pending-registrations">
          <li v-for="registration in registrations" :key="registration.id" class="pending-registrations__item">
            <div class="pending-registrations__who">
              <strong>{{ registration.name }}</strong>
              <span class="pending-registrations__detail">{{ registration.email }} · {{ registration.username }}</span>
              <span class="pending-registrations__detail">{{ $t('organization.dashboard.pendingRegistrationsAsked', { when: registration.submitted_at }) }}</span>
            </div>
            <div class="pending-registrations__actions">
              <va-button
                size="small"
                preset="secondary"
                color="danger"
                :disabled="answering === registration.id"
                @click="answer(registration, registration.reject_url)"
              >{{ $t('organization.dashboard.reject') }}</va-button>
              <va-button
                size="small"
                :loading="answering === registration.id"
                :disabled="answering === registration.id"
                @click="answer(registration, registration.approve_url)"
              >{{ $t('organization.dashboard.approve') }}</va-button>
            </div>
          </li>
        </ul>
      </settings-section>
    </va-card-content>
  </va-card>
</template>

<style lang="scss">
  .pending-registrations {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;

    &__item {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      padding: 0.75rem 1rem;
      background-color: var(--va-background-element);
      border-radius: 0.75rem;
    }

    &__who {
      display: flex;
      flex-direction: column;
      min-width: 0;
    }

    &__detail {
      color: var(--va-secondary);
      font-size: 0.875rem;
      overflow-wrap: anywhere;
    }

    &__actions {
      display: flex;
      gap: 0.5rem;
    }
  }
</style>
