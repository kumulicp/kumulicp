<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsToggle from '@/components/SettingsToggle.vue'
import { useForm } from '@inertiajs/vue3'

</script>
<template>
  <Head>
    <title>{{ $t('organization.groups.editGroup', { name: group.name }) }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="group.name"
      :subtitle="categoryLabel"
      icon="groups"
    />

    <va-card-content>
      <form @submit.prevent="form.put('/groups/'+group.slug)">
        <settings-section
          icon="info"
          :title="$t('organization.groups.sectionDetails')"
          :description="$t('organization.groups.sectionDetailsDescription')"
        >
          <div class="settings-section__row">
            <va-input
              id="name"
              v-model="form.name"
              class="full-width"
              :label="$t('organization.groups.groupName')"
              immediateValidation
              :error="$page.props.errors.name"
              :error-messages="$page.props.errors.name"
            />
            <va-select
              id="category"
              v-model="form.category"
              class="full-width"
              :label="$t('organization.groups.category')"
              immediateValidation
              :options="groupTypes"
              text-by="text"
              value-by="value"
              :error="$page.props.errors.category"
              :error-messages="$page.props.errors.category"
            />
          </div>
        </settings-section>

        <settings-section
          icon="group"
          :title="$t('organization.groups.sectionPeople')"
          :description="$t('organization.groups.sectionPeopleDescription')"
        >
          <va-select
            id="managers"
            v-model="form.managers"
            class="full-width"
            :label="$t('organization.groups.managers')"
            immediateValidation
            value-by="value"
            text-by="text"
            multiple
            searchable
            :options="users"
            :error="$page.props.errors.managers"
            :error-messages="$page.props.errors.managers"
          />
          <va-select
            id="members"
            v-model="form.members"
            class="full-width"
            :label="$t('organization.groups.members')"
            immediateValidation
            value-by="value"
            text-by="text"
            multiple
            searchable
            :options="users"
            :error="$page.props.errors.members"
            :error-messages="$page.props.errors.members"
          />
        </settings-section>

        <settings-section
          v-if="visibleExtensions.length > 0"
          icon="extension"
          :title="$t('organization.groups.sectionApps')"
          :description="$t('organization.groups.sectionAppsDescription')"
        >
          <div v-for="extension in visibleExtensions" :key="extension.id">
            <settings-toggle
              v-if="extension.input == 'va-checkbox'"
              :id="extension.id"
              v-model="form['extensions'][extension.id]"
              :label="extension.label"
            />
            <va-select
              v-else-if="extension.input == 'va-select'"
              :id="extension.id"
              v-model="form['extensions'][extension.id]"
              class="full-width"
              :label="extension.label"
              :options="extension.options"
              text-by="text"
              value-by="value"
            />
            <!-- The app could not offer this right now, and says why -->
            <div v-else class="group-extension-notice">
              <va-icon name="info" color="info" />
              <div>
                <div class="group-extension-notice__label">{{ extension.label }}</div>
                <div class="va-text-secondary">{{ extension.input }}</div>
              </div>
            </div>
            <div v-if="extension.warning && form['extensions'][extension.id] != extension.value" class="subscription_warning mt-2">
              <va-icon name="warning" size="small" />
              <span><b>{{ $t('organization.groups.warning') }}:</b> {{ extension.warning }}</span>
            </div>
          </div>
        </settings-section>

        <settings-footer>
          <va-button
            id="submit"
            type="submit"
            :disabled="form.processing"
            :loading="form.processing"
          >
            {{ $t('organization.groups.updateGroup') }}
          </va-button>
        </settings-footer>

        <va-modal
          v-model="showNextcloudAlertModal"
          hide-default-actions
          no-dismiss
        >
          <template #header>
            <h4 class="va-h4"><va-icon color="danger" name="fa-solid fa-triangle-exclamation" /> {{ $t('organization.groups.deletingNextcloudFolder') }}</h4>
          </template>
          <p><span class="va-text-bold">{{ $t('organization.groups.warning') }}:</span> {{ $t('organization.groups.nextcloudWarningMessage') }}</p>
          <p><span class="va-text-bold">{{ $t('organization.groups.note') }}:</span>{{ $t('organization.groups.nextcloudNoteMessage') }}</p>
          <template #footer>
            <va-button @click="cancelRemoveGroupFolder">{{ $t('organization.groups.keepFolder') }}</va-button>
            <va-button color="danger" @click="showNextcloudAlertModal = !showNextcloudAlertModal">{{ $t('organization.groups.removingFolder') }}</va-button>
          </template>
        </va-modal>
      </form>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    group: Object,
    managers: Object,
    members: Object,
    users: Object,
    extensions: Object,
    errors: Object,
    category: Object
  },
  data () {
    const appExtensions = []
    Object.values(this.extensions).forEach((value) => {
      appExtensions[value.id] = value.value
    })

    return {
      memberData: [this.users[0], this.users],
      managerData: this.managers,
      appExtensions,
      showNextcloudAlertModal: false,
      form: useForm({
        original_name: this.group.name,
        organization: this.group.organization_id,
        name: this.group.name,
        category: this.category,
        members: this.members,
        managers: this.managers,
        extensions: Object.assign({}, appExtensions)
      }),
      groupTypes: [
        { text: this.$t('organization.groups.department'), value: 'departments' },
        { text: this.$t('organization.groups.team'), value: 'teams' },
        { text: this.$t('organization.groups.project'), value: 'projects' },
        { text: this.$t('organization.groups.ministry'), value: 'ministries' },
        { text: this.$t('other.other'), value: 'others' }
      ]
    }
  },
  computed: {
    categoryLabel () {
      return this.groupTypes.find((type) => type.value === this.category)?.text ?? ''
    },
    // What the apps offer this group: one that depends on another only shows while that one is on, and
    // one with nothing to show for it (no input and no reason) is left out
    visibleExtensions () {
      return Object.values(this.extensions).filter((extension) => extension.input &&
        (!extension.conditional || this.form.extensions[extension.conditional]))
    }
  },
  watch: {
    'form.extensions.nextcloud_group_folder' (value) {
      if (this.appExtensions.nextcloud_group_folder === true && value === false) {
        this.showNextcloudAlertModal = true
      }
    }
  },
  methods: {
    cancelRemoveGroupFolder () {
      this.form.extensions.nextcloud_group_folder = true
      this.showNextcloudAlertModal = false
    }
  }
}
</script>

<style lang="scss">
.subscription_warning {
  display: flex;
  align-items: flex-start;
  gap: 0.375rem;
  font-size: 0.9rem;
  color: var(--va-red-800);
}

.group-extension-notice {
  display: flex;
  align-items: flex-start;
  gap: 0.75rem;
  padding: 1rem 1.25rem;
  border: 1px solid var(--va-background-border);
  border-radius: 0.75rem;

  &__label {
    font-weight: 600;
    color: var(--va-text-primary);
  }
}
</style>
