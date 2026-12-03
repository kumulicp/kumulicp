<script setup lang="ts">
/*
 * The top of a settings card: a picture of what is being edited, its name, and buttons on the right.
 * Put it first inside a <va-card>, before the <va-card-content>.
 *
 *   <settings-header :title="org.name" :subtitle="$t('settings.settings')" icon="business">
 *     <template #actions><va-button ... /></template>
 *   </settings-header>
 *
 * Give `image` for a logo (it falls back to the generic one when missing) or `icon` for a Material
 * icon. The #badge slot sits on the picture's corner, for a status icon. The #subtitle slot takes the
 * place of `subtitle` for more than text (status chips).
 */
defineProps({
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: '',
  },
  icon: {
    type: String,
    default: '',
  },
  image: {
    type: String,
    default: '',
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
  <div class="settings-header">
    <div class="settings-header__identity">
      <div v-if="image || icon" class="settings-header__media" :class="{ 'settings-header__media--icon': !image }">
        <img v-if="image" :src="image" :alt="title" @error="showFallback" />
        <va-icon v-else :name="icon" size="1.75rem" />
        <div v-if="$slots.badge" class="settings-header__badge">
          <slot name="badge"></slot>
        </div>
      </div>
      <div class="min-w-0">
        <h1 class="settings-header__title">{{ title }}</h1>
        <div v-if="subtitle || $slots.subtitle" class="settings-header__subtitle">
          <slot name="subtitle">{{ subtitle }}</slot>
        </div>
      </div>
    </div>
    <div v-if="$slots.actions" class="settings-header__actions">
      <slot name="actions"></slot>
    </div>
  </div>
</template>

<style lang="scss">
  .settings-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 1.5rem;
    border-bottom: 1px solid var(--va-background-border);

    &__identity {
      display: flex;
      align-items: center;
      gap: 1rem;
      min-width: 0;
    }

    &__media {
      position: relative;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      width: 3.5rem;
      height: 3.5rem;
      padding: 0.5rem;
      border-radius: 0.75rem;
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
    }

    &__badge {
      position: absolute;
      right: -0.375rem;
      bottom: -0.375rem;
      display: flex;
      padding: 2px;
      border-radius: 50%;
      background: var(--va-background-secondary);
    }

    &__title {
      margin: 0;
      overflow-wrap: anywhere;
      font-size: 1.5rem;
      font-weight: 700;
      line-height: 1.2;
      color: var(--va-text-primary);
    }

    &__subtitle {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.375rem 0.5rem;
      margin-top: 0.125rem;
      color: var(--va-text-secondary);
    }

    &__actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.5rem;
    }
  }
</style>
