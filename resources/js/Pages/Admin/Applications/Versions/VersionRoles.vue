<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import VersionLayout from './VersionLayout.vue'
import { useForm } from '@inertiajs/vue3'
import draggable from 'vuedraggable'

</script>
<template>
  <Head>
    <title>{{ $t('admin.versions.versionRoles') }} - Control Panel</title>
  </Head>
  <form @submit.prevent="form.post('/admin/apps/'+app.slug+'/versions/'+version.id+'/roles')">
    <p class="data-table__muted mt-0 mb-4">{{ $t('admin.versions.rolesHelp') }}</p>
    <div class="role-board">
      <div class="role-board__column">
        <h3 class="role-board__title">{{ $t('admin.versions.selectedRoles') }}</h3>
        <draggable
          v-model="select_roles"
          class="role-board__list"
          group="roles"
          item-key="name"
          @change="updateOrder"
        >
          <template #item="{ element }">
            <div :id="'selected-role-' + element.id" class="role-board__item">
              <va-icon name="drag_indicator" size="1.1rem" class="role-board__handle" />
              <span class="role-board__name">{{ element.name }}</span>
              <span class="role-board__id">#{{ element.id }}</span>
            </div>
          </template>
        </draggable>
      </div>
      <div class="role-board__column">
        <h3 class="role-board__title">{{ $t('admin.versions.availableRoles') }}</h3>
        <draggable
          v-model="available_roles"
          class="role-board__list"
          group="roles"
          item-key="name"
        >
          <template #item="{ element }">
            <div :id="'available-role-' + element.id" class="role-board__item">
              <va-icon name="drag_indicator" size="1.1rem" class="role-board__handle" />
              <span class="role-board__name">{{ element.name }}</span>
              <span class="role-board__id">#{{ element.id }}</span>
            </div>
          </template>
        </draggable>
      </div>
    </div>
    <va-button type="submit" id="updateRoles" class="mt-4" :disabled="form.processing">{{ $t('common.update') }}</va-button>
  </form>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(VersionLayout, () => page))
  },
  props: {
    version: Object,
    errors: Object,
    roles: Object,
    app: Object
  },
  data () {
    const order = {}
    for (const [key, role] of Object.entries(this.version.roles.selected || [])) {
      if (role) {
        order[key] = role.id
      }
    }

    return {
      select_roles: this.version.roles.selected,
      available_roles: this.version.roles.available,
      form: useForm({
        order
      }),
      dragging: false
    }
  },
  methods: {
    updateOrder () {
      const order = {}
      for (const [key, role] of Object.entries(this.select_roles)) {
        if (role) {
          order[key] = role.id
        }
      }
      this.form.order = order
    }
  }
}
</script>

<style lang="scss">
  .role-board {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;

    @media (min-width: 768px) {
      grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
    }

    &__title {
      margin: 0 0 0.5rem;
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      color: var(--va-text-secondary);
    }

    // A drop target even when it is empty
    &__list {
      display: flex;
      flex-direction: column;
      min-height: 4rem;
      padding: 0.25rem;
      border: 1px dashed var(--va-background-border);
      border-radius: 0.75rem;
    }

    &__item {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.5rem 0.75rem;
      border-radius: 0.5rem;
      cursor: grab;

      &:hover {
        background: var(--va-background-element);
      }
    }

    &__handle,
    &__id {
      color: var(--va-text-secondary);
    }

    &__name {
      flex: 1 1 auto;
      min-width: 0;
      overflow-wrap: anywhere;
    }

    &__id {
      font-size: 0.8rem;
    }
  }
</style>
