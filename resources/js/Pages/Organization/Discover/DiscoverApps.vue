<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import { Link } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'
import EntityTile from '@/components/EntityTile.vue'

</script>

<template>
  <Head>
    <title>{{ $t('organization.discover.discoverApps') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="$t('organization.discover.appDiscovery')" icon="explore" />
    <va-card-content>
      <div v-if="!apps.length" class="data-table-empty">
        <va-icon name="apps" size="2rem" />
        <div>{{ $t('organization.discover.noApps') }}</div>
      </div>
      <div v-else class="app-catalog">
        <article v-for="(app, index) in apps" :key="index" class="app-catalog__item">
          <div class="app-catalog__head">
            <entity-tile :image="'/images/'+app.slug+'.png'" :name="app.name" size="3.5rem" />
            <div class="app-catalog__title">
              <h2 class="app-catalog__name">{{ app.name }}</h2>
              <span v-if="app.category" class="app-catalog__category">{{ app.category }}</span>
            </div>
          </div>
          <va-chip
            v-if="app.readiness && app.readiness.status !== 'ready'"
            :id="'readiness-'+app.slug"
            class="app-catalog__readiness"
            size="small"
            :color="app.readiness.status === 'blocked' ? 'danger' : 'warning'"
          >
            <template v-if="app.readiness.status === 'blocked'">
              {{ $t('organization.discover.readiness.needsSetup') }} · {{ $t('organization.discover.readiness.issueCount', { count: app.readiness.issues }) }}
            </template>
            <template v-else>{{ $t('organization.discover.readiness.reviewSettings') }}</template>
          </va-chip>
          <p class="app-catalog__description">{{ app.description }}</p>
          <div class="app-catalog__foot">
            <span class="app-catalog__count" :class="{ 'app-catalog__count--active': app.count > 0 }">
              <va-icon :name="app.count > 0 ? 'check_circle' : 'radio_button_unchecked'" size="1rem" />
              {{ app.count }} <template v-if="app.count === 1">{{ $t('organization.discover.instance') }}</template><template v-else>{{ $t('organization.discover.instances') }}</template> {{ $t('organization.discover.activated') }}
            </span>
            <Link :id="'view-'+app.slug" :href="'/discover/'+app.slug">
              <va-button size="small" icon-right="arrow_forward">{{ $t('common.view') }}</va-button>
            </Link>
          </div>
        </article>
      </div>
    </va-card-content>
  </va-card>
</template>

<script>
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    apps: Object,
    can: Object
  }
}
</script>

<style lang="scss">
  .app-catalog {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(18rem, 1fr));
    gap: 1rem;

    &__item {
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      padding: 1.25rem;
      border: 1px solid var(--va-background-border);
      border-radius: 0.75rem;
      transition: border-color 0.15s;

      &:hover {
        border-color: var(--va-primary);
      }
    }

    &__head {
      display: flex;
      align-items: center;
      gap: 0.875rem;
    }

    &__title {
      display: flex;
      flex-direction: column;
      min-width: 0;
    }

    &__name {
      margin: 0;
      font-size: 1.0625rem;
      font-weight: 700;
    }

    &__category {
      font-size: 0.8rem;
      color: var(--va-text-secondary);
    }

    &__readiness {
      align-self: flex-start;
    }

    &__description {
      flex: 1 1 auto;
      margin: 0;
      font-size: 0.9rem;
      color: var(--va-text-secondary);
      display: -webkit-box;
      -webkit-line-clamp: 4;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    &__foot {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      padding-top: 0.75rem;
      border-top: 1px solid var(--va-background-border);
    }

    &__count {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      font-size: 0.8rem;
      color: var(--va-text-secondary);

      &--active .va-icon {
        color: var(--va-success);
      }
    }
  }
</style>
