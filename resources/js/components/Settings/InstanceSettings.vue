<template>
  <section id="instanceSettings" class="instance-settings">
    <div class="instance-settings__legend">
      <span class="instance-settings__legend-title">{{ $t('admin.instanceSettings.layersTitle') }}</span>
      <span class="instance-settings__layers">
        <template v-for="(layer, index) in layers" :key="layer.key">
          <va-icon v-if="index > 0" name="chevron_right" size="1rem" class="va-text-secondary" :aria-label="$t('admin.instanceSettings.then')" />
          <va-chip size="small" :color="layer.color" :outline="layer.outline">{{ layer.label }}</va-chip>
        </template>
      </span>
      <va-button
        id="layersHelp"
        preset="plain"
        size="small"
        icon="help_outline"
        class="instance-settings__help"
        :aria-label="$t('admin.instanceSettings.layersHelp')"
        :aria-expanded="showLayersNote"
        @click="showLayersNote = !showLayersNote"
      />
      <p v-if="showLayersNote" class="instance-settings__note">{{ $t('admin.instanceSettings.layersNote') }}</p>
    </div>

    <div class="instance-settings__toolbar">
      <va-input v-model="query" id="settingsSearch" class="instance-settings__search" clearable :placeholder="$t('admin.instanceSettings.search')" :aria-label="$t('admin.instanceSettings.search')">
        <template #prependInner>
          <va-icon name="search" size="small" />
        </template>
      </va-input>
      <va-button-toggle
        v-model="filter"
        id="settingsFilter"
        preset="secondary"
        border-color="primary"
        size="small"
        :options="filterOptions"
        />
    </div>

    <SettingsGroup
      v-for="group in groups"
      :key="group.id"
      :group="group"
      :pins="pins"
      :dirty-names="dirtyNames"
      :errors="$page.props.errors || {}"
      :filter="filter"
      :query="query"
      @update-pin="updatePin"
      />

    <div v-if="dirtyNames.length" class="settings-savebar" id="settingsSaveBar">
      <div>
        <b>{{ $t('admin.instanceSettings.unsavedCount', { count: dirtyNames.length }) }}</b>
        <span class="va-text-secondary ml-2">{{ $t('admin.instanceSettings.saveNote') }}</span>
      </div>
      <div class="settings-savebar__buttons">
        <va-button preset="secondary" :disabled="saving" @click="discard">{{ $t('admin.instanceSettings.discard') }}</va-button>
        <va-button id="saveSettings" :loading="saving" :disabled="saving" @click="save">{{ $t('common.save') }}</va-button>
      </div>
    </div>
  </section>
</template>

<script>
import { router } from '@inertiajs/vue3'
import SettingsGroup from './SettingsGroup.vue'

const clone = value => (value === undefined ? undefined : JSON.parse(JSON.stringify(value)))

// The configuration section of an app's edit page. The page holds the pins the admin is making, and saves them
// together: a pin for each configuration that has one now, and a reset for each that had one and has not now.
export default {
  components: { SettingsGroup },
  props: {
    groups: {
      type: Array,
      default: () => []
    },
    url: {
      type: String,
      required: true
    }
  },
  data () {
    return {
      filter: 'all',
      query: '',
      showLayersNote: false,
      saving: false,
      ...this.fresh()
    }
  },
  computed: {
    // The configurations that have a pin saved, whether or not it is used
    pinnedNames () {
      return new Set(this.groups.flatMap(group => group.items).filter(field => field.pinned).map(field => field.name))
    },
    dirtyNames () {
      const names = new Set([...Object.keys(this.pins), ...Object.keys(this.initial), ...this.removed])

      return [...names].filter(name => this.removed.includes(name) || JSON.stringify(this.pins[name]) !== JSON.stringify(this.initial[name]))
    },
    filterOptions () {
      return [
        { label: this.$t('admin.instanceSettings.all'), value: 'all' },
        { label: this.$t('admin.instanceSettings.differs'), value: 'differs' }
      ]
    },
    // Highest first, in the colours of the chips on each row
    layers () {
      return [
        { key: 'pin', label: this.$t('admin.instanceSettings.sources.pin'), color: 'primary', outline: false },
        { key: 'activation', label: this.$t('admin.instanceSettings.sources.activation'), color: 'warning', outline: false },
        { key: 'customer', label: this.$t('admin.instanceSettings.sources.customer'), color: 'info', outline: false },
        { key: 'plan', label: this.$t('admin.instanceSettings.sources.plan'), color: 'textSecondary', outline: true },
        { key: 'default', label: this.$t('admin.instanceSettings.sources.default'), color: 'textSecondary', outline: true }
      ]
    }
  },
  watch: {
    // What the server says now, after a save. With errors the page keeps what the admin was making
    groups () {
      if (Object.keys(this.$page.props.errors || {}).length === 0) {
        Object.assign(this, this.fresh())
      }
    }
  },
  methods: {
    // The pins as they are saved: a password is never sent back, so it is blank, which keeps it; JSON is text
    fresh () {
      const pins = {}

      this.groups.forEach(group => group.items.forEach(field => {
        if (field.pinned && !field.ignored_pin) {
          if (field.type === 'password') {
            pins[field.name] = ''
          } else {
            pins[field.name] = field.type === 'json' ? JSON.stringify(field.pin, null, 2) : clone(field.pin)
          }
        }
      }))

      return { pins, initial: clone(pins), removed: [] }
    },
    updatePin (name, value) {
      if (value === undefined) {
        delete this.pins[name]

        if (this.pinnedNames.has(name) && !this.removed.includes(name)) {
          this.removed.push(name)
        }
      } else {
        this.pins[name] = value
        this.removed = this.removed.filter(removed => removed !== name)
      }
    },
    discard () {
      Object.assign(this, this.fresh())
    },
    save () {
      const pins = {}

      this.dirtyNames.forEach(name => {
        if (this.pins[name] !== undefined) {
          pins[name] = this.pins[name]
        }
      })

      router.put(this.url, { pins, resets: this.removed }, {
        preserveScroll: true,
        onStart: () => { this.saving = true },
        onFinish: () => { this.saving = false }
      })
    }
  }
}
</script>

<style scoped>
.instance-settings {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

/* Which value wins, as one line over the groups */
.instance-settings__legend {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.75rem;
  padding: 0.625rem 1rem;
  border-radius: 0.5rem;
  background: var(--va-background-element);
}

.instance-settings__legend-title {
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--va-text-secondary);
}

.instance-settings__layers {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem;
}

.instance-settings__help {
  margin-left: auto;
}

.instance-settings__note {
  flex-basis: 100%;
  margin: 0;
  font-size: 0.8125rem;
  color: var(--va-text-secondary);
}

.instance-settings__toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
}

.instance-settings__search {
  flex: 0 1 20rem;
}

/* The layout's bottom bar is fixed to the viewport, so a sticky bottom of 1rem would put this under it. VaLayout sets
   the height of that bar, as measured, on its root: clear it, with the same 1rem of room as before. */
.settings-savebar {
  position: sticky;
  bottom: calc(var(--va-paddings-bottom-px, 0px) + 1rem);
  z-index: 5;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  border: 1px solid var(--va-background-border);
  border-radius: 0.5rem;
  background: var(--va-background-secondary);
  box-shadow: 0 4px 16px rgb(0 0 0 / 0.08);
}

.settings-savebar__buttons {
  display: flex;
  gap: 0.5rem;
}
</style>
