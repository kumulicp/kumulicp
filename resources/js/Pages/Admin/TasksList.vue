<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import StatusChip from '@/components/StatusChip.vue'
import TaskTree from '@/components/TaskTree.vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import { useToast } from 'vuestic-ui'

</script>
<template>
  <Head>
    <title>{{ $t('admin.tasks.tasks') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('admin.tasks.tasks')"
      :subtitle="meta.total !== undefined ? $t('admin.tasks.taskCount', meta.total) : ''"
      icon="assignment"
    >
      <template #actions>
        <va-switch
          v-model="liveMode"
          id="liveMode"
          size="small"
          :label="$t('admin.tasks.liveUpdates')"
          @update:modelValue="changeLiveMode"
        />
        <va-button-dropdown
          id="taskActions"
          preset="secondary"
          border-color="primary"
          :label="$t('admin.tasks.actions')"
        >
          <div class="tasks-list__menu">
            <Link href="/admin/server/tasks/run_schedule" method="post" as="button" class="tasks-list__menu-item">{{ $t('admin.tasks.runScheduledTasks') }}</Link>
            <Link href="/admin/server/tasks/restart_queue" method="post" as="button" class="tasks-list__menu-item">{{ $t('admin.tasks.restartQueue') }}</Link>
            <Link href="/admin/server/tasks/dummy" method="post" as="button" class="tasks-list__menu-item">{{ $t('admin.tasks.addDummyTask') }}</Link>
          </div>
        </va-button-dropdown>
      </template>
    </settings-header>

    <va-card-content>
      <div class="list-toolbar">
        <div class="tasks-list__filters">
          <va-select
            v-model="filterApp"
            id="filterApp"
            class="tasks-list__filter"
            :label="$t('admin.tasks.apps')"
            :options="apps"
            clearable
            value-by="id"
            text-by="name"
            :placeholder="$t('admin.tasks.all')"
            @update:modelValue="changeFilter"
          />
          <va-select
            v-model="filterStatus"
            id="filterStatus"
            class="tasks-list__filter"
            :label="$t('admin.tasks.status')"
            :options="statuses"
            clearable
            clear-value=""
            value-by="value"
            text-by="text"
            :placeholder="$t('admin.tasks.all')"
            @update:modelValue="changeFilter"
          />
        </div>
        <div class="list-toolbar__actions tasks-list__view">
          <va-select
            v-model="perPage"
            id="perPage"
            class="tasks-list__per-page"
            :label="$t('admin.tasks.perPage')"
            :options="perPageOptions"
            @update:modelValue="changePerPage"
          />
          <va-button-toggle
            v-model="view"
            id="taskView"
            :options="viewOptions"
            preset="secondary"
            border-color="primary"
            size="small"
            @update:modelValue="changeView"
          />
        </div>
      </div>

      <div v-if="!liveMode && selectedIds.length > 0" id="bulkActions" class="tasks-list__bulk">
        <span class="tasks-list__bulk-count">{{ $t('admin.tasks.selectedCount', { count: selectedIds.length }) }}</span>
        <div class="tasks-list__bulk-actions">
          <va-button id="retrySelected" preset="secondary" size="small" icon="restart_alt" color="primary" @click="bulk('retry')">
            {{ $t('admin.tasks.retrySelected') }}
          </va-button>
          <va-button id="cancelSelected" preset="secondary" size="small" icon="cancel" color="warning" @click="bulk('cancel')">
            {{ $t('admin.tasks.cancelSelected') }}
          </va-button>
          <va-button id="deleteSelected" preset="secondary" size="small" icon="delete" color="danger" @click="bulk('delete')">
            {{ $t('admin.tasks.deleteSelected') }}
          </va-button>
          <va-button preset="plain" size="small" color="textSecondary" @click="clearSelection">
            {{ $t('admin.tasks.clearSelection') }}
          </va-button>
        </div>
      </div>

      <div v-if="loaded && task_list.length === 0" class="data-table-empty">
        <va-icon name="assignment" size="2rem" />
        <div>{{ $t('admin.tasks.noTasks') }}</div>
      </div>
      <div v-else-if="view === 'tree'" class="data-table-box tasks-list__tree">
        <TaskTree
          v-model:checked="checkedIds"
          v-model:expanded="expandedIds"
          :nodes="task_list"
          :live-mode="liveMode"
          :show-organization="!$page.props.tenancy.single"
          @retry="retryTask"
          @cancel="cancelTask"
          @delete="deleteTask"
        />
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th class="data-table__shrink">
                <va-checkbox
                  id="selectAll"
                  :model-value="allSelected ? true : (someSelected ? null : false)"
                  indeterminate
                  :aria-label="$t('admin.tasks.selectAll')"
                  @update:modelValue="toggleAll(!allSelected)"
                />
              </th>
              <th class="data-table__shrink">#</th>
              <th>{{ $t('admin.tasks.task') }}</th>
              <th v-if="!$page.props.tenancy.single">{{ $t('admin.tasks.organization') }}</th>
              <th>{{ $t('admin.tasks.application') }}</th>
              <th>{{ $t('admin.tasks.duration') }}</th>
              <th>{{ $t('admin.tasks.status') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('admin.tasks.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="task in task_list" :key="task.id" :id="'task-' + task.id">
              <td class="data-table__shrink">
                <va-checkbox
                  v-model="selectedTableIds"
                  :array-value="task.id"
                  :aria-label="$t('admin.tasks.selectTask', { id: task.id })"
                />
              </td>
              <td class="data-table__shrink data-table__muted">{{ task.id }}</td>
              <td>
                <div class="data-table__stack tasks-list__description">
                  <Link :href="'/admin/server/tasks/' + task.id" class="data-table__name">{{ task.description }}</Link>
                  <span v-if="hasError(task)" class="data-table__sub tasks-list__error" :title="task.error_message">
                    <va-icon name="error" size="0.9rem" color="danger" />
                    {{ task.error_message }}
                  </span>
                </div>
              </td>
              <td v-if="!$page.props.tenancy.single">{{ task.organization || '—' }}</td>
              <td>{{ task.application || '—' }}</td>
              <td class="data-table__muted data-table__nowrap">{{ task.time }}</td>
              <td class="data-table__nowrap"><status-chip :status="task.status" :label="statusLabel(task.status)" /></td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <va-button
                    preset="plain"
                    icon="restart_alt"
                    color="primary"
                    :disabled="liveMode || !task.can_retry"
                    :title="liveMode ? $t('admin.tasks.disableLiveMode') : $t('admin.tasks.retry')"
                    :aria-label="$t('admin.tasks.retry')"
                    @click="retryTask(task.id)"
                  />
                  <va-button
                    preset="plain"
                    icon="cancel"
                    color="warning"
                    :disabled="liveMode || !task.can_cancel"
                    :title="liveMode ? $t('admin.tasks.disableLiveMode') : $t('admin.tasks.cancel')"
                    :aria-label="$t('admin.tasks.cancel')"
                    @click="cancelTask(task.id)"
                  />
                  <va-button
                    preset="plain"
                    icon="delete"
                    color="danger"
                    :disabled="liveMode || !task.can_delete"
                    :title="liveMode ? $t('admin.tasks.disableLiveMode') : $t('admin.tasks.delete')"
                    :aria-label="$t('admin.tasks.delete')"
                    @click="deleteTask(task.id)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination
        v-if="meta.pages > 1"
        :model-value="meta.page"
        :pages="meta.pages"
        class="mt-4 justify-center"
        input
        @update:modelValue="changePage"
      />
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  emits: ['expand'],
  props: {
    apps: Object
  },
  data () {
    return {
      meta: { page: 1, pages: 0 },
      task_list: [],
      // The first answer has come back: until then an empty list is not "no tasks"
      loaded: false,
      selectedTableIds: [],
      checkedIds: [],
      expandedIds: [],
      view: this.savedView(),
      viewOptions: [
        { label: this.$t('admin.tasks.tableView'), value: 'table', icon: 'table_rows' },
        { label: this.$t('admin.tasks.treeView'), value: 'tree', icon: 'account_tree' }
      ],
      filterApp: '',
      filterStatus: '',
      perPage: 20,
      perPageOptions: [10, 20, 50, 100],
      liveMode: true,
      toast: useToast(),
      statuses: [
        { text: this.$t('admin.tasks.failed'), value: 'failed' },
        { text: this.$t('admin.tasks.blocked'), value: 'blocked' },
        { text: this.$t('admin.tasks.pending'), value: 'pending' },
        { text: this.$t('admin.tasks.queued'), value: 'queued' },
        { text: this.$t('admin.tasks.ready'), value: 'ready' },
        { text: this.$t('admin.tasks.inProgress'), value: 'in_progress' },
        { text: this.$t('admin.tasks.completed'), value: 'complete' },
        { text: this.$t('admin.tasks.cancelled'), value: 'cancelled' }
      ],
      interval: ''
    }
  },
  computed: {
    // Ids of the checked tasks, whichever view they were checked in
    selectedIds () {
      return this.view === 'tree' ? this.checkedIds : this.selectedTableIds
    },
    // Every task on this page of the table is checked
    allSelected () {
      return this.task_list.length > 0 && this.task_list.every(task => this.selectedTableIds.includes(task.id))
    },
    someSelected () {
      return !this.allSelected && this.task_list.some(task => this.selectedTableIds.includes(task.id))
    }
  },
  mounted () {
    // Request updated task json every 3s
    this.interval = setInterval(this.updateTaskList, 3000)
    this.updateTaskList()
  },
  unmounted () {
    clearInterval(this.interval)
  },
  methods: {
    updateTaskList () {
      const vueState = this
      const view = vueState.view

      axios.post('/admin/server/tasks/api?page=' + vueState.meta.page, {
        app: vueState.filterApp ?? '',
        status: vueState.filterStatus ?? '',
        per_page: vueState.perPage,
        view
      })
        .then(function (response) {
          // The view changed while this was on its way: it is the wrong shape now
          if (view !== vueState.view) {
            return
          }
          vueState.task_list = response.data.tasks
          vueState.meta = response.data.meta
          vueState.loaded = true
          vueState.$emit('expand')
        })
    },
    operate (method, url) {
      return axios({ method, url })
        .then(() => this.updateTaskList())
        .catch((error) => this.showError(error))
    },
    retryTask (id) {
      this.operate('post', '/admin/server/tasks/' + id + '/retry')
    },
    cancelTask (id) {
      if (!window.confirm(this.$t('admin.tasks.confirmCancel'))) {
        return
      }
      this.operate('post', '/admin/server/tasks/' + id + '/cancel')
    },
    deleteTask (id) {
      if (!window.confirm(this.$t('admin.tasks.confirmDelete'))) {
        return
      }
      this.operate('delete', '/admin/server/tasks/' + id)
    },
    bulk (operation) {
      const ids = this.selectedIds
      if (ids.length === 0) {
        return
      }
      if (operation !== 'retry' && !window.confirm(this.$t(operation === 'cancel' ? 'admin.tasks.confirmBulkCancel' : 'admin.tasks.confirmBulkDelete', { count: ids.length }))) {
        return
      }
      axios.post('/admin/server/tasks/bulk/' + operation, { tasks: ids })
        .then((response) => {
          this.clearSelection()
          // Some may not have been allowed: say so
          if (response.data.message) {
            this.toast.init({ message: response.data.message, color: 'warning', duration: 10000 })
          }
          this.updateTaskList()
        })
        .catch((error) => this.showError(error))
    },
    showError (error) {
      this.toast.init({
        message: error.response?.data?.message || error.message,
        color: 'danger',
        duration: 10000
      })
    },
    hasError (task) {
      return task.error_message !== null && task.error_message !== undefined && task.error_message !== ''
    },
    // Checks or clears every task on this page of the table, leaving other pages' alone
    toggleAll (checked) {
      const ids = this.task_list.map(task => task.id)
      this.selectedTableIds = checked
        ? [...new Set([...this.selectedTableIds, ...ids])]
        : this.selectedTableIds.filter(id => !ids.includes(id))
    },
    statusLabel (status) {
      return this.statuses.find((option) => option.value === status)?.text || status
    },
    clearSelection () {
      this.selectedTableIds = []
      this.checkedIds = []
    },
    savedView () {
      try {
        return window.localStorage.getItem('admin.tasks.view') === 'tree' ? 'tree' : 'table'
      } catch {
        return 'table'
      }
    },
    changeView () {
      try {
        window.localStorage.setItem('admin.tasks.view', this.view)
      } catch {
        // Remembering the choice is a convenience only
      }
      this.clearSelection()
      this.task_list = []
      this.meta.page = 1
      this.updateTaskList()
    },
    changePage (page) {
      this.meta.page = page
      this.updateTaskList()
    },
    // A filter can leave fewer pages than the one showing
    changeFilter () {
      this.meta.page = 1
      this.updateTaskList()
    },
    changePerPage () {
      this.meta.page = 1
      this.updateTaskList()
    },
    changeLiveMode () {
      if (this.liveMode) {
        this.clearSelection()
        this.interval = setInterval(this.updateTaskList, 3000)
      } else {
        clearInterval(this.interval)
      }
    }
  }
}
</script>

<style lang="scss">
.tasks-list__menu {
  display: flex;
  flex-direction: column;
  min-width: 12rem;
}

.tasks-list__menu-item {
  padding: 0.5rem 0.25rem;
  text-align: left;
  color: var(--va-primary);
  cursor: pointer;

  &:hover {
    text-decoration: underline;
  }
}

.tasks-list__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
}

.tasks-list__filter {
  width: 13rem;
  max-width: 100%;
}

.tasks-list__view {
  align-items: flex-end;
}

.tasks-list__per-page {
  width: 7rem;
}

.tasks-list__bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem 1rem;
  margin-bottom: 1rem;
  padding: 0.5rem 0.75rem;
  border-radius: 0.75rem;
  background: var(--va-background-element);
}

.tasks-list__bulk-count {
  font-weight: 600;
}

.tasks-list__bulk-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem;
}

// Wide enough for most descriptions, so the row's buttons stay in view
.tasks-list__description {
  max-width: 24rem;
}

// The first line of a long error, the whole of it on hover and on the task's page
.tasks-list__error {
  display: block;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  color: var(--va-danger);
}

.tasks-list__tree {
  padding: 0.75rem 0.5rem;
}
</style>
