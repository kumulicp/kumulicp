<script setup>
import { Link } from '@inertiajs/vue3'
import SettingsSection from '@/components/SettingsSection.vue'

</script>

<template>
  <va-card>
    <va-card-content>
      <settings-section icon="folder_shared" :title="$t('organization.dashboard.nextcloudFolders')" stacked>
        <va-scroll-container class="data-table-box" horizontal>
          <table class="data-table data-table--fit data-table--hoverable">
            <thead>
              <tr>
                <th>{{ $t('organization.dashboard.group') }}</th>
                <th class="data-table__number">{{ $t('organization.dashboard.storage') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="folder in folders" :key="folder.groupId">
                <td><Link :href="'/groups/'+folder.label" class="data-table__name">{{ folder.label }}</Link></td>
                <td class="data-table__number">{{ folder.size }} / {{ folder.quota }}</td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>
    </va-card-content>
  </va-card>
</template>

<script>
export default {
  props: {
    folders: Object
  }
}
</script>
