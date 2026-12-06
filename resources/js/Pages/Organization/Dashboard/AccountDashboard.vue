<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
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
    <DashboardTrialInfo v-if="trial_plan" />
    <DashboardGettingStarted v-if="getting_started" :steps="getting_started" />
    <DashboardInfoBlock :blocks="info_blocks" />
    <DashboardPendingRegistrations v-if="pending_registrations?.length" :registrations="pending_registrations" />
    <div class="dashboard__grid">
      <DashboardFoldersOverview v-if="nextcloud_folders" :folders="nextcloud_folders" />
      <DashboardAnnouncements v-if="!$page.props.tenancy.single" :class="{ 'dashboard__wide': !nextcloud_folders }" :announcements="announcements" />
    </div>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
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
  }
</style>
