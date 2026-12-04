<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import UserLayout from './UserLayout.vue'
import SettingsSection from '@/components/SettingsSection.vue'

</script>

<template>
  <Head>
    <title>{{ $t('organization.users.userProfile') }} - Control Panel</title>
  </Head>
  <div class="user-view">
    <settings-section
      icon="account_circle"
      :title="$t('organization.users.sectionAccount')"
      :description="$t('organization.users.sectionAccountDescription')"
    >
      <dl class="settings-facts">
        <dt>{{ $t('auth.username') }}</dt>
        <dd>{{ user.id }}</dd>

        <template v-if="user.org_email && user.org_email.length > 0">
          <dt>{{ $t('organization.users.loginEmail') }}</dt>
          <dd><a :href="'mailto:' + user.org_email">{{ user.org_email }}</a></dd>
        </template>

        <dt>{{ user.org_email ? $t('recoveryEmail.label') : $t('organization.users.loginRecoveryEmail') }}</dt>
        <dd>
          <a v-if="user.personal_email" :href="'mailto:'+user.personal_email">{{ user.personal_email }}</a>
          <span v-else class="va-text-secondary">—</span>
        </dd>

        <template v-if="!user.org_email">
          <dt>{{ $t('recoveryEmail.secondaryLabel') }}</dt>
          <dd id="secondaryRecovery">
            <a v-if="user.secondary_recovery" :href="'mailto:'+user.secondary_recovery">{{ user.secondary_recovery }}</a>
            <span v-else class="va-text-secondary">{{ $t('recoveryEmail.none') }}</span>
          </dd>
        </template>

        <template v-if="user.phone_number">
          <dt>{{ $t('organization.users.phoneNumber') }}</dt>
          <dd><a :href="'tel:'+user.phone_number">{{ user.phone_number }}</a></dd>
        </template>
      </dl>
    </settings-section>

    <settings-section
      v-if="user_groups.length > 0"
      icon="groups"
      :title="$t('organization.groups.groups')"
      :description="$t('organization.users.viewGroupsDescription')"
    >
      <div class="flex flex-wrap gap-2">
        <va-chip v-for="(group, index) in user_groups" :key="index" color="primary" outline>{{ group }}</va-chip>
      </div>
    </settings-section>

    <settings-section
      v-if="user.permissions && user.permissions.length > 0"
      icon="admin_panel_settings"
      :title="$t('organization.users.permissions')"
      :description="$t('organization.users.viewPermissionsDescription')"
    >
      <dl class="settings-facts">
        <template v-for="(permission, index) in user.permissions" :key="index">
          <dt>{{ permission.name }}</dt>
          <dd>
            <div class="flex flex-wrap gap-2">
              <va-chip v-for="(category, categoryIndex) in permission.categories" :key="categoryIndex" size="small" outline>{{ category.name }} {{ category.access }}</va-chip>
            </div>
          </dd>
        </template>
      </dl>
    </settings-section>

    <settings-section
      v-if="user.storage && user.storage.length > 0"
      icon="storage"
      :title="$t('organization.users.storageLabel')"
      :description="$t('organization.users.viewStorageDescription')"
    >
      <div v-for="(storage, index) in user.storage" :key="index" class="user-storage">
        <div class="user-storage__header">
          <span class="user-storage__name">{{ $t('organization.users.appStorage', { app: storage.app }) }}</span>
          <span v-if="storage.error" class="user-storage__figures">{{ $t('organization.users.storageError') }}</span>
          <span v-else class="user-storage__figures">{{ storage.quota_used }} / {{ storage.quota_total }} {{ storage.unit }}</span>
        </div>
        <va-progress-bar
          v-if="!storage.error && usedPercent(storage) !== null"
          :model-value="usedPercent(storage)"
          :color="usedPercent(storage) >= 90 ? 'danger' : (usedPercent(storage) >= 75 ? 'warning' : 'primary')"
          size="0.5rem"
          :aria-label="$t('organization.users.appStorage', { app: storage.app })"
        />
      </div>
    </settings-section>
  </div>
</template>

<script lang="ts">
export default {
  layout: (h, page) => {
    return h(AppLayout, () => h(UserLayout, () => page))
  },
  props: {
    user: Object
  },
  data () {
    const groups = []
    for (const group of this.user.groups) {
      groups.push(group.name)
    }
    return {
      user_groups: groups
    }
  },
  methods: {
    // How much of the quota is used, as a share of the whole; nothing when there is no total to compare to
    usedPercent (storage) {
      const total = Number(storage.quota_total)
      const used = Number(storage.quota_used)
      if (!total || Number.isNaN(used)) {
        return null
      }

      return Math.min(100, Math.round(used / total * 100))
    }
  }
}
</script>

<style lang="scss">
  .user-view {
    width: 100%;
  }

  .user-storage {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;

    &__header {
      display: flex;
      flex-wrap: wrap;
      align-items: baseline;
      justify-content: space-between;
      gap: 0.25rem 1rem;
    }

    &__name {
      font-weight: 600;
      color: var(--va-text-primary);
    }

    &__figures {
      font-variant-numeric: tabular-nums;
      color: var(--va-text-secondary);
    }
  }
</style>
