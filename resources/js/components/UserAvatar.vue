<script setup lang="ts">
import { computed } from 'vue'

/*
 * A person's initials in a tinted circle: first and last name, or the first two letters of a single one.
 */
const props = defineProps({
  name: {
    type: String,
    default: '',
  },
  // Width and height, any CSS length
  size: {
    type: String,
    default: '2.5rem',
  },
})

const initials = computed(() => {
  const words = props.name.trim().split(/\s+/).filter(Boolean)
  if (words.length === 0) {
    return '?'
  }

  return (words.length > 1 ? words[0][0] + words[words.length - 1][0] : words[0].slice(0, 2)).toUpperCase()
})
</script>

<template>
  <div class="user-avatar" :style="{ width: size, height: size }" aria-hidden="true">{{ initials }}</div>
</template>

<style lang="scss">
  .user-avatar {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: color-mix(in srgb, var(--va-primary) 12%, transparent);
    color: var(--va-primary);
    font-size: 0.875rem;
    font-weight: 700;
  }
</style>
