<script setup lang="ts">
/*
 * The small square in front of a name in a list: an app's logo, or a Material icon for things that have
 * none. A logo that is missing falls back to the generic one. The #badge slot sits on the corner, for a
 * status icon.
 *
 *   <entity-tile :image="'/images/' + app.slug + '.png'" :name="app.name" />
 *   <entity-tile icon="groups" />
 */
defineProps({
  image: {
    type: String,
    default: '',
  },
  icon: {
    type: String,
    default: '',
  },
  // For the image's alternative text
  name: {
    type: String,
    default: '',
  },
  size: {
    type: String,
    default: '2.5rem',
  },
})

const fallbackImage = '/images/generic.png'

const showFallback = (event: Event) => {
  const image = event.target as HTMLImageElement
  if (!image.src.endsWith(fallbackImage)) {
    image.src = fallbackImage
  }
}
</script>

<template>
  <div class="entity-tile" :class="{ 'entity-tile--icon': !image }" :style="{ width: size, height: size }">
    <img v-if="image" :src="image" :alt="name" @error="showFallback" />
    <va-icon v-else :name="icon" size="1.25rem" />
    <div v-if="$slots.badge" class="entity-tile__badge">
      <slot name="badge"></slot>
    </div>
  </div>
</template>

<style lang="scss">
  .entity-tile {
    position: relative;
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    padding: 0.25rem;
    border-radius: 0.5rem;
    background: var(--va-background-element);

    img {
      width: 100%;
      height: 100%;
      object-fit: contain;
    }

    &--icon {
      color: var(--va-primary);
      background: color-mix(in srgb, var(--va-primary) 12%, transparent);
    }

    &__badge {
      position: absolute;
      right: -0.375rem;
      bottom: -0.375rem;
      display: flex;
      padding: 1px;
      border-radius: 50%;
      background: var(--va-background-secondary);
      font-size: 0.75rem;
    }
  }
</style>
