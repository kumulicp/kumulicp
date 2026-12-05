<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import SettingsSection from '@/components/SettingsSection.vue'

</script>
<template>
  <va-card>
    <va-card-content>
      <settings-section icon="campaign" :title="$t('admin.announcement.title')" stacked>
        <div v-if="!announcements || !Object.keys(announcements).length" class="data-table-empty">
          <va-icon name="campaign" size="2rem" />
          <div>{{ $t('organization.dashboard.noAnnouncements') }}</div>
        </div>
        <va-accordion v-else v-model="basicAccordionValue" class="dashboard-announcements">
          <va-collapse
            v-for="(announcement, index) in announcements"
            :key="index"
            class="dashboard-announcements__item"
            :header="announcement.title"
          >
            <div class="dashboard-announcements__body">
              <div class="dashboard-announcements__content" v-html="announcement.content"></div>
              <div class="dashboard-announcements__foot">
                <div class="data-table__chips">
                  <va-chip v-for="(app, appIndex) in announcement.apps" :key="appIndex" size="small" outline>{{ app }}</va-chip>
                </div>
                <Link :href="announcement.link">{{ $t('cards.link.readFullAnnouncement') }}</Link>
              </div>
            </div>
          </va-collapse>
        </va-accordion>
      </settings-section>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  props: {
    announcements: Object
  },
  data () {
    return {
      basicAccordionValue: [true, false]
    }
  }
}
</script>

<style lang="scss">
  .dashboard-announcements {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;

    &__item {
      width: 100%;
      background-color: var(--va-background-element);
      border-radius: 0.75rem;
    }

    &__body {
      padding: 0 1rem 1rem;
    }

    &__content {
      overflow-x: auto;
      margin-bottom: 0.75rem;
    }

    &__foot {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
    }
  }
</style>
