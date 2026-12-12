<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import DashboardWelcome from './components/DashboardWelcome.vue'
import DashboardTrialInfo from './components/DashboardTrialInfo.vue'
import DashboardGettingStarted from './components/DashboardGettingStarted.vue'
import DashboardInfoBlock from './components/DashboardInfoBlock.vue'
import DashboardFoldersOverview from './components/DashboardFoldersOverview.vue'
import DashboardAnnouncements from './components/DashboardAnnouncements.vue'
import DashboardPendingRegistrations from './components/DashboardPendingRegistrations.vue'

</script>
<template>
  <Head>
    <title>{{ $t('organization.dashboard.title') }} - Control Panel</title>
  </Head>
  <div class="dashboard">
    <DashboardWelcome v-if="welcome_page" :content="welcome_page" />
    <DashboardTrialInfo v-if="trial_plan" />
    <DashboardGettingStarted v-if="getting_started" :steps="getting_started" />
    <DashboardInfoBlock :blocks="info_blocks" />
    <div class="dashboard__grid">
      <DashboardPendingRegistrations v-if="pending_registrations?.length" :registrations="pending_registrations" />
      <!-- With registrations waiting they take the first row beside the announcements, and the folders go below -->
      <DashboardFoldersOverview v-if="nextcloud_folders" :class="{ 'dashboard__later': pending_registrations?.length }" :folders="nextcloud_folders" />
      <DashboardAnnouncements v-if="!$page.props.tenancy.single" :class="{ 'dashboard__wide': !nextcloud_folders && !pending_registrations?.length }" :announcements="announcements" />
    </div>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    welcome_page: String,
    getting_started: Array,
    announcements: Object,
    info_blocks: Object,
    pending_registrations: Array,
    nextcloud_folders: Object,
    trial_plan: Object
  }
}
</script>

<style lang="scss">
  .dashboard {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    margin-bottom: 1rem;

    &__grid {
      display: grid;
      grid-template-columns: minmax(0, 1fr);
      gap: 1rem;
      align-items: start;

      @media (min-width: 1200px) {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }

    &__wide {
      grid-column: 1 / -1;
    }

    &__later {
      order: 1;
    }
  }
</style>
