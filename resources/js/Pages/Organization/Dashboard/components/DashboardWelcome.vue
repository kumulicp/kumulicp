<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'

// The welcome page the admin wrote, shown until the organization has read it
defineProps<{
  content: string
}>()

const dismissing = ref(false)

function dismiss () {
  router.post('/welcome/dismiss', {}, {
    preserveScroll: true,
    onStart: () => { dismissing.value = true },
    onFinish: () => { dismissing.value = false }
  })
}
</script>

<template>
  <va-card id="welcome" class="welcome">
    <va-card-content>
      <div class="welcome__content" v-html="content"></div>
      <div class="welcome__actions">
        <va-button id="dismissWelcome" :loading="dismissing" :disabled="dismissing" @click="dismiss">{{ $t('organization.dashboard.welcomeGotIt') }}</va-button>
      </div>
    </va-card-content>
  </va-card>
</template>

<style lang="scss">
  #welcome ol,
  #welcome li,
  #welcome ul {
    all: revert
  }

  .welcome__actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 1rem;
  }
</style>
