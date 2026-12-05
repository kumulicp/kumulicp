<script setup lang="ts">
/*
 * The task list: filters, the table or the tree of tasks, paging, and the actions on one task or on
 * the checked ones. It asks for its tasks itself, every few seconds while `live` is on.
 *
 *   <task-list v-model:live="liveMode" :apps="apps" :organization="organization.id">
 *     <template #toolbar>...more controls beside the view toggle...</template>
 *   </task-list>
 */
import StatusChip from '@/components/StatusChip.vue'
import TaskTree from '@/components/TaskTree.vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import { useToast } from 'vuestic-ui'

</script>
<template>
  <div class="task-list">
    <div class="list-toolbar">
      <div class="task-list__filters">
        <va-select
          v-model="filterApp"
          id="filterApp"
          class="task-list__filter"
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
          class="task-list__filter"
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
      <div class="list-toolbar__actions task-list__view">
        <va-select
          v-model="perPage"
          id="perPage"
          class="task-list__per-page"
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
        <slot name="toolbar"></slot>
      </div>
    </div>

    <div v-if="!liveMode && selectedIds.length > 0" id="bulkActions" class="task-list__bulk">
      <span class="task-list__bulk-count">{{ $t('admin.tasks.selectedCount', { count: selectedIds.length }) }}</span>
      <div class="task-list__bulk-actions">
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
    <div v-else-if="view === 'tree'" class="data-table-box task-list__tree">
      <TaskTree
        v-model:checked="checkedIds"
        v-model:expanded="expandedIds"
        :nodes="task_list"
        :live-mode="liveMode"
        :show-organization="showOrganization"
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
            <th v-if="showOrganization">{{ $t('admin.tasks.organization') }}</th>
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
              <div class="data-table__stack task-list__description">
                <Link :href="'/admin/server/tasks/' + task.id" class="data-table__name">{{ task.description }}</Link>
                <span v-if="hasError(task)" class="data-table__sub task-list__error" :title="task.error_message">
                  <va-icon name="error" size="0.9rem" color="danger" />
                  {{ task.error_message }}
                </span>
              </div>
            </td>
            <td v-if="showOrganization">{{ task.organization || '—' }}</td>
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
  </div>
</template>

<script lang="ts">
export default {
  props: {
    // The apps to filter by
    apps: { type: [Array, Object], default: () => [] },
    // Only this organization's tasks, when given
    organization: { type: Number, default: null },
    // Live updates: the list refreshes every few seconds and the row actions are off
    live: { type: Boolean, default: true }
  },
  // `loaded` carries the paging of each answer: { total, pages, page }
  emits: ['update:live', 'loaded'],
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
    liveMode () {
      return this.live
    },
    // Every task is the same organization's on its page, or there is only one
    showOrganization () {
      return this.organization === null && !this.$page.props.tenancy.single
    },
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
  watch: {
    live () {
      this.changeLiveMode()
    }
  },
  mounted () {
    // Request updated task json every 3s
    if (this.live) {
      this.interval = setInterval(this.updateTaskList, 3000)
    }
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
        organization: vueState.organization ?? '',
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
          vueState.$emit('loaded', response.data.meta)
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
      clearInterval(this.interval)
      if (this.liveMode) {
        this.clearSelection()
        this.interval = setInterval(this.updateTaskList, 3000)
        // Catch up at once on what changed while it was off
        this.updateTaskList()
      }
    }
  }
}
</script>

<style lang="scss">
.task-list__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
}

.task-list__filter {
  width: 13rem;
  max-width: 100%;
}

.task-list__view {
  align-items: flex-end;
}

.task-list__per-page {
  width: 7rem;
}

.task-list__bulk {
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

.task-list__bulk-count {
  font-weight: 600;
}

.task-list__bulk-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem;
}

// Wide enough for most descriptions, so the row's buttons stay in view
.task-list__description {
  max-width: 24rem;
}

// The first line of a long error, the whole of it on hover and on the task's page
.task-list__error {
  display: block;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  color: var(--va-danger);
}

.task-list__tree {
  padding: 0.75rem 0.5rem;
}
</style>
