<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import { router } from '@inertiajs/vue3'
import { defineComponent } from 'vue'
</script>

<template>
  <Head>
    <title>{{ package.label }} - {{ $t('admin.packages.packageManager') }} - Control Panel</title>
  </Head>

  <va-card class="mb-4">
    <settings-header :title="package.label" icon="extension">
      <template #subtitle>
        <div class="package-info__subtitle">
          <span class="font-mono">{{ package.name }}</span>
          <va-chip
            v-if="package.installed"
            size="small"
            :color="package.enabled ? 'success' : 'warning'"
          >{{ package.enabled ? $t('admin.packages.filterEnabled') : $t('admin.packages.filterDisabled') }}</va-chip>
          <va-chip v-else size="small" color="textSecondary" outline>{{ $t('admin.packages.notInstalled') }}</va-chip>
          <va-chip v-if="package.updateAvailable" size="small" color="warning">{{ $t('admin.packages.updateAvailable') }}</va-chip>
          <va-chip v-if="package.isUnstable" size="small" color="warning">{{ $t('admin.packages.unstable') }}</va-chip>
        </div>
      </template>
      <template #actions>
        <a href="/admin/packages">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('admin.packages.packageManager') }}</va-button>
        </a>
      </template>
    </settings-header>

    <va-card-content>
      <settings-section
        icon="info"
        :title="$t('admin.packages.packageDetails')"
        :description="package.description || $t('admin.packages.noDescription')"
      >
        <template v-if="package.keywords.length" #actions>
          <va-chip
            v-for="kw in package.keywords"
            :key="kw"
            size="small"
            color="primary"
            outline
          >{{ kw }}</va-chip>
        </template>
        <dl class="settings-facts">
          <dt>{{ $t('admin.packages.package') }}</dt>
          <dd class="font-mono">{{ package.name }}</dd>
          <dt>{{ $t('admin.packages.type') }}</dt>
          <dd>{{ package.type }}</dd>
          <dt>{{ $t('admin.packages.latestVersion') }}</dt>
          <dd class="font-mono">{{ package.latest ?? '—' }}</dd>
          <template v-if="package.installed">
            <dt>{{ $t('admin.packages.installedVersion') }}</dt>
            <dd class="font-mono">{{ package.version ?? '?' }}</dd>
          </template>
          <template v-if="package.license.length">
            <dt>{{ $t('admin.packages.license') }}</dt>
            <dd>{{ package.license.join(', ') }}</dd>
          </template>
          <template v-if="package.homepage">
            <dt>{{ $t('admin.packages.homepage') }}</dt>
            <dd><a :href="package.homepage" target="_blank" rel="noopener">{{ package.homepage }}</a></dd>
          </template>
          <template v-if="package.installed && package.path">
            <dt>{{ $t('admin.packages.modulePath') }}</dt>
            <dd class="font-mono">{{ package.path }}</dd>
          </template>
          <template v-if="package.installed">
            <dt>{{ $t('admin.packages.moduleName') }}</dt>
            <dd class="font-mono">{{ package.module_name }}</dd>
          </template>
        </dl>
      </settings-section>

      <settings-section
        v-if="Object.keys(package.require).length"
        icon="account_tree"
        :title="$t('admin.packages.requirements')"
        wide
      >
        <va-scroll-container class="data-table-box" horizontal>
          <table class="data-table">
            <thead>
              <tr>
                <th>{{ $t('admin.packages.package') }}</th>
                <th>{{ $t('admin.packages.constraint') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(constraint, dep) in package.require" :key="dep">
                <td class="font-mono">{{ dep }}</td>
                <td class="data-table__muted font-mono">{{ constraint }}</td>
              </tr>
            </tbody>
          </table>
        </va-scroll-container>
      </settings-section>

      <settings-section icon="group" :title="$t('admin.packages.authors')">
        <ul class="package-info__authors">
          <li v-for="author in package.authors" :key="author.email ?? author.name">
            <strong>{{ author.name ?? '—' }}</strong>
            <span v-if="author.email" class="data-table__muted">{{ author.email }}</span>
            <a v-if="author.homepage" :href="author.homepage" target="_blank" rel="noopener">{{ author.homepage }}</a>
          </li>
        </ul>
      </settings-section>

      <settings-footer>
        <va-button
          v-if="package.installed"
          icon="delete"
          color="danger"
          preset="secondary"
          border-color="danger"
          :loading="busy"
          :disabled="busy"
          @click="confirmDelete"
        >{{ $t('common.remove') }}</va-button>
        <va-button
          v-if="package.installed"
          :icon="package.enabled ? 'fa-toggle-off' : 'fa-toggle-on'"
          :color="package.enabled ? 'warning' : 'success'"
          :loading="busy"
          :disabled="busy"
          @click="toggleModule"
        >{{ package.enabled ? $t('admin.packages.disable') : $t('admin.packages.enable') }}</va-button>
        <va-button
          v-if="package.updateAvailable"
          icon="fa-circle-up"
          color="warning"
          :loading="busy"
          :disabled="busy"
          @click="upgrade"
        >{{ $t('admin.packages.upgradeToVersion', { version: package.latest }) }}</va-button>
        <va-button
          v-if="!package.installed"
          icon="fa-download"
          :loading="busy"
          :disabled="busy"
          @click="install"
        >{{ $t('admin.packages.install') }}</va-button>
      </settings-footer>
    </va-card-content>
  </va-card>

  <!-- Delete Confirmation Modal -->
  <va-modal v-model="showDeleteConfirm" no-padding size="small">
    <template #content="{ ok }">
      <va-card-title>{{ $t('admin.packages.removePackageTitle') }}</va-card-title>
      <va-card-content>
        <p>{{ $t('admin.packages.removePackageConfirm', { name: package.name }) }}</p>
        <p class="data-table__muted mt-1">{{ $t('admin.packages.removePackageMessage') }}</p>
      </va-card-content>
      <va-card-actions align="right">
        <va-button color="textInverted" @click="ok">{{ $t('common.cancel') }}</va-button>
        <va-button color="danger" :loading="busy" @click="executeDelete">{{ $t('common.remove') }}</va-button>
      </va-card-actions>
    </template>
  </va-modal>
</template>

<script lang="ts">

interface Author {
  name?: string
  email?: string
  homepage?: string
}

interface Package {
  name: string
  label: string
  vendor: string
  package: string
  description: string
  latest: string | null
  type: string
  keywords: string[]
  homepage: string
  authors: Author[]
  require: Record<string, string>
  license: string[]
  installed: boolean
  enabled: boolean
  version: string | null
  updateAvailable: boolean
  isUnstable: boolean
  path: string | null
  module_name: string
}

export default defineComponent({
  components: { SettingsHeader, SettingsSection, SettingsFooter },
  layout: (h: any, page: any) => h(AppLayout, [page]),

  props: {
    package: {
      type: Object as () => Package,
      required: true,
    },
  },

  data() {
    return {
      busy: false,
      showDeleteConfirm: false,
    }
  },

  methods: {
    install() {
      this.busy = true
      router.post(
        `/admin/packages/${this.package.vendor}/${this.package.package}/install`,
        {},
        { onFinish: () => (this.busy = false) }
      )
    },

    upgrade() {
      this.busy = true
      router.post(
        `/admin/packages/${this.package.vendor}/${this.package.package}/upgrade`,
        {},
        { onFinish: () => (this.busy = false) }
      )
    },

    confirmDelete() {
      this.showDeleteConfirm = true
    },

    executeDelete() {
      this.showDeleteConfirm = false
      this.busy = true
      router.delete(
        `/admin/packages/${this.package.vendor}/${this.package.package}`,
        { onFinish: () => (this.busy = false) }
      )
    },

    toggleModule() {
      const action = this.package.enabled ? 'disable' : 'enable'
      this.busy = true
      router.post(
        `/admin/packages/${this.package.vendor}/${this.package.package}/${action}`,
        {},
        { onFinish: () => (this.busy = false) }
      )
    },
  },
})
</script>

<style lang="scss">
  .package-info__subtitle {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
  }

  .package-info__authors {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;

    li {
      display: flex;
      flex-direction: column;
      overflow-wrap: anywhere;
    }
  }
</style>
