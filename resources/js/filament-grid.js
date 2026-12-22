/**
 * Odoo-style list grid for Filament.
 *
 * The browser owns the rows: Livewire is only called through `callGrid` (renderless)
 * and answers with JSON, so typing in a row never fights with a Livewire re-render.
 */
const clone = (value) => (value === undefined ? undefined : JSON.parse(JSON.stringify(value ?? null)))

// Pattern mask, Alpine's syntax: 9 digit, a letter, * any character, anything else is a literal.
const applyMask = (value, mask) => {
  const input = String(value ?? '')
  let result = ''
  let index = 0

  for (const token of String(mask)) {
    if (token !== '9' && token !== 'a' && token !== '*') {
      result += token
      if (input[index] === token) index++

      continue
    }

    while (index < input.length) {
      const character = input[index++]
      const ok = token === '9' ? /\d/.test(character) : token === 'a' ? /[a-z]/i.test(character) : true

      if (ok) {
        result += character

        break
      }
    }
  }

  return result
}

const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null)

const escapeSelector = (value) => (window.CSS && CSS.escape ? CSS.escape(String(value)) : String(value).replace(/"/g, '\\"'))

const pad2 = (n) => String(Math.max(0, Math.floor(Number(n) || 0))).padStart(2, '0')

const numberSeparators = new Map()

const separatorsFor = (locale) => {
  if (!locale) return { decimal: '.', group: ',' }

  if (!numberSeparators.has(locale)) {
    let decimal = '.'
    let group = ','

    try {
      const parts = new Intl.NumberFormat(locale).formatToParts(1234567.8)
      decimal = parts.find((part) => part.type === 'decimal')?.value ?? decimal
      group = parts.find((part) => part.type === 'group')?.value ?? group
    } catch (error) {
      // Unknown locale: plain `1,234.5`.
    }

    numberSeparators.set(locale, { decimal, group })
  }

  return numberSeparators.get(locale)
}

// Mirrors NumberColumn::normalizeNumber(): `1234.5` always parses, and so does the locale's own decimal separator.
const parseNumber = (value, locale) => {
  if (typeof value === 'number') return value

  const { decimal, group } = separatorsFor(locale)
  let str = String(value ?? '')
    .replace(/[\u0660-\u0669]/g, (digit) => String(digit.charCodeAt(0) - 0x0660))
    .replace(/[\u06f0-\u06f9]/g, (digit) => String(digit.charCodeAt(0) - 0x06f0))
    .replace(/\u066b/g, '.')
    .replace(/[\s\u00a0\u202f'\u2019\u066c]/g, '')

  if (decimal !== '.' && str.includes(decimal)) {
    str = str.split('.').join('').split(group).join('').split(decimal).join('.')
  } else {
    str = str.split(',').join('')
    if (group !== '.') str = str.split(group).join('')
  }

  return parseFloat(str)
}

const parseDateParts = (value) => {
  if (value === null || value === undefined || value === '') return null

  const str = String(value).trim()
  const dt = str.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?)?$/)

  if (dt) {
    const year = parseInt(dt[1], 10)
    const month = parseInt(dt[2], 10) - 1
    const day = parseInt(dt[3], 10)
    const hour = dt[4] !== undefined ? parseInt(dt[4], 10) : 0
    const minute = dt[5] !== undefined ? parseInt(dt[5], 10) : 0
    const second = dt[6] !== undefined ? parseInt(dt[6], 10) : 0

    if (month < 0 || month > 11 || day < 1 || day > 31) return null

    return { year, month, day, hour, minute, second, hasDate: true, hasTime: dt[4] !== undefined }
  }

  const tm = str.match(/^(\d{2}):(\d{2})(?::(\d{2}))?$/)

  if (tm) {
    const now = new Date()

    return {
      year: now.getFullYear(),
      month: now.getMonth(),
      day: now.getDate(),
      hour: parseInt(tm[1], 10),
      minute: parseInt(tm[2], 10),
      second: tm[3] !== undefined ? parseInt(tm[3], 10) : 0,
      hasDate: false,
      hasTime: true,
    }
  }

  return null
}

const isoFromYmd = (year, month, day) => `${String(year).padStart(4, '0')}-${pad2(month + 1)}-${pad2(day)}`

const addDaysIso = (iso, deltaDays) => {
  const parts = parseDateParts(iso)

  if (!parts) return iso

  const d = new Date(Date.UTC(parts.year, parts.month, parts.day + deltaDays))

  return isoFromYmd(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate())
}

const addMonthsIso = (iso, deltaMonths) => {
  const parts = parseDateParts(iso)

  if (!parts) return iso

  const targetMonth = parts.month + deltaMonths
  const first = new Date(Date.UTC(parts.year, targetMonth, 1))
  const maxDay = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate()

  return isoFromYmd(first.getUTCFullYear(), first.getUTCMonth(), Math.min(parts.day, maxDay))
}

const ordinalSuffix = (day) => {
  if (day % 100 >= 11 && day % 100 <= 13) return 'th'

  switch (day % 10) {
    case 1: return 'st'
    case 2: return 'nd'
    case 3: return 'rd'
    default: return 'th'
  }
}

const formatPhpDate = (parts, format, locale) => {
  if (!parts) return ''

  const loc = locale || undefined
  const local = new Date(parts.year, parts.month, parts.day, parts.hour, parts.minute, parts.second)
  const intl = (options) => {
    try {
      return new Intl.DateTimeFormat(loc, options).format(local)
    } catch {
      return new Intl.DateTimeFormat('en', options).format(local)
    }
  }

  let out = ''

  for (let i = 0; i < format.length; i++) {
    const ch = format[i]

    if (ch === '\\' && i + 1 < format.length) {
      out += format[++i]
      continue
    }

    switch (ch) {
      case 'Y': out += String(parts.year).padStart(4, '0'); break
      case 'y': out += String(parts.year).slice(-2); break
      case 'm': out += pad2(parts.month + 1); break
      case 'n': out += String(parts.month + 1); break
      case 'M': out += intl({ month: 'short' }); break
      case 'F': out += intl({ month: 'long' }); break
      case 'd': out += pad2(parts.day); break
      case 'j': out += String(parts.day); break
      case 'D': out += intl({ weekday: 'short' }); break
      case 'l': out += intl({ weekday: 'long' }); break
      case 'S': out += ordinalSuffix(parts.day); break
      case 'H': out += pad2(parts.hour); break
      case 'G': out += String(parts.hour); break
      case 'h': out += pad2(parts.hour % 12 || 12); break
      case 'g': out += String(parts.hour % 12 || 12); break
      case 'i': out += pad2(parts.minute); break
      case 's': out += pad2(parts.second); break
      case 'A': out += parts.hour >= 12 ? 'PM' : 'AM'; break
      case 'a': out += parts.hour >= 12 ? 'pm' : 'am'; break
      default: out += ch
    }
  }

  return out
}

const datePartOf = (value) => {
  const parts = parseDateParts(value)

  return parts && parts.hasDate ? isoFromYmd(parts.year, parts.month, parts.day) : null
}

const emptyValueFor = (column) => {
  if (column.default !== null && column.default !== undefined) {
    return clone(column.default)
  }

  switch (column.editor) {
    case 'tags':
      return []
    case 'boolean':
      return false
    case 'priority':
      return 0
    default:
      return null
  }
}

// Boot gate. The server renders the markup hidden (`data-fg-booting`, see partials/boot.blade.php)
// because the stylesheet is lazy (x-load-css) and Alpine fills the templates only once this component
// has loaded. The grid is revealed once the stylesheet is really applied (the `--fg-css-ready`
// custom property only exists in filament-grid.css), so the raw markup is never painted.
const STYLES_TIMEOUT = 10000

const stylesReady = (el) => new Promise((resolve) => {
  const started = performance.now()
  const check = () => {
    if (getComputedStyle(el).getPropertyValue('--fg-css-ready').trim() !== '' || performance.now() - started > STYLES_TIMEOUT) {
      resolve()

      return
    }

    setTimeout(check, 30)
  }

  check()
})

// Ctrl/Cmd+S is handled once per page, by one grid: the one editing a row, else the one that has
// focus, else the first editable GridField. Grids register themselves in init() and leave in destroy().
const saveTargets = new Set()
let saveShortcutInstalled = false

const installSaveShortcut = () => {
  if (saveShortcutInstalled) return

  saveShortcutInstalled = true

  document.addEventListener('keydown', (event) => {
    if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || String(event.key).toLowerCase() !== 's') return

    const grids = [...saveTargets].filter((grid) => grid.gridEl?.isConnected)
    const target = event.target
    const modal = target?.closest?.('.fi-modal-window, [role="dialog"]:not(.fg-dialog)')

    const grid = grids.find((candidate) => candidate.edit)
      ?? grids.find((candidate) => candidate.gridEl.contains(target))
      ?? grids.find((candidate) => candidate.isField && (!modal || modal.contains(candidate.gridEl)))

    if (!grid) return
    if (modal && !modal.contains(grid.gridEl)) return

    // Always stop the browser's "Save page" dialog; the grid decides whether there is anything to save.
    event.preventDefault()
    event.stopPropagation()

    if (!event.repeat) grid.saveShortcut()
  }, true)
}

// Keep in sync with the `@media (max-width: 640px)` card rules in filament-grid.css.
const CARDS_QUERY = '(max-width: 640px)'

// Inline icons for the record-action menu. Only these three are drawn; the name has to match.
const RECORD_ACTION_ICONS = {
  view: '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"/><path fill-rule="evenodd" d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM10 5c-3.192 0-5.968 1.758-7.336 4.41a.651.651 0 0 0 0 .18C4.032 12.242 6.808 14 10 14s5.968-1.758 7.336-4.41a.651.651 0 0 0 0-.18C15.968 6.758 13.192 5 10 5Z" clip-rule="evenodd"/></svg>',
  edit: '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z"/></svg>',
  delete: '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd"/></svg>',
}

export default function filamentGrid({ config, state = undefined }) {
  // Alpine's $root resolves from the calling element, which is wrong inside the teleported overlays.
  let rootEl = null
  // Same for `$wire`: handlers inside `x-if` templates run against a scope whose element is detached
  // as soon as the template tears down, where `$wire` resolves to nothing. Keep the live reference.
  let wire = null

  return {
    config,
    state,
    columns: config.columns,
    f: config.features,
    t: config.translations,

    mode: 'rows',
    rows: [],
    groups: [],
    total: 0,
    offset: 0,
    limit: config.perPage,
    totals: {},
    loading: false,

    sort: config.defaultSort,
    facets: {
      search: [],
      filters: (config.filters || []).filter((filter) => filter.default).map((filter) => filter.name),
      groupBy: config.defaultGroup ? { column: config.defaultGroup, interval: null } : null,
    },
    searchTerm: '',
    searchActive: 0,

    selected: {},
    selectAll: false,

    edit: null,
    focusKey: null,

    prefs: { visible: {}, widths: {}, perPage: null },
    liveWidths: {},
    pinMap: {},

    popover: null,
    recordMenuKey: null,
    relation: null,
    datePicker: null,
    dialog: null,
    drag: null,
    pagerEditing: false,
    pagerInput: '',

    // True while the viewport is phone-sized and the grid opted into cards (the switch itself is pure CSS).
    cardsActive: false,

    // Horizontal overflow hint: fade while more columns sit past the right edge, and a thin bar while they overflow.
    scrollMoreX: false,
    xbar: null,

    booted: false,

    tempId: 0,
    baseRows: null,
    _baseCaptured: false,
    _commit: null,
    _searchSeq: 0,
    _searchTimer: null,
    _prefsTimer: null,
    _autosaveTimer: null,
    _commitKeeps: false,
    _shortcutBusy: false,
    _lastState: null,
    _justResized: false,
    _justReordered: false,
    _listeners: [],

    get gridEl() {
      return rootEl
    },

    init() {
      rootEl = this.$el
      wire = this.$wire
      this.loadPreferences()
      this.applyResult(config.initial || { mode: 'rows', rows: [], total: 0, offset: 0, limit: this.limit })

      // The server renders the default page size; when the user chose another one, fetch it right away.
      let pending = null

      if (!this.isField && this.prefs.perPage && this.prefs.perPage !== this.limit) {
        this.limit = this.prefs.perPage
        pending = this.reload()
      }

      if (this.isField) {
        this._lastState = JSON.stringify(this.state ?? {})
        this.$watch('state', (value) => this.onExternalState(value))
      }

      // Field and entry rows are already loaded. Apply a default filter or group before first paint.
      if (this.isLocalTools || this.hasFieldFilters) {
        this.captureBaseRows()

        if (this.facets.filters.length || this.facets.search.length || this.facets.groupBy) {
          this.applyLocalQuery()
        }
      }

      if (this.f.editable && (this.isField || this.f.autosave)) {
        saveTargets.add(this)
        installSaveShortcut()
      }

      this.listen(document, 'pointerdown', (event) => this.onDocumentPointerDown(event), true)
      this.listen(window, 'resize', () => {
        this.repositionPopovers()
        this.syncScrollHint()
      })
      this.listen(window, 'scroll', (event) => {
        if (!event.target?.closest?.('[data-fg-popover]')) this.repositionPopovers()
      }, true)
      if (this.f.cards && window.matchMedia) {
        const phone = window.matchMedia(CARDS_QUERY)

        this.cardsActive = phone.matches
        this.listen(phone, 'change', (event) => {
          this.cardsActive = event.matches
          this.syncScrollHint()
        })
      }

      this.listen(window, 'filament-grid-refresh', (event) => {
        if (!event.detail?.grid || event.detail.grid === this.config.name) this.reload()
      })

      this.reveal(pending)
    },

    // Wait for the stylesheet, the first render (and a preferred page size, if it needs a fetch), then
    // lift the boot hiding. Teleported overlays follow via `booted`.
    async reveal(pending) {
      const el = rootEl

      await Promise.all([stylesReady(el), Promise.resolve(pending).catch(() => {})])
      await this.$nextTick()
      this.syncPins()
      await this.$nextTick()

      if (!el.isConnected) return

      el.getBoundingClientRect() // commit the hidden state so the fade-in transitions
      this.booted = true
      el.removeAttribute('data-fg-booting')
      this.bindScrollHint()
    },

    destroy() {
      this.cancelAutosave()
      saveTargets.delete(this)
      this._scrollObserver?.disconnect()
      this._scrollObserver = null
      this._listeners.forEach(([target, type, handler, options]) => target.removeEventListener(type, handler, options))
      this._listeners = []
    },

    listen(target, type, handler, options = false) {
      target.addEventListener(type, handler, options)
      this._listeners.push([target, type, handler, options])
    },

    // -----------------------------------------------------------------
    // Server calls
    // -----------------------------------------------------------------

    get isField() {
      return this.config.mode === 'field'
    },

    // A read-only field or infolist entry has no fetch endpoint for its lines: the rows are already
    // in memory. Search, filters, grouping and sorting run here. A page grid, even editable(false),
    // keeps using fetch so sort and search stay on the server.
    get isLocalTools() {
      return this.isField && !this.f.editable
    },

    // Editable lines have no fetch endpoint either. Filters use the same in-memory path.
    get hasFieldFilters() {
      return this.isField && (this.config.filters || []).length > 0
    },

    call(method, args = {}) {
      if (this.isField) {
        return wire.callSchemaComponentMethod(this.config.componentKey, 'callGrid', { method, args })
      }

      return wire.callGrid(this.config.name, method, args)
    },

    params() {
      return {
        offset: this.offset,
        limit: this.limit,
        sort: this.sort,
        search: this.facets.search,
        filters: this.facets.filters,
        groupBy: this.facets.groupBy,
      }
    },

    async reload() {
      if (this.isLocalTools || this.hasFieldFilters) {
        if (!(await this.commitEdit())) return false

        this.applyLocalQuery()

        return true
      }

      if (this.isField) return false
      if (!(await this.commitEdit())) return false

      this.loading = true

      try {
        const result = await this.call('fetch', { params: this.params() })

        if (!result) return false

        this.applyResult(result)

        return true
      } finally {
        this.loading = false
      }
    },

    applyResult(result) {
      this.mode = result.mode || 'rows'
      this.total = result.total ?? 0
      this.offset = result.offset ?? 0
      this.limit = result.limit || this.limit

      if (this.mode === 'groups') {
        this.rows = []
        this.totals = result.totals || {}
        this.groups = (result.groups || []).map((group) => ({
          ...group,
          id: 'g:' + (group.key ?? '__null'),
          expanded: false,
          loading: false,
          rows: [],
          rowsTotal: group.count,
          rowsOffset: 0,
          rowsLimit: this.limit,
        }))
      } else {
        this.groups = []
        this.totals = {}
        this.rows = result.rows || []
      }

      if (!this.isField) {
        this.selected = {}
        this.selectAll = false
      }
    },

    // -----------------------------------------------------------------
    // Columns & preferences
    // -----------------------------------------------------------------

    get visibleColumns() {
      const visible = this.columns.filter((column) => this.isColumnVisible(column))
      const pins = this.pinMap || {}

      if (this.cardsActive || !Object.keys(pins).length) return visible

      const left = []
      const middle = []
      const right = []

      visible.forEach((column) => {
        const side = pins[column.name]

        if (side === 'left') left.push(column)
        else if (side === 'right') right.push(column)
        else middle.push(column)
      })

      return [...left, ...middle, ...right]
    },

    get optionalColumns() {
      return this.columns.filter((column) => column.optional)
    },

    isColumnVisible(column) {
      if (!column.optional) return true

      const preference = this.prefs.visible[column.name]

      return preference === undefined ? column.optional === 'show' : !!preference
    },

    toggleColumn(column) {
      this.prefs.visible[column.name] = !this.isColumnVisible(column)
      this.savePreferences()
    },

    get preferenceStorageKey() {
      return 'filament-grid:' + this.config.preferences.key
    },

    loadPreferences() {
      let value = null

      if (this.config.preferences.driver === 'database') {
        value = this.config.preferences.value
      } else {
        try {
          value = JSON.parse(window.localStorage.getItem(this.preferenceStorageKey) || 'null')
        } catch (error) {
          value = null
        }
      }

      this.prefs = {
        visible: { ...(value?.visible || {}) },
        widths: { ...(value?.widths || {}) },
        perPage: this.isPerPageOption(value?.perPage) ? Number(value.perPage) : null,
      }

      // Before reveal() lifts data-fg-booting, so a saved order does not flash the server order.
      if (Array.isArray(value?.order)) this.applyColumnOrder(value.order)
    },

    isPerPageOption(size) {
      return (this.config.perPageOptions || []).includes(Number(size))
    },

    // Page-size menu: the offered sizes, hidden in field mode and when a grid offers none.
    get perPageChoices() {
      return this.isField ? [] : this.config.perPageOptions || []
    },

    // Picks a page size from the pager menu: keeps the current first record in view, refetches, remembers it.
    async setPerPage(size) {
      size = Number(size)

      if (!this.isPerPageOption(size) || size === this.limit) return
      if (!(await this.commitEdit())) return

      const previous = { offset: this.offset, limit: this.limit }

      this.offset = Math.floor(this.offset / size) * size
      this.limit = size

      let loaded = false

      try {
        loaded = await this.reload()
      } finally {
        if (!loaded) {
          this.offset = previous.offset
          this.limit = previous.limit
        }
      }

      if (loaded) this.rememberPerPage(size)

      this.pagerInput = this.pagerRange
    },

    rememberPerPage(size) {
      if (!this.isPerPageOption(size) || this.prefs.perPage === size) return

      this.prefs.perPage = size
      this.savePreferences()
    },

    savePreferences() {
      clearTimeout(this._prefsTimer)

      this._prefsTimer = setTimeout(() => {
        const value = clone(this.prefs)

        if (!this.isPerPageOption(value.perPage)) delete value.perPage

        if (this.config.preferences.driver === 'database') {
          this.call('savePreferences', { value })
        } else {
          try {
            window.localStorage.setItem(this.preferenceStorageKey, JSON.stringify(value))
          } catch (error) {
            // Storage full or disabled: preferences just won't persist.
          }
        }
      }, 400)
    },

    get leadingCount() {
      return (this.f.reorderable ? 1 : 0) + (this.f.selectable ? 1 : 0)
    },

    get colspan() {
      return this.leadingCount + this.visibleColumns.length + 1
    },

    // Readable floor when the column has no configured width. Saved and in-progress drag widths win,
    // and a drag may go down to 40px (see startResize) — narrower than this floor.
    columnFloor(column) {
      switch (column.type) {
        case 'boolean':
        case 'priority':
          return 96
        case 'money':
        case 'number':
          return 120
        default:
          return 140
      }
    },

    columnWidth(column) {
      return this.prefs.widths[column.name] ?? this.liveWidths[column.name] ?? column.width ?? this.columnFloor(column)
    },

    get tableStyle() {
      const widths = this.visibleColumns.map((column) => this.columnWidth(column))

      if (widths.length === 0) return 'width: 100%'

      const fixed = (this.f.reorderable ? 28 : 0) + (this.f.selectable ? 40 : 0) + 40

      return `width: ${widths.reduce((sum, width) => sum + width, 0) + fixed}px; min-width: 100%`
    },

    bindScrollHint() {
      const scroller = this.gridEl?.querySelector('.fg-scroll')

      if (!scroller || this._scrollHint) return

      this._scrollHint = true
      this.listen(scroller, 'scroll', () => this.syncScrollHint(), { passive: true })
      // overflow-x is hidden so the native horizontal bar cannot stack on .fg-xbar.
      // Trackpad and shift-wheel still move the columns.
      this.listen(scroller, 'wheel', (event) => {
        const max = scroller.scrollWidth - scroller.clientWidth

        if (max <= 1 || this.cardsActive) return

        const horizontal = event.shiftKey || Math.abs(event.deltaX) > Math.abs(event.deltaY)

        if (!horizontal) return

        const scale = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? scroller.clientWidth : 1
        const delta = (event.shiftKey ? (event.deltaY || event.deltaX) : event.deltaX) * scale

        if (!delta) return

        scroller.scrollLeft = Math.min(max, Math.max(0, scroller.scrollLeft + delta))
        event.preventDefault()
      }, { passive: false })

      if (window.ResizeObserver) {
        this._scrollObserver = new ResizeObserver(() => this.syncScrollHint())
        this._scrollObserver.observe(scroller)

        const table = scroller.querySelector('.fg-table')

        if (table) this._scrollObserver.observe(table)
      }

      this.syncScrollHint()
      requestAnimationFrame(() => this.syncScrollHint())
    },

    // The table's min width is the sum of the column floors, so a narrow frame scrolls instead of
    // squeezing text. The thin bar under the rows stays visible for that overflow; the native
    // vertical bar is unchanged (thumb only while hovered or focused).
    syncScrollHint() {
      const scroller = this.gridEl?.querySelector('.fg-scroll')

      if (!scroller) return

      this.syncPins()

      const max = scroller.scrollWidth - scroller.clientWidth
      const overflowX = max > 1
      const more = overflowX && scroller.scrollLeft < max - 1

      if (this.scrollMoreX !== more) this.scrollMoreX = more

      if (!overflowX || this.cardsActive) {
        if (this.xbar) this.xbar = null

        return
      }

      const bar = this.gridEl.querySelector('.fg-xbar')
      const track = bar && bar.clientWidth > 0 ? bar.clientWidth : scroller.clientWidth
      const thumb = Math.max(28, Math.round((track / scroller.scrollWidth) * track))
      const offset = Math.round((scroller.scrollLeft / max) * Math.max(0, track - thumb))
      const value = Math.round((scroller.scrollLeft / max) * 100)

      if (!this.xbar || this.xbar.thumb !== thumb || this.xbar.offset !== offset || this.xbar.value !== value) {
        this.xbar = { thumb, offset, value }
      }
    },

    startXBar(event) {
      const scroller = this.gridEl?.querySelector('.fg-scroll')

      if (!scroller || !this.xbar) return

      event.preventDefault()
      event.stopPropagation()

      const track = event.currentTarget
      const rect = track.getBoundingClientRect()
      const thumb = this.xbar.thumb
      const local = event.clientX - rect.left
      const onThumb = local >= this.xbar.offset && local <= this.xbar.offset + thumb
      const grab = onThumb ? local - this.xbar.offset : thumb / 2

      const move = (moveEvent) => {
        const limit = scroller.scrollWidth - scroller.clientWidth
        const room = rect.width - thumb
        const x = moveEvent.clientX - rect.left - grab

        scroller.scrollLeft = room > 0 ? Math.min(limit, Math.max(0, (x / room) * limit)) : 0
      }

      move(event)
      track.setPointerCapture?.(event.pointerId)

      const up = () => {
        track.removeEventListener('pointermove', move)
        track.removeEventListener('pointerup', up)
        track.removeEventListener('pointercancel', up)
      }

      track.addEventListener('pointermove', move)
      track.addEventListener('pointerup', up)
      track.addEventListener('pointercancel', up)
    },

    startResize(event, column) {
      event.preventDefault()
      event.stopPropagation()

      const th = event.target.closest('th')
      const startX = event.clientX
      const startWidth = th.getBoundingClientRect().width

      this.gridEl.querySelectorAll('thead th[data-fg-column]').forEach((cell) => {
        const name = cell.dataset.fgColumn

        if (this.prefs.widths[name] === undefined) {
          this.liveWidths[name] = Math.round(cell.getBoundingClientRect().width)
        }
      })

      const handle = event.target
      handle.setPointerCapture?.(event.pointerId)
      this.gridEl.classList.add('fg-is-resizing')

      const move = (moveEvent) => {
        this.prefs.widths[column.name] = Math.max(40, Math.round(startWidth + moveEvent.clientX - startX))
      }

      const up = () => {
        handle.removeEventListener('pointermove', move)
        handle.removeEventListener('pointerup', up)
        handle.removeEventListener('pointercancel', up)
        this.gridEl.classList.remove('fg-is-resizing')
        this._justResized = true
        setTimeout(() => (this._justResized = false), 0)
        this.savePreferences()
      }

      handle.addEventListener('pointermove', move)
      handle.addEventListener('pointerup', up)
      handle.addEventListener('pointercancel', up)
    },

    // Drag a header to reorder columns. The resize handle stops the event, so a resize never starts a reorder.
    startColumnReorder(event, column) {
      if (event.button !== 0 || event.target.closest('.fg-resizer') || this.gridEl.classList.contains('fg-is-resizing')) return

      const handle = event.currentTarget

      event.preventDefault()
      handle.setPointerCapture?.(event.pointerId)

      const startX = event.clientX
      const startY = event.clientY
      let dragging = false

      const headers = () => [...this.gridEl.querySelectorAll('thead th[data-fg-column]')]

      const move = (moveEvent) => {
        if (!dragging) {
          if (Math.hypot(moveEvent.clientX - startX, moveEvent.clientY - startY) < 5) return

          dragging = true
          this.gridEl.classList.add('fg-is-reordering')
          handle.classList.add('fg-col-dragging')
        }

        headers().forEach((cell) => cell.classList.remove('fg-col-drop'))

        const target = headers().find((cell) => {
          const rect = cell.getBoundingClientRect()

          return moveEvent.clientX < rect.left + rect.width / 2
        })

        ;(target || headers().at(-1))?.classList.add('fg-col-drop')
      }

      const up = (upEvent) => {
        handle.removeEventListener('pointermove', move)
        handle.removeEventListener('pointerup', up)
        handle.removeEventListener('pointercancel', up)
        headers().forEach((cell) => cell.classList.remove('fg-col-drop'))
        handle.classList.remove('fg-col-dragging')
        this.gridEl.classList.remove('fg-is-reordering')

        if (!dragging) return

        this._justReordered = true
        setTimeout(() => (this._justReordered = false), 0)

        let before = null

        for (const cell of headers()) {
          if (cell.dataset.fgColumn === column.name) continue

          const rect = cell.getBoundingClientRect()

          if (upEvent.clientX < rect.left + rect.width / 2) {
            before = cell.dataset.fgColumn

            break
          }
        }

        this.moveVisibleColumn(column.name, before)
      }

      handle.addEventListener('pointermove', move)
      handle.addEventListener('pointerup', up)
      handle.addEventListener('pointercancel', up)
    },

    moveVisibleColumn(name, beforeName) {
      const display = this.visibleColumns.map((column) => column.name).filter((columnName) => columnName !== name)
      const index = beforeName == null ? display.length : display.indexOf(beforeName)

      if (index < 0) return

      display.splice(index, 0, name)

      const current = this.visibleColumns.map((column) => column.name)

      if (display.join('\0') === current.join('\0')) return

      const next = display

      const byName = new Map(this.columns.map((column) => [column.name, column]))
      const queue = next.map((columnName) => byName.get(columnName)).filter(Boolean)
      let cursor = 0
      const merged = this.columns.map((column) => (this.isColumnVisible(column) ? queue[cursor++] : column))

      this.columns = merged
      this.prefs.order = merged.map((column) => column.name)
      this.savePreferences()
      this.syncPins()
    },

    applyColumnOrder(order) {
      if (!Array.isArray(order) || !order.length) return

      const byName = new Map(this.columns.map((column) => [column.name, column]))
      const next = []
      const seen = new Set()

      order.forEach((name) => {
        if (typeof name !== 'string' || !byName.has(name) || seen.has(name)) return

        next.push(byName.get(name))
        seen.add(name)
      })

      this.columns.forEach((column) => {
        if (!seen.has(column.name)) next.push(column)
      })

      this.columns = next
      this.prefs.order = next.map((column) => column.name)
    },

    // Which configured pins actually stick. Extra pins stay in normal flow once they would eat the scrollport.
    syncPins() {
      if (this.cardsActive) {
        if (Object.keys(this.pinMap).length) this.pinMap = {}

        return
      }

      const scroller = this.gridEl?.querySelector('.fg-scroll')
      const frame = scroller?.clientWidth || 0

      if (frame <= 0) return

      const minPort = 120
      let used = (this.f.reorderable ? 28 : 0) + (this.f.selectable ? 40 : 0) + 40
      const next = {}
      const columns = this.columns.filter((column) => this.isColumnVisible(column))

      for (const column of columns) {
        if (column.pin !== 'left') continue

        const width = this.columnWidth(column)

        if (used + width > frame - minPort) break

        next[column.name] = 'left'
        used += width
      }

      const right = columns.filter((column) => column.pin === 'right')

      for (let index = right.length - 1; index >= 0; index--) {
        const width = this.columnWidth(right[index])

        if (used + width > frame - minPort) break

        next[right[index].name] = 'right'
        used += width
      }

      if (JSON.stringify(next) !== JSON.stringify(this.pinMap)) this.pinMap = next
    },

    get hasLeftPin() {
      return !this.cardsActive && Object.values(this.pinMap).includes('left')
    },

    get hasRightPin() {
      return !this.cardsActive && Object.values(this.pinMap).includes('right')
    },

    pinClass(column) {
      const side = this.cardsActive ? null : this.pinMap?.[column.name]

      return {
        'fg-pin': !!side,
        'fg-pin-left': side === 'left',
        'fg-pin-right': side === 'right',
      }
    },

    pinOffset(column) {
      const side = this.cardsActive ? null : this.pinMap?.[column.name]

      if (!side) return null

      if (side === 'left') {
        let offset = (this.f.reorderable ? 28 : 0) + (this.f.selectable ? 40 : 0)

        for (const other of this.visibleColumns) {
          if (other.name === column.name) break
          if (this.pinMap[other.name] === 'left') offset += this.columnWidth(other)
        }

        return offset
      }

      let offset = 40
      const columns = this.visibleColumns

      for (let index = columns.length - 1; index >= 0; index--) {
        if (columns[index].name === column.name) break
        if (this.pinMap[columns[index].name] === 'right') offset += this.columnWidth(columns[index])
      }

      return offset
    },

    pinStyle(column) {
      const side = this.cardsActive ? null : this.pinMap?.[column.name]
      const offset = side ? this.pinOffset(column) : null

      if (!side || offset == null) return null

      return side === 'left' ? `left:${offset}px` : `right:${offset}px`
    },

    leadingPinClass(slot) {
      if (slot === 'trailing') {
        return { 'fg-pin': this.hasRightPin, 'fg-pin-right': this.hasRightPin }
      }

      return { 'fg-pin': this.hasLeftPin, 'fg-pin-left': this.hasLeftPin }
    },

    leadingPinStyle(slot) {
      if (slot === 'trailing') return this.hasRightPin ? 'right:0px' : null
      if (!this.hasLeftPin) return null
      if (slot === 'check' && this.f.reorderable) return 'left:28px'

      return 'left:0px'
    },

    // -----------------------------------------------------------------
    // Sorting, paging
    // -----------------------------------------------------------------

    isSortedBy(column) {
      return this.sort?.column === column.name
    },

    // -----------------------------------------------------------------
    // Mobile cards (CSS restyles the same rows; these only decide roles and the phone-only controls)
    // -----------------------------------------------------------------

    // The card heading: the configured column when it is shown, else the first visible text-like column.
    get cardTitleName() {
      const visible = this.visibleColumns
      const chosen = this.f.cardTitle && visible.find((column) => column.name === this.f.cardTitle)
      const fallback = visible.find((column) => ['text', 'badge', 'belongs_to'].includes(column.type) && !column.cardHidden)

      return (chosen || fallback)?.name ?? null
    },

    get sortableColumns() {
      if (this.isField && !this.isLocalTools) return []

      return this.visibleColumns.filter((column) => column.sortable)
    },

    get hasCardBar() {
      return !!this.f.cards && ((!this.isField && this.f.selectable) || this.sortableColumns.length > 0 || this.optionalColumns.length > 0)
    },

    // `column:direction` of the current sort when the phone sort menu offers it, else '' (the grid's default order).
    get cardSortValue() {
      const value = this.sort ? `${this.sort.column}:${this.sort.direction}` : ''

      return this.sortableColumns.some((column) => ['asc', 'desc'].some((direction) => value === `${column.name}:${direction}`)) ? value : ''
    },

    async setCardSort(value) {
      const [column, direction] = String(value || '').split(':')

      this.sort = column ? { column, direction: direction === 'desc' ? 'desc' : 'asc' } : this.config.defaultSort
      await this.reload()
    },

    // A tap on the card's padding (not on a cell) counts as a tap on the card.
    onCardClick(event, row) {
      if (!this.cardsActive || event.target !== event.currentTarget) return

      const column = this.editableColumns(row)[0] ?? this.visibleColumns.find((candidate) => candidate.name === this.cardTitleName) ?? this.visibleColumns[0]

      if (column) this.onCellClick(event, row, column)
    },

    async onHeaderClick(column) {
      if (this._justResized || this._justReordered || !column.sortable) return
      if (this.isField && !this.isLocalTools) return

      const direction = this.isSortedBy(column) && this.sort.direction === 'asc' ? 'desc' : 'asc'
      this.sort = { column: column.name, direction }
      await this.reload()
    },

    get pagerRange() {
      if (this.total === 0) return '0'

      const end = Math.min(this.offset + this.limit, this.total)

      return end - this.offset === 1 ? String(this.offset + 1) : `${this.offset + 1}-${end}`
    },

    get showPager() {
      return !this.isField && this.total > 0
    },

    async pageNext() {
      this.offset = this.offset + this.limit >= this.total ? 0 : this.offset + this.limit
      await this.reload()
    },

    async pagePrevious() {
      if (this.offset <= 0) this.offset = Math.floor((this.total - 1) / this.limit) * this.limit
      else this.offset = Math.max(0, this.offset - this.limit)

      await this.reload()
    },

    get pagerEl() {
      return this.gridEl?.querySelector('[data-fg-pager-input]')
    },

    // "20", "1-20" (also "1 - 20", "1:20") -> { offset, limit }, or null when it is not a usable range.
    parsePagerInput(value) {
      const match = String(value ?? '').trim().match(/^(\d+)\s*(?:[-\u2013:]\s*(\d+))?$/)

      if (!match) return null

      const start = parseInt(match[1], 10)
      const end = match[2] === undefined ? start : parseInt(match[2], 10)

      if (start < 1 || end < start || start > this.total) return null

      return { offset: start - 1, limit: Math.min(500, end - start + 1) }
    },

    get pagerInvalid() {
      return this.pagerEditing && this.parsePagerInput(this.pagerInput) === null
    },

    editPager() {
      if (this.pagerEditing) return

      this.pagerInput = this.pagerRange
      this.pagerEditing = true
      this.$nextTick(() => {
        this.pagerEl?.focus()
        this.pagerEl?.select()
      })
    },

    cancelPager() {
      if (!this.pagerEditing) return

      this.pagerEditing = false
      this.pagerInput = this.pagerRange
      this.gridEl?.querySelector('[data-fg-pager-range]')?.focus({ preventScroll: true })
    },

    // Runs on Enter and on blur. The value is read and the editor closed before anything async, so the second
    // trigger (blur when the input hides) is a no-op.
    async applyPager() {
      if (!this.pagerEditing) return

      const range = this.parsePagerInput(this.pagerInput)

      this.pagerEditing = false
      this.pagerInput = this.pagerRange

      if (!range || (range.offset === this.offset && range.limit === this.limit)) return
      if (!(await this.commitEdit())) return

      const previous = { offset: this.offset, limit: this.limit }

      this.offset = range.offset
      this.limit = range.limit

      let loaded = false

      try {
        loaded = await this.reload()
      } finally {
        if (!loaded) {
          this.offset = previous.offset
          this.limit = previous.limit
        }
      }

      // A typed window length is remembered only when it is one of the offered page sizes.
      if (loaded && this.limit === range.limit) this.rememberPerPage(range.limit)

      this.pagerInput = this.pagerRange
    },

    // -----------------------------------------------------------------
    // Search panel (facets, filters, group by)
    // -----------------------------------------------------------------

    get searchableColumns() {
      return this.columns.filter((column) => column.searchable)
    },

    get hasSearchPanel() {
      if (this.isField && this.f.editable) return (this.config.filters || []).length > 0
      if (this.isField && !this.isLocalTools) return false

      return this.searchableColumns.length > 0 || (this.config.filters || []).length > 0 || (this.config.groupables || []).length > 0
    },

    get hasToolbar() {
      if (!this.isField) return true

      return this.hasSearchPanel
    },

    get facetChips() {
      const chips = []

      this.facets.search.forEach((facet) => {
        const column = this.columns.find((candidate) => candidate.name === facet.column)

        chips.push({ id: 'search:' + facet.column, kind: 'search', label: column?.label ?? facet.column, values: facet.terms })
      })

      this.filterGroups.forEach((group) => {
        const active = group.filters.filter((filter) => this.facets.filters.includes(filter.name))

        if (active.length) {
          chips.push({
            id: 'filters:' + group.name,
            kind: 'filters',
            names: active.map((filter) => filter.name),
            label: null,
            values: active.map((filter) => filter.label),
          })
        }
      })

      if (this.facets.groupBy) {
        const groupable = (this.config.groupables || []).find((item) => item.column === this.facets.groupBy.column)
        const interval = groupable?.intervals?.find((item) => item.value === this.facets.groupBy.interval)

        chips.push({
          id: 'groupBy',
          kind: 'groupBy',
          label: null,
          values: [groupable ? groupable.label + (interval ? ': ' + interval.label : '') : this.facets.groupBy.column],
        })
      }

      return chips
    },

    async removeFacet(chip) {
      if (!(await this.commitEdit())) return

      if (chip.kind === 'search') {
        this.facets.search = this.facets.search.filter((facet) => 'search:' + facet.column !== chip.id)
      } else if (chip.kind === 'filters') {
        const names = chip.names || []
        this.facets.filters = names.length ? this.facets.filters.filter((name) => !names.includes(name)) : []
      } else {
        this.facets.groupBy = null
      }

      this.offset = 0
      await this.reload()
    },

    onSearchInput(event) {
      this.searchActive = 0

      if (this.searchTerm.trim() && this.searchableColumns.length) {
        this.openPopover('search', event.target.closest('.fg-search'))
      } else if (this.popover?.type === 'search') {
        this.closePopover()
      }
    },

    async onSearchKeydown(event) {
      if (event.key === 'Backspace' && this.searchTerm === '' && this.facetChips.length) {
        event.preventDefault()
        await this.removeFacet(this.facetChips[this.facetChips.length - 1])

        return
      }

      if (this.popover?.type !== 'search') {
        if (event.key === 'Enter' && this.searchTerm.trim()) {
          event.preventDefault()
          await this.addSearchFacet(this.searchableColumns[0])
        }

        return
      }

      if (event.key === 'ArrowDown') {
        event.preventDefault()
        this.searchActive = (this.searchActive + 1) % this.searchableColumns.length
      } else if (event.key === 'ArrowUp') {
        event.preventDefault()
        this.searchActive = (this.searchActive - 1 + this.searchableColumns.length) % this.searchableColumns.length
      } else if (event.key === 'Enter') {
        event.preventDefault()
        await this.addSearchFacet(this.searchableColumns[this.searchActive])
      } else if (event.key === 'Escape') {
        this.closePopover()
      }
    },

    async addSearchFacet(column) {
      const term = this.searchTerm.trim()

      if (!column || !term) return

      const existing = this.facets.search.find((facet) => facet.column === column.name)

      if (existing) {
        if (!existing.terms.includes(term)) existing.terms.push(term)
      } else {
        this.facets.search.push({ column: column.name, terms: [term] })
      }

      this.searchTerm = ''
      this.closePopover()
      this.offset = 0
      await this.reload()
    },

    searchForLabel(column) {
      return this.t.search_for.replace(':column', column.label).replace(':term', this.searchTerm.trim())
    },

    isFilterActive(filter) {
      return this.facets.filters.includes(filter.name)
    },

    async toggleFilter(filter) {
      if (!(await this.commitEdit())) return

      this.facets.filters = this.isFilterActive(filter)
        ? this.facets.filters.filter((name) => name !== filter.name)
        : [...this.facets.filters, filter.name]
      this.offset = 0
      await this.reload()
    },

    get filterGroups() {
      const groups = []

      ;(this.config.filters || []).forEach((filter) => {
        let group = groups.find((candidate) => candidate.name === filter.group)

        if (!group) {
          group = { name: filter.group, filters: [] }
          groups.push(group)
        }

        group.filters.push(filter)
      })

      return groups
    },

    isGroupedBy(groupable, interval = null) {
      if (this.facets.groupBy?.column !== groupable.column) return false

      return interval === null || (this.facets.groupBy.interval ?? groupable.intervals?.[0]?.value) === interval
    },

    async toggleGroupBy(groupable, interval = null) {
      if (!(await this.commitEdit())) return

      this.facets.groupBy = this.isGroupedBy(groupable, interval) ? null : { column: groupable.column, interval }
      this.offset = 0
      await this.reload()
    },

    // -----------------------------------------------------------------
    // In-memory search, filter, group and sort (read-only field / entry)
    // -----------------------------------------------------------------

    captureBaseRows() {
      if (this._baseCaptured) return

      this.baseRows = this.rows.slice()
      this._baseCaptured = true
    },

    applyLocalQuery() {
      this.captureBaseRows()

      const filtering = (this.facets.filters || []).length || (this.facets.search || []).length || this.facets.groupBy

      if (!filtering) {
        this.mode = 'rows'
        this.groups = []
        this.rows = this.baseRows
        this.total = this.baseRows.length
        this.offset = 0
        this.totals = this.summarizeRows(this.baseRows)

        return
      }

      const matched = (this.baseRows || []).filter((row) => this.rowMatchesLocal(row))
      const sorted = this.sortLocalRows(matched)
      const groupBy = this.facets.groupBy
      const column = groupBy ? this.columns.find((candidate) => candidate.name === groupBy.column) : null

      if (groupBy && column) {
        this.applyLocalGroups(sorted, column, groupBy.interval || null)

        return
      }

      this.mode = 'rows'
      this.groups = []
      this.rows = sorted
      this.total = sorted.length
      this.offset = 0
      this.totals = this.summarizeRows(sorted)
    },

    rowMatchesLocal(row) {
      for (const facet of this.facets.search) {
        const terms = (facet.terms || []).map((term) => String(term).trim().toLowerCase()).filter(Boolean)

        if (!terms.length) continue

        const haystack = this.localHaystack(row, facet.column)

        if (!terms.some((term) => haystack.includes(term))) return false
      }

      return this.rowMatchesFilters(row)
    },

    rowMatchesFilters(row) {
      const active = this.facets.filters || []

      if (!active.length) return true

      // A row being edited stays on screen so toggling a filter cannot drop the draft.
      if (this.edit && this.edit.key === row.key) return true

      // Lines created in the browser have not been tagged by the server yet.
      if (!Object.prototype.hasOwnProperty.call(row, 'matchedFilters')) return true

      const matched = new Set(row.matchedFilters || [])

      for (const group of this.filterGroups) {
        const names = group.filters.map((filter) => filter.name).filter((name) => active.includes(name))

        if (names.length && !names.some((name) => matched.has(name))) return false
      }

      return true
    },

    localHaystack(row, columnName) {
      const parts = []

      const push = (value) => {
        if (value == null || value === '') return

        if (Array.isArray(value)) {
          value.forEach(push)

          return
        }

        parts.push(String(value))
      }

      push(row.values?.[columnName])
      push(row.labels?.[columnName])

      const html = row.cells?.[columnName]

      if (html) push(String(html).replace(/<[^>]*>/g, ' '))

      return parts.join(' ').toLowerCase()
    },

    sortLocalRows(rows) {
      const sort = this.sort

      if (!sort?.column || sort.column === '__sequence') return rows.slice()

      const column = this.columns.find((candidate) => candidate.name === sort.column)

      if (!column?.sortable) return rows.slice()

      const direction = sort.direction === 'desc' ? -1 : 1

      return rows.slice().sort((a, b) => {
        const av = this.localSortValue(a, column)
        const bv = this.localSortValue(b, column)

        if (av == null && bv == null) return 0
        if (av == null) return 1
        if (bv == null) return -1

        const cmp = typeof av === 'number' && typeof bv === 'number'
          ? av - bv
          : String(av).localeCompare(String(bv), undefined, { numeric: true, sensitivity: 'base' })

        return direction * cmp
      })
    },

    localSortValue(row, column) {
      const raw = row.values?.[column.name]

      if (['number', 'money', 'progress'].includes(column.type) || column.align === 'end') {
        const numeric = parseNumber(raw, column.format?.locale)

        if (Number.isFinite(numeric)) return numeric
      }

      const label = row.labels?.[column.name]

      if (typeof label === 'string' && label !== '') return label
      if (raw == null || raw === '') return null
      if (Array.isArray(raw)) return raw.join(' ')

      return String(raw)
    },

    applyLocalGroups(rows, column, interval) {
      const buckets = new Map()

      for (const row of rows) {
        const key = this.localGroupKey(row, column, interval)
        const id = key ?? '__null'

        if (!buckets.has(id)) buckets.set(id, { key, rows: [] })

        buckets.get(id).rows.push(row)
      }

      const direction = this.sort?.column === column.name && this.sort.direction === 'desc' ? -1 : 1
      const groups = [...buckets.values()].map((bucket) => ({
        key: bucket.key == null ? null : String(bucket.key),
        label: this.localGroupLabel(bucket.rows[0], column, bucket.key, interval),
        count: bucket.rows.length,
        aggregates: this.summarizeRows(bucket.rows),
        id: 'g:' + (bucket.key ?? '__null'),
        expanded: false,
        loading: false,
        local: true,
        allRows: bucket.rows,
        rows: bucket.rows,
        rowsTotal: bucket.rows.length,
        rowsOffset: 0,
        rowsLimit: Math.max(bucket.rows.length, 1),
      }))

      groups.sort((a, b) => {
        if (a.key == null && b.key == null) return 0
        if (a.key == null) return 1
        if (b.key == null) return -1

        return direction * String(a.label).localeCompare(String(b.label), undefined, { numeric: true, sensitivity: 'base' })
      })

      this.mode = 'groups'
      this.total = groups.length
      this.offset = 0
      this.rows = rows
      this.groups = groups
      this.totals = this.summarizeRows(rows)
    },

    localGroupKey(row, column, interval) {
      const value = row.values?.[column.name]

      if (value == null || value === '') return null

      if (interval) {
        const parts = parseDateParts(value)

        if (parts?.hasDate) {
          if (interval === 'year') return String(parts.year)
          if (interval === 'month') return `${parts.year}-${pad2(parts.month + 1)}`
          if (interval === 'day') return `${parts.year}-${pad2(parts.month + 1)}-${pad2(parts.day)}`
        }
      }

      if (Array.isArray(value)) return value.join(',')

      return String(value)
    },

    localGroupLabel(row, column, key, interval) {
      if (key == null || key === '') return this.t.none

      if (!interval) {
        const label = row.labels?.[column.name]

        if (typeof label === 'string' && label) return label

        const html = row.cells?.[column.name]

        if (html) {
          const text = String(html).replace(/<[^>]*>/g, '').trim()

          if (text) return text
        }
      }

      return String(key)
    },

    summarizeRows(rows) {
      const totals = {}

      for (const column of this.columns) {
        if (!column.aggregate) continue

        const values = rows
          .map((row) => parseNumber(row.values?.[column.name], column.format?.locale))
          .filter((value) => Number.isFinite(value))

        if (!values.length) {
          totals[column.name] = column.aggregate === 'sum' ? 0 : null

          continue
        }

        let sum = 0
        let min = values[0]
        let max = values[0]

        for (const value of values) {
          sum += value
          if (value < min) min = value
          if (value > max) max = value
        }

        if (column.aggregate === 'avg') totals[column.name] = sum / values.length
        else if (column.aggregate === 'min') totals[column.name] = min
        else if (column.aggregate === 'max') totals[column.name] = max
        else totals[column.name] = sum
      }

      return totals
    },

    // -----------------------------------------------------------------
    // Groups
    // -----------------------------------------------------------------

    get sections() {
      if (this.mode === 'groups') {
        return this.groups.map((group) => ({ id: group.id, group, rows: group.expanded ? group.rows : [] }))
      }

      return [{ id: 'rows', group: null, rows: this.rows }]
    },

    get groupLabelSpan() {
      const index = this.visibleColumns.findIndex((column) => column.aggregate)

      return index === -1 ? this.visibleColumns.length : Math.max(1, index)
    },

    async toggleGroup(group) {
      if (!(await this.commitEdit())) return

      if (group.expanded) {
        group.expanded = false

        return
      }

      if (group.local) {
        group.expanded = true

        return
      }

      await this.loadGroupRows(group, 0)
      group.expanded = true
    },

    async loadGroupRows(group, offset) {
      if (group.local) {
        const all = group.allRows || []
        const limit = group.rowsLimit || all.length || 1
        const start = Math.max(0, offset)

        group.rows = all.slice(start, start + limit)
        group.rowsTotal = all.length
        group.rowsOffset = start

        return
      }

      group.loading = true

      try {
        const result = await this.call('fetchGroup', { params: this.params(), group: group.key, offset })

        group.rows = result.rows || []
        group.rowsTotal = result.total ?? group.count
        group.rowsOffset = result.offset ?? 0
        group.rowsLimit = result.limit || group.rowsLimit
      } finally {
        group.loading = false
      }
    },

    async groupPage(group, direction) {
      if (!(await this.commitEdit())) return

      let offset = group.rowsOffset + direction * group.rowsLimit

      if (offset >= group.rowsTotal) offset = 0
      if (offset < 0) offset = Math.floor((group.rowsTotal - 1) / group.rowsLimit) * group.rowsLimit

      await this.loadGroupRows(group, offset)
    },

    groupPagerLabel(group) {
      const end = Math.min(group.rowsOffset + group.rowsLimit, group.rowsTotal)

      return `${group.rowsOffset + 1}-${end} / ${group.rowsTotal}`
    },

    // -----------------------------------------------------------------
    // Rows lookup
    // -----------------------------------------------------------------

    get loadedRows() {
      return this.mode === 'groups' ? this.groups.flatMap((group) => group.rows) : this.rows
    },

    get recordCount() {
      return this.mode === 'groups' ? this.groups.reduce((sum, group) => sum + group.count, 0) : this.total
    },

    listOf(key) {
      if (this.mode === 'groups') {
        return this.groups.find((group) => group.rows.some((row) => row.key === key))?.rows ?? null
      }

      return this.rows
    },

    groupOf(key) {
      return this.mode === 'groups' ? this.groups.find((group) => group.rows.some((row) => row.key === key)) ?? null : null
    },

    findRow(key) {
      return this.listOf(key)?.find((row) => row.key === key) ?? null
    },

    replaceRow(key, row) {
      const list = this.listOf(key)

      if (!list) return

      const index = list.findIndex((candidate) => candidate.key === key)

      if (index !== -1) list.splice(index, 1, row)

      this.rememberBaseRow(key, row)
    },

    removeRow(key) {
      const list = this.listOf(key)

      if (!list) return

      const index = list.findIndex((candidate) => candidate.key === key)

      if (index !== -1) list.splice(index, 1)

      this.forgetBaseRow(key)
    },

    rememberBaseRow(key, row) {
      if (!this.baseRows || this.baseRows === this.rows) return

      const index = this.baseRows.findIndex((candidate) => candidate.key === key)

      if (index === -1) this.baseRows.push(row)
      else this.baseRows.splice(index, 1, row)
    },

    forgetBaseRow(key) {
      if (!this.baseRows) return

      const index = this.baseRows.findIndex((candidate) => candidate.key === key)

      if (index !== -1) this.baseRows.splice(index, 1)
    },

    rowEl(key) {
      return this.gridEl.querySelector(`tr[data-fg-row="${escapeSelector(key)}"]`)
    },

    // -----------------------------------------------------------------
    // Selection & bulk actions
    // -----------------------------------------------------------------

    isSelected(row) {
      return this.selectAll || !!this.selected[row.key]
    },

    toggleRow(row) {
      if (this.selectAll) {
        this.selectAll = false
        this.selected = {}
        this.loadedRows.forEach((candidate) => {
          if (candidate.key !== row.key) this.selected[candidate.key] = true
        })

        return
      }

      if (this.selected[row.key]) {
        delete this.selected[row.key]
      } else {
        this.selected[row.key] = true
      }
    },

    get selectedKeys() {
      return Object.keys(this.selected).filter((key) => this.selected[key])
    },

    get selectionCount() {
      return this.selectAll ? this.recordCount : this.selectedKeys.length
    },

    get allLoadedSelected() {
      const rows = this.loadedRows.filter((row) => !row.__new)

      return rows.length > 0 && rows.every((row) => this.isSelected(row))
    },

    get someLoadedSelected() {
      return !this.allLoadedSelected && this.selectionCount > 0
    },

    toggleAllLoaded() {
      if (this.allLoadedSelected) {
        this.clearSelection()

        return
      }

      this.loadedRows.forEach((row) => {
        if (!row.__new) this.selected[row.key] = true
      })
    },

    selectAllRecords() {
      this.selectAll = true
    },

    clearSelection() {
      this.selected = {}
      this.selectAll = false
    },

    selectionPayload() {
      return this.selectAll ? { all: true, params: this.params() } : { keys: this.selectedKeys }
    },

    async runBulkAction(action) {
      this.closePopover()

      if (!(await this.commitEdit())) return

      const selection = this.selectionPayload()

      if (action.confirm) {
        let body = null

        if (action.confirm.hasDescription) {
          const prepared = await this.call('prepareBulkAction', { action: action.name, selection })

          if (!prepared?.ok) return

          body = prepared.description
        }

        if (!(await this.confirm({ title: action.confirm.heading, body, confirmLabel: action.label, color: action.color }))) return
      }

      const result = await this.call('runBulkAction', { action: action.name, selection })

      if (result?.ok) {
        this.clearSelection()
        await this.reload()
      }
    },

    // -----------------------------------------------------------------
    // Record actions
    // -----------------------------------------------------------------

    showOpenIcon(row) {
      if (this.isField || !this.f.editable || !row.url) return false

      return !(row.actions || []).some((action) => action.url && action.url === row.url)
    },

    openRecordMenu(event, row) {
      if (this.popover?.type === 'record' && this.recordMenuKey === row.key) {
        this.closePopover()
        this.recordMenuKey = null

        return
      }

      this.recordMenuKey = row.key
      this.openPopover('record', event.currentTarget, 'end')
    },

    get recordMenuActions() {
      return this.findRow(this.recordMenuKey)?.actions || []
    },

    actionIcon(action) {
      const icon = String(action?.icon || action?.name || '').toLowerCase()

      if (/(trash|delete)/.test(icon)) return 'delete'
      if (/(pencil|edit)/.test(icon)) return 'edit'
      if (/(eye|view)/.test(icon)) return 'view'

      return null
    },

    actionIconSvg(action) {
      return RECORD_ACTION_ICONS[this.actionIcon(action)] || ''
    },

    async runRecordAction(action) {
      const row = this.findRow(this.recordMenuKey)

      this.closePopover()

      if (!row || !action || action.url) return
      if (!(await this.commitEdit())) return

      if (action.confirm) {
        const confirmed = await this.confirm({
          title: action.confirm.heading,
          body: action.confirm.description || null,
          confirmLabel: action.label,
          color: action.color,
        })

        if (!confirmed) return
      }

      const result = await this.call('recordAction', { action: action.name, key: row.key })

      if (result?.ok) await this.reload()
    },

    // -----------------------------------------------------------------
    // Editing
    // -----------------------------------------------------------------

    canEditRow(row) {
      return !!this.f.editable && row.editable !== false
    },

    isColumnEditable(row, column) {
      return this.canEditRow(row) && !column.readonly && !(row.readonly || []).includes(column.name)
    },

    editableColumns(row) {
      return this.visibleColumns.filter((column) => this.isColumnEditable(row, column))
    },

    isEditing(row) {
      return this.edit?.key === row.key
    },

    isCellEditing(row, column) {
      return this.isEditing(row) && this.isColumnEditable(row, column) && (!this.edit.multi || this.edit.column === column.name)
    },

    cellValue(row, column) {
      return this.isEditing(row) ? this.edit.draft[column.name] : row.values[column.name]
    },

    isDirty(edit = this.edit) {
      if (!edit) return false

      // Multi-edit writes to rows other than the one shown, so "unchanged on this row" is not "nothing to do".
      if (edit.multi) return edit.touched

      return !same(edit.draft, edit.original)
    },

    startEdit(row, columnName = null, select = false, { openPicker = false } = {}) {
      this.cancelAutosave()
      this.closeDatePicker()

      const labels = clone(row.labels || {}) || {}
      const text = {}

      this.columns.forEach((column) => {
        if (column.editor === 'belongs_to') text[column.name] = labels[column.name] ?? ''
        if (column.editor === 'tags') text[column.name] = ''
      })

      this.edit = {
        key: row.key,
        isNew: !!row.__new,
        draft: clone(row.values),
        original: clone(row.values),
        labels,
        text,
        errors: {},
        multi: false,
        touched: false,
        column: null,
        saving: false,
        failedDraft: null,
      }

      this.focusKey = row.key
      this.$nextTick(() => this.focusEditor(columnName, select, { openPicker }))
    },

    focusEditor(columnName = null, select = false, { openPicker = false } = {}) {
      if (!this.edit) return

      const rowEl = this.rowEl(this.edit.key)

      if (!rowEl) return

      let target = columnName ? rowEl.querySelector(`[data-fg-editor="${escapeSelector(columnName)}"]`) : null
      target ??= rowEl.querySelector('[data-fg-editor]')

      if (!target) return

      target.focus({ preventScroll: false })

      if (select && target.tagName === 'INPUT' && typeof target.select === 'function' && !['checkbox', 'date', 'datetime-local', 'time'].includes(target.type) && !target.readOnly) {
        target.select()
      }

      if (openPicker && target.classList.contains('fg-date-trigger')) {
        const column = this.columns.find((candidate) => candidate.name === target.dataset.fgEditor)

        if (column) this.openDatePicker(column, target)
      }
    },

    focusedColumnName() {
      return document.activeElement?.closest?.('[data-fg-cell]')?.dataset.fgCell ?? null
    },

    // `autosave: true` is the debounce timer saving the row: the row stays in edit mode and focus is left alone.
    commitEdit({ autosave = false } = {}) {
      if (!this.edit) return Promise.resolve(true)

      if (this._commit) {
        // An explicit save (Tab, Enter, click-outside, Ctrl+S) that arrives while an autosave is in flight
        // must still close the row afterwards, and send anything typed in the meantime.
        if (!autosave && this._commitKeeps) return this._commit.then(() => this.commitEdit())

        return this._commit
      }

      if (!autosave) this.cancelAutosave()

      const keep = autosave && (this.isField || !this.edit.isNew)

      this._commitKeeps = keep
      this._commit = this.performCommit({ keep, quiet: autosave }).finally(() => {
        this._commit = null
        this._commitKeeps = false
      })

      return this._commit
    },

    async performCommit({ keep = false, quiet = false } = {}) {
      const edit = this.edit

      this.closeRelation()
      this.closeDatePicker()

      if (!this.isDirty(edit)) {
        const row = this.findRow(edit.key)

        // A new line that never validated is discarded. One that already autosaved
        // is in the form state (the presented row has no __new) and must stay.
        if (row?.__new) {
          this.removeRow(edit.key)
          if (this.isField) this.pushState()
        }

        this.edit = null

        return true
      }

      const draftSignature = JSON.stringify(edit.draft)

      if (edit.failedDraft === draftSignature) {
        if (!quiet) this.flashErrors()

        return false
      }

      if (edit.multi) return this.commitMulti(edit)

      edit.saving = true
      const sent = clone(edit.draft)
      let result

      try {
        if (this.isField) {
          result = await this.call('validateRow', { key: edit.key, values: edit.draft })
        } else if (edit.isNew) {
          const group = this.groupOf(edit.key)

          result = await this.call('createRow', {
            values: edit.draft,
            context: { group: group ? group.key : null, params: this.params() },
          })
        } else {
          const changed = {}

          Object.keys(edit.draft).forEach((name) => {
            if (!same(edit.draft[name], edit.original[name])) changed[name] = edit.draft[name]
          })

          result = await this.call('saveRow', { key: edit.key, values: changed })
        }
      } catch (error) {
        edit.saving = false

        return false
      }

      edit.saving = false

      if (!result?.ok) {
        edit.errors = result?.errors || {}
        edit.failedDraft = draftSignature
        if (!quiet) this.$nextTick(() => this.focusEditor(Object.keys(edit.errors)[0] ?? null))

        return false
      }

      this.replaceRow(edit.key, result.row)
      if (this.isField) this.pushState()

      if (keep && this.edit === edit) {
        // Saved, still editing: what was sent is the new baseline, so only later typing counts as dirty.
        edit.original = sent
        edit.isNew = false
        edit.errors = {}
        edit.failedDraft = null
      } else if (this.edit === edit) {
        this.edit = null
      }

      return true
    },

    // Text for the value about to be written (labels, never raw ids), used by the multi-edit confirmation.
    describeValue(column, edit) {
      const value = edit.draft[column.name]
      const blank = value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)
      const none = this.t.none

      switch (column.editor) {
        case 'belongs_to':
          return blank ? none : edit.labels[column.name] || edit.text[column.name] || String(value)
        case 'tags':
          return blank ? none : (edit.labels[column.name] || []).map((tag) => tag.label).join(', ') || String(value)
        case 'select':
          return blank ? none : (column.options || []).find((option) => String(option.value) === String(value))?.label ?? String(value)
        case 'boolean':
          return value ? this.t.yes : this.t.no
        case 'priority':
          return blank || value === 0 ? none : `${value} / ${column.stars || 3}`
        case 'date':
        case 'datetime':
        case 'time':
          return blank ? none : this.formatDateInput(column, value) || String(value)
        default:
          return blank ? none : String(value)
      }
    },

    get multiEditSummary() {
      const column = this.columns.find((candidate) => candidate.name === this.edit?.column)

      return this.t.multi_edit.editing.replace(':column', column?.label ?? '').replace(':count', this.selectionCount)
    },

    async commitMulti(edit) {
      const keys = this.selectedKeys
      const column = this.columns.find((candidate) => candidate.name === edit.column)
      const count = keys.length

      const confirmed = await this.confirm({
        title: this.t.multi_edit.title.replace(':count', count),
        body: this.t.multi_edit.body,
        confirmLabel: this.t.multi_edit.update.replace(':count', count),
        details: [
          { label: this.t.multi_edit.field, value: column?.label ?? edit.column },
          { label: this.t.multi_edit.new_value, value: this.describeValue(column, edit) },
          { label: this.t.multi_edit.records, value: String(count) },
        ],
      })

      // Cancel: nothing was sent. Rows still hold their original values, so dropping the draft restores the cells.
      if (!confirmed) {
        if (this.edit === edit) this.edit = null

        return true
      }

      edit.saving = true
      let result

      try {
        result = await this.call('bulkUpdate', { keys, column: edit.column, value: edit.draft[edit.column] })
      } catch (error) {
        edit.saving = false

        return false
      }

      edit.saving = false

      if (!result?.ok) {
        edit.errors = result?.errors || {}
        edit.failedDraft = JSON.stringify(edit.draft)
        this.$nextTick(() => this.focusEditor(edit.column))

        return false
      }

      ;(result.rows || []).forEach((row) => this.replaceRow(row.key, row))
      if (this.edit === edit) this.edit = null

      return true
    },

    flashErrors() {
      const rowEl = this.edit && this.rowEl(this.edit.key)

      if (!rowEl) return

      rowEl.classList.remove('fg-shake')
      void rowEl.offsetWidth
      rowEl.classList.add('fg-shake')
      this.focusEditor(Object.keys(this.edit.errors)[0] ?? null)
    },

    discardEdit() {
      const edit = this.edit

      if (!edit) return

      this.cancelAutosave()
      this.closeRelation()
      this.closeDatePicker()

      if (edit.isNew) {
        this.removeRow(edit.key)
      } else if (this.isField) {
        const row = this.findRow(edit.key)

        if (row) row.values = clone(edit.original)
      }

      if (this.isField) this.pushState()

      this.edit = null
    },

    onDraftChange() {
      if (this.edit) {
        this.edit.failedDraft = null
        this.edit.touched = true
        this.scheduleAutosave()
      }
    },

    editorAffix(column, side) {
      const row = this.edit ? this.findRow(this.edit.key) : null
      const fromRow = row?.affixes?.[column.name]?.[side]

      if (fromRow) return fromRow

      return typeof column[side] === 'string' ? column[side] : ''
    },

    onMaskedInput(event, column) {
      if (column.mask && this.edit) {
        const masked = applyMask(event.target.value, column.mask)

        if (event.target.value !== masked) event.target.value = masked

        this.edit.draft[column.name] = masked
      }

      this.onDraftChange()
    },

    // -----------------------------------------------------------------
    // Autosave (opt-in) and the Ctrl/Cmd+S shortcut
    // -----------------------------------------------------------------

    scheduleAutosave() {
      this.cancelAutosave()

      const edit = this.edit
      const delay = this.f.editable ? Number(this.f.autosave) || 0 : 0

      // Multi-edit writes to other records: that always goes through the confirm dialog, never a timer.
      if (!delay || !edit || edit.multi) return

      this._autosaveTimer = setTimeout(() => this.runAutosave(edit), delay)
    },

    cancelAutosave() {
      clearTimeout(this._autosaveTimer)
      this._autosaveTimer = null
    },

    async runAutosave(edit) {
      this._autosaveTimer = null

      if (this.edit !== edit || edit.multi || this.dialog || this.relation?.open || this.datePicker?.open) return
      if (!this.isDirty(edit)) return
      // The last commit of this very draft failed (and notified): wait for the user to change it.
      if (edit.failedDraft === JSON.stringify(edit.draft)) return

      if (this._commit) {
        await this._commit.catch(() => {})

        if (this.edit === edit) this.scheduleAutosave()

        return
      }

      await this.commitEdit({ autosave: true })
    },

    async saveShortcut() {
      // Typing in the confirm dialog, or already saving: nothing to do (and never twice).
      if (this.dialog || this._shortcutBusy) return

      this._shortcutBusy = true

      // Committing a line re-renders the field and can detach this grid's root: find the form before that.
      const form = this.gridEl?.closest('form') ?? null

      try {
        if (this.edit) {
          const multi = this.edit.multi

          // Same path as Tab/click-outside. A multi-edit opens its confirm dialog here and is not bulk-written silently.
          if (!(await this.commitEdit())) return
          if (multi) return
        } else if (this._commit && !(await this._commit)) {
          return
        }

        if (this.isField && this.saveParentForm(form)) {
          // The submit is asynchronous and not ours to await: hold off a double tap of the shortcut.
          await new Promise((resolve) => setTimeout(resolve, 800))
        }
      } finally {
        this._shortcutBusy = false
      }
    },

    // Submit the form the grid lives in: exactly what the page's Save button does (`wire:submit="save"` / "create").
    saveParentForm(form = this.gridEl?.closest('form')) {
      if (!form?.isConnected) return false

      form.requestSubmit()

      return true
    },

    async onCellClick(event, row, column) {
      const copy = event.target.closest('[data-fg-copy]')

      if (copy) {
        event.preventDefault()
        event.stopPropagation()
        const text = copy.getAttribute('data-fg-copy') || ''

        try {
          await navigator.clipboard.writeText(text)
        } catch (error) {
          // The page can still be used when the clipboard is blocked.
        }

        return
      }

      if (event.target.closest('[data-fg-link]')) return

      const quick = event.target.closest('[data-fg-quick]')

      if (quick && !this.isEditing(row)) {
        event.preventDefault()
        event.stopPropagation()
        await this.quickEdit(row, column, quick)

        return
      }

      if (this.isEditing(row)) {
        if (!this.edit.multi && this.isColumnEditable(row, column) && !event.target.closest('[data-fg-editor]')) {
          this.focusEditor(column.name)
        }

        return
      }

      if (!this.f.editable || !this.canEditRow(row)) {
        this.openRow(row, event)

        return
      }

      if (this.f.multiEdit && !this.selectAll && this.isSelected(row) && this.selectionCount > 1) {
        if (!this.isColumnEditable(row, column)) return
        if (!(await this.commitEdit())) return

        this.startEdit(row, column.name, false, { openPicker: column.date?.native === false })
        this.edit.multi = true
        this.edit.column = column.name

        return
      }

      if (!(await this.commitEdit())) return

      const editable = this.isColumnEditable(row, column)

      this.startEdit(row, editable ? column.name : null, false, { openPicker: editable && column.date?.native === false })
    },

    openRow(row, event = null) {
      if (!row.url) return

      if (event && (event.metaKey || event.ctrlKey)) {
        window.open(row.url, '_blank')

        return
      }

      window.location.href = row.url
    },

    async quickEdit(row, column, element) {
      if (!this.isColumnEditable(row, column)) return
      if (!(await this.commitEdit())) return

      const value = column.editor === 'boolean' ? !row.values[column.name] : parseInt(element.dataset.fgValue ?? '0', 10)
      let result

      if (this.isField) {
        row.values = { ...row.values, [column.name]: value }
        this.pushState()
        result = await this.call('validateRow', { key: row.key, values: row.values })
      } else {
        result = await this.call('saveRow', { key: row.key, values: { [column.name]: value } })
      }

      if (result?.ok) this.replaceRow(row.key, result.row)
    },

    newRowValues() {
      const values = {}

      this.columns.forEach((column) => {
        values[column.name] = emptyValueFor(column)
      })

      return values
    },

    async addRow(group = null) {
      if (!this.f.creatable) return
      if (!(await this.commitEdit())) return

      if (this.mode === 'groups' && !group) {
        group = this.groups[0]

        if (!group) return
      }

      if (group && !group.expanded) {
        await this.loadGroupRows(group, 0)
        group.expanded = true
      }

      const key = this.isField
        ? (window.crypto?.randomUUID?.() ?? 'line-' + Date.now() + '-' + ++this.tempId)
        : '__new_' + ++this.tempId

      const row = { key, values: this.newRowValues(), labels: {}, cells: {}, readonly: [], editable: true, url: null, __new: true }
      const list = group ? group.rows : this.rows

      if (this.f.newRowPosition === 'top') list.unshift(row)
      else list.push(row)

      if (this.baseRows && list !== this.baseRows) {
        if (this.f.newRowPosition === 'top') this.baseRows.unshift(row)
        else this.baseRows.push(row)
      }

      this.startEdit(row)
      this.$nextTick(() => this.rowEl(key)?.scrollIntoView({ block: 'nearest' }))
    },

    async moveCell(direction) {
      if (!this.edit) return

      if (this.edit.multi) {
        await this.commitEdit()

        return
      }

      const row = this.findRow(this.edit.key)
      const columns = row ? this.editableColumns(row) : []
      const index = columns.findIndex((column) => column.name === this.focusedColumnName())
      const next = index + direction

      if (index !== -1 && next >= 0 && next < columns.length) {
        this.focusEditor(columns[next].name, true)

        return
      }

      await this.moveRow(direction, { viaTab: true })
    },

    async moveRow(direction, { viaTab = false, viaEnter = false } = {}) {
      const edit = this.edit

      if (!edit) return

      if (edit.multi) {
        await this.commitEdit()

        return
      }

      const list = this.listOf(edit.key) || []
      const index = list.findIndex((row) => row.key === edit.key)
      const neighbour = list[index + direction] ?? null
      const group = this.groupOf(edit.key)
      const pristineNew = edit.isNew && !this.isDirty(edit)
      const columnName = this.focusedColumnName()

      if (!(await this.commitEdit())) return

      if (pristineNew && (viaEnter || direction > 0)) return

      if (neighbour) {
        let target = columnName

        if (viaTab) {
          const columns = this.editableColumns(neighbour)
          target = direction > 0 ? columns[0]?.name : columns[columns.length - 1]?.name
        }

        if (this.canEditRow(neighbour)) this.startEdit(neighbour, target, true)

        return
      }

      if (direction > 0 && (viaTab || viaEnter) && this.f.creatable) {
        await this.addRow(group)
      }
    },

    onKeydown(event) {
      if (this.dialog) {
        if (event.key === 'Escape') {
          event.preventDefault()
          this.resolveDialog(false)
        }

        return
      }

      if (this.relation?.open && this.onRelationKeydown(event)) return

      if (this.datePicker?.open && this.onDatePickerKeydown(event)) return

      if (this.popover && event.key === 'Escape') {
        this.closePopover()

        return
      }

      if (this.edit) {
        if (event.target?.classList?.contains('fg-date-trigger')) {
          const column = this.columns.find((candidate) => candidate.name === event.target.dataset.fgEditor)

          if (column && (event.key === ' ' || event.key === 'ArrowDown')) {
            event.preventDefault()
            this.openDatePicker(column, event.target)

            return
          }

          if (column && (event.key === 'Backspace' || event.key === 'Delete')) {
            event.preventDefault()

            if (this.edit.draft[column.name] !== null) {
              this.edit.draft[column.name] = null
              this.onDraftChange()
            }

            return
          }
        }

        if (event.key === 'Escape') {
          event.preventDefault()
          const key = this.edit.key
          this.discardEdit()
          this.focusKey = key
          this.gridEl.querySelector('[data-fg-body]')?.focus({ preventScroll: true })
        } else if (event.key === 'Tab') {
          event.preventDefault()
          this.moveCell(event.shiftKey ? -1 : 1)
        } else if (event.key === 'Enter' && !event.target.matches('textarea, button')) {
          event.preventDefault()
          this.moveRow(1, { viaEnter: true })
        } else if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && event.target.matches('input[type=text], input[type=email], input:not([type])')) {
          event.preventDefault()
          this.moveRow(event.key === 'ArrowDown' ? 1 : -1)
        }

        return
      }

      if (!event.target.closest?.('[data-fg-body]')) return

      const rows = this.loadedRows

      if (!rows.length) return

      const index = rows.findIndex((row) => row.key === this.focusKey)

      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault()
        const next = rows[Math.max(0, Math.min(rows.length - 1, index + (event.key === 'ArrowDown' ? 1 : -1)))] ?? rows[0]
        this.focusKey = next.key
        this.rowEl(next.key)?.scrollIntoView({ block: 'nearest' })
      } else if (event.key === 'Enter' && index !== -1) {
        event.preventDefault()
        const row = rows[index]

        if (this.f.editable && this.canEditRow(row)) this.startEdit(row, null, true)
        else this.openRow(row)
      } else if (event.key === ' ' && index !== -1 && this.f.selectable) {
        event.preventDefault()
        this.toggleRow(rows[index])
      }
    },

    onDocumentPointerDown(event) {
      const target = event.target

      if (this.popover && !target.closest('[data-fg-popover]') && !this.popover.anchor?.contains(target)) {
        this.closePopover()
      }

      if (this.datePicker?.open && !target.closest('[data-fg-popover]') && !this.datePicker.anchor?.contains(target)) {
        this.closeDatePicker()
      }

      if (!this.edit || this.drag) return
      if (target.closest('[data-fg-popover], [data-fg-keep-edit]')) return

      const rowEl = this.rowEl(this.edit.key)

      if (rowEl?.contains(target)) return
      if (this.gridEl.contains(target) && target.closest('tr[data-fg-row] td[data-fg-cell]')) return

      this.commitEdit()
    },

    // -----------------------------------------------------------------
    // Relation autocomplete (many-to-one / many-to-many)
    // -----------------------------------------------------------------

    relationInput(column, input) {
      this.onDraftChange()
      this.openRelation(column, input, this.edit.text[column.name])
    },

    openRelation(column, input, term = '') {
      clearTimeout(this._searchTimer)

      const anchor = input.closest('.fg-editor') || input

      if (!this.relation || this.relation.column !== column.name) {
        this.relation = { column: column.name, term, options: [], hasMore: false, active: 0, loading: true, open: true, offset: 0, anchor, style: '' }
      } else {
        this.relation.term = term
        this.relation.open = true
        this.relation.anchor = anchor
      }

      this.positionRelation()
      this._searchTimer = setTimeout(() => this.searchRelation(column, term, 0), term ? 180 : 0)
    },

    async searchRelation(column, term, offset) {
      const seq = ++this._searchSeq
      this.relation.loading = true

      const exclude = column.editor === 'tags' ? (this.edit?.draft[column.name] || []) : []
      const result = await this.call('search', { column: column.name, search: term, offset, exclude })

      if (seq !== this._searchSeq || !this.relation) return

      this.relation.loading = false
      this.relation.options = offset > 0 ? [...this.relation.options, ...(result?.options || [])] : result?.options || []
      this.relation.hasMore = !!result?.hasMore
      this.relation.offset = offset
      this.relation.active = 0
    },

    get relationColumn() {
      return this.relation ? this.columns.find((column) => column.name === this.relation.column) : null
    },

    get relationItems() {
      if (!this.relation) return []

      const items = this.relation.options.map((option) => ({ kind: 'option', option, label: option.label }))
      const term = (this.relation.term || '').trim()
      const column = this.relationColumn

      if (this.relation.hasMore) items.push({ kind: 'more', label: this.t.search_more })

      if ((column?.json || column?.quickCreate) && term && !this.relation.options.some((option) => option.label.toLowerCase() === term.toLowerCase())) {
        items.push({ kind: 'create', label: this.t.create_option.replace(':term', term) })
      }

      return items
    },

    async pickRelationItem(item, refocus = true) {
      const column = this.relationColumn

      if (!column || !this.edit) return

      if (item.kind === 'more') {
        await this.searchRelation(column, this.relation.term, this.relation.options.length)

        return
      }

      let option = item.option

      if (item.kind === 'create') {
        const term = this.relation.term.trim()

        if (column.json) {
          option = { value: term, label: term }
        } else {
          const result = await this.call('quickCreate', { column: column.name, search: term })

          if (!result?.ok) return

          option = result.option
        }
      }

      this.onDraftChange()

      if (column.editor === 'tags') {
        const values = [...(this.edit.draft[column.name] || [])]
        const labels = [...(this.edit.labels[column.name] || [])]

        if (!values.includes(option.value)) {
          values.push(option.value)
          labels.push(option)
        }

        this.edit.draft[column.name] = values
        this.edit.labels[column.name] = labels
        this.edit.text[column.name] = ''
      } else {
        this.edit.draft[column.name] = option.value
        this.edit.labels[column.name] = option.label
        this.edit.text[column.name] = option.label
      }

      this.closeRelation()
      if (refocus) this.$nextTick(() => this.focusEditor(column.name))

      return true
    },

    removeTag(column, value) {
      if (!this.edit) return

      this.onDraftChange()
      this.edit.draft[column.name] = (this.edit.draft[column.name] || []).filter((item) => item !== value)
      this.edit.labels[column.name] = (this.edit.labels[column.name] || []).filter((item) => item.value !== value)
    },

    onRelationBlur(column) {
      setTimeout(() => {
        if (!this.edit || this.relation?.open) return

        this.settleRelationText(column)
      }, 120)
    },

    settleRelationText(column) {
      if (!this.edit || column.editor !== 'belongs_to') return

      const text = (this.edit.text[column.name] || '').trim()

      if (text === '') {
        if (this.edit.draft[column.name] !== null) this.onDraftChange()
        this.edit.draft[column.name] = null
        this.edit.labels[column.name] = null
      } else {
        this.edit.text[column.name] = this.edit.labels[column.name] ?? ''
      }
    },

    onRelationKeydown(event) {
      const items = this.relationItems

      if (event.key === 'ArrowDown') {
        event.preventDefault()
        this.relation.active = items.length ? (this.relation.active + 1) % items.length : 0

        return true
      }

      if (event.key === 'ArrowUp') {
        event.preventDefault()
        this.relation.active = items.length ? (this.relation.active - 1 + items.length) % items.length : 0

        return true
      }

      if (event.key === 'Enter' || (event.key === 'Tab' && items.length && (this.relation.term || '').trim())) {
        const item = items[this.relation.active]

        if (!item) return false

        event.preventDefault()
        const moveAfter = event.key === 'Tab'
        const shift = event.shiftKey

        const advance = moveAfter && item.kind !== 'more'

        this.pickRelationItem(item, !advance).then((picked) => {
          if (advance && picked) this.moveCell(shift ? -1 : 1)
        })

        return true
      }

      if (event.key === 'Escape') {
        event.preventDefault()
        const column = this.relationColumn
        this.closeRelation()
        if (column) this.settleRelationText(column)

        return true
      }

      if (event.key === 'Backspace' && this.relationColumn?.editor === 'tags' && !(this.relation.term || '')) {
        const values = this.edit?.draft[this.relation.column] || []

        if (values.length) {
          event.preventDefault()
          this.removeTag(this.relationColumn, values[values.length - 1])

          return true
        }
      }

      return false
    },

    closeRelation() {
      clearTimeout(this._searchTimer)
      this._searchSeq++

      if (this.relation) this.relation.open = false
      this.relation = null
    },

    positionRelation() {
      if (!this.relation?.anchor) return

      const rect = this.relation.anchor.getBoundingClientRect()
      const below = window.innerHeight - rect.bottom
      const top = below < 260 && rect.top > below ? null : rect.bottom + 2
      const width = Math.max(rect.width, 240)

      this.relation.style = top === null
        ? `left:${rect.left}px; bottom:${window.innerHeight - rect.top + 2}px; min-width:${width}px`
        : `left:${rect.left}px; top:${top}px; min-width:${width}px`
    },

    // -----------------------------------------------------------------
    // Non-native date / datetime / time picker (teleported popover)
    // -----------------------------------------------------------------

    pad2(value) {
      return pad2(value)
    },

    formatDateInput(column, value) {
      const parts = parseDateParts(value)

      if (!parts) return ''

      const cfg = column.date || {}
      const format = cfg.displayFormat || (cfg.hasDate === false ? (cfg.hasSeconds ? 'H:i:s' : 'H:i') : (cfg.hasTime ? (cfg.hasSeconds ? 'M j, Y H:i:s' : 'M j, Y H:i') : 'M j, Y'))

      return formatPhpDate(parts, format, cfg.locale)
    },

    get datePickerColumn() {
      return this.datePicker ? this.columns.find((column) => column.name === this.datePicker.column) : null
    },

    get datePickerMonths() {
      const locale = this.datePickerColumn?.date?.locale || undefined

      return Array.from({ length: 12 }, (_, month) => {
        try {
          return new Intl.DateTimeFormat(locale, { month: 'long' }).format(new Date(2026, month, 1))
        } catch {
          return new Intl.DateTimeFormat('en', { month: 'long' }).format(new Date(2026, month, 1))
        }
      })
    },

    get datePickerWeekdays() {
      const cfg = this.datePickerColumn?.date || {}
      const locale = cfg.locale || undefined
      const firstDay = ((cfg.firstDayOfWeek ?? 1) % 7 + 7) % 7
      // 2026-01-04 is a Sunday (day 0).
      const labels = Array.from({ length: 7 }, (_, day) => {
        try {
          return new Intl.DateTimeFormat(locale, { weekday: 'short' }).format(new Date(2026, 0, 4 + day))
        } catch {
          return new Intl.DateTimeFormat('en', { weekday: 'short' }).format(new Date(2026, 0, 4 + day))
        }
      })

      return [...labels.slice(firstDay), ...labels.slice(0, firstDay)]
    },

    dateDayIsDisabled(column, iso) {
      const cfg = column?.date || {}
      const minDay = datePartOf(cfg.minDate)
      const maxDay = datePartOf(cfg.maxDate)

      if (minDay && iso < minDay) return true
      if (maxDay && iso > maxDay) return true
      if (Array.isArray(cfg.disabledDates) && cfg.disabledDates.includes(iso)) return true

      return false
    },

    get isTodayDisabledForPicker() {
      const column = this.datePickerColumn

      if (!column || column.date?.hasDate === false) return false

      const now = new Date()

      return this.dateDayIsDisabled(column, isoFromYmd(now.getFullYear(), now.getMonth(), now.getDate()))
    },

    get datePickerDays() {
      const dp = this.datePicker
      const column = this.datePickerColumn

      if (!dp || !column) return []

      const cfg = column.date || {}
      const year = dp.viewYear
      const month = dp.viewMonth
      const firstDay = ((cfg.firstDayOfWeek ?? 1) % 7 + 7) % 7
      const startWeekday = new Date(Date.UTC(year, month, 1)).getUTCDay()
      const leadingEmpty = (startWeekday - firstDay + 7) % 7
      const daysInMonth = new Date(Date.UTC(year, month + 1, 0)).getUTCDate()

      const now = new Date()
      const todayIso = isoFromYmd(now.getFullYear(), now.getMonth(), now.getDate())
      const selectedIso = datePartOf(this.edit?.draft?.[column.name])

      const cells = []

      for (let i = 0; i < leadingEmpty; i++) {
        cells.push({ key: `e-${year}-${month}-${i}`, day: null, iso: null, today: false, selected: false, focused: false, disabled: true })
      }

      for (let day = 1; day <= daysInMonth; day++) {
        const iso = isoFromYmd(year, month, day)

        cells.push({
          key: iso,
          day,
          iso,
          today: iso === todayIso,
          selected: iso === selectedIso,
          focused: iso === dp.focusedIso,
          disabled: this.dateDayIsDisabled(column, iso),
        })
      }

      return cells
    },

    toggleDatePicker(column, input) {
      if (this.datePicker?.open && this.datePicker.column === column.name) {
        this.closeDatePicker()

        return
      }

      this.openDatePicker(column, input)
    },

    openDatePicker(column, input) {
      this.closeRelation()
      this.closePopover()

      const cfg = column.date || {}
      const anchor = input.closest('.fg-editor') || input
      const current = parseDateParts(this.edit?.draft?.[column.name])
      const fallback = parseDateParts(cfg.defaultFocusedDate) || parseDateParts(cfg.minDate)
      const now = new Date()
      const base = current || fallback || {
        year: now.getFullYear(),
        month: now.getMonth(),
        day: now.getDate(),
        hour: 0,
        minute: 0,
        second: 0,
      }

      this.datePicker = {
        column: column.name,
        open: true,
        anchor,
        style: '',
        viewYear: base.year,
        viewMonth: base.month,
        focusedIso: isoFromYmd(base.year, base.month, base.day),
        hour: current ? current.hour : (cfg.hasTime ? base.hour : 0),
        minute: current ? current.minute : (cfg.hasTime ? base.minute : 0),
        second: current ? current.second : (cfg.hasTime ? base.second : 0),
        navigated: false,
      }

      this.positionDatePicker()
    },

    closeDatePicker() {
      if (this.datePicker) this.datePicker.open = false
      this.datePicker = null
    },

    positionDatePicker() {
      if (!this.datePicker?.anchor) return

      const rect = this.datePicker.anchor.getBoundingClientRect()
      const panelHeight = 320
      const panelWidth = 276
      const below = window.innerHeight - rect.bottom
      const openAbove = below < panelHeight && rect.top > below
      const left = Math.max(8, Math.min(rect.left, window.innerWidth - panelWidth - 8))

      this.datePicker.style = openAbove
        ? `left:${left}px; bottom:${window.innerHeight - rect.top + 4}px`
        : `left:${left}px; top:${rect.bottom + 4}px`
    },

    stepDatePickerMonth(delta) {
      if (!this.datePicker) return

      const nextIso = addMonthsIso(this.datePicker.focusedIso, delta)
      const parts = parseDateParts(nextIso)

      if (!parts) return

      this.datePicker.viewYear = parts.year
      this.datePicker.viewMonth = parts.month
      this.datePicker.focusedIso = nextIso
    },

    setDatePickerMonth(monthValue) {
      if (!this.datePicker) return

      const month = Math.max(0, Math.min(11, parseInt(monthValue, 10) || 0))
      const parts = parseDateParts(this.datePicker.focusedIso)
      const maxDay = new Date(Date.UTC(this.datePicker.viewYear, month + 1, 0)).getUTCDate()

      this.datePicker.viewMonth = month
      this.datePicker.focusedIso = isoFromYmd(this.datePicker.viewYear, month, Math.min(parts?.day || 1, maxDay))
    },

    setDatePickerYear(yearValue) {
      if (!this.datePicker) return

      const year = parseInt(yearValue, 10)

      if (!Number.isInteger(year) || year < 1 || year > 9999) return

      const parts = parseDateParts(this.datePicker.focusedIso)
      const maxDay = new Date(Date.UTC(year, this.datePicker.viewMonth + 1, 0)).getUTCDate()

      this.datePicker.viewYear = year
      this.datePicker.focusedIso = isoFromYmd(year, this.datePicker.viewMonth, Math.min(parts?.day || 1, maxDay))
    },

    writeDatePickerDraft(column, iso) {
      if (!this.edit || !this.datePicker) return

      const cfg = column.date || {}
      const h = pad2(this.datePicker.hour)
      const m = pad2(this.datePicker.minute)
      const s = pad2(this.datePicker.second)
      const timeStr = cfg.hasSeconds ? `${h}:${m}:${s}` : `${h}:${m}`

      let wireValue

      if (cfg.hasDate === false) {
        wireValue = timeStr
      } else if (cfg.hasTime) {
        wireValue = `${iso}T${timeStr}`
      } else {
        wireValue = iso
      }

      this.edit.draft[column.name] = wireValue
      this.onDraftChange()
    },

    pickDateDay(cell) {
      const column = this.datePickerColumn

      if (!column || !this.datePicker || cell.disabled || !cell.iso) return

      this.datePicker.focusedIso = cell.iso
      this.datePicker.navigated = false
      this.writeDatePickerDraft(column, cell.iso)

      if (column.date?.closeOnDateSelection) {
        const colName = column.name
        this.closeDatePicker()
        this.$nextTick(() => this.focusEditor(colName))
      }
    },

    setDatePickerTime(part, raw) {
      const column = this.datePickerColumn

      if (!column || !this.datePicker) return

      const max = part === 'hour' ? 23 : 59
      let num = parseInt(raw, 10)

      if (!Number.isInteger(num)) num = 0
      num = Math.max(0, Math.min(max, num))
      this.datePicker[part] = num

      const iso = datePartOf(this.edit?.draft?.[column.name]) || this.datePicker.focusedIso

      if (column.date?.hasDate !== false && this.dateDayIsDisabled(column, iso)) return

      this.writeDatePickerDraft(column, iso)
    },

    pickDateToday() {
      const column = this.datePickerColumn

      if (!column || !this.datePicker || this.isTodayDisabledForPicker) return

      const now = new Date()
      const todayIso = isoFromYmd(now.getFullYear(), now.getMonth(), now.getDate())

      this.datePicker.viewYear = now.getFullYear()
      this.datePicker.viewMonth = now.getMonth()
      this.datePicker.focusedIso = todayIso

      if (column.date?.hasTime) {
        this.datePicker.hour = now.getHours()
        this.datePicker.minute = now.getMinutes()
        this.datePicker.second = now.getSeconds()
      }

      this.writeDatePickerDraft(column, todayIso)

      if (column.date?.closeOnDateSelection) {
        const colName = column.name
        this.closeDatePicker()
        this.$nextTick(() => this.focusEditor(colName))
      }
    },

    clearDatePicker() {
      const column = this.datePickerColumn

      if (!column || !this.edit) return

      if (this.edit.draft[column.name] !== null) {
        this.edit.draft[column.name] = null
        this.onDraftChange()
      }

      const colName = column.name
      this.closeDatePicker()
      this.$nextTick(() => this.focusEditor(colName))
    },

    onDatePickerKeydown(event) {
      const dp = this.datePicker
      const column = this.datePickerColumn

      if (!dp || !column) return false

      if (event.key === 'Escape') {
        event.preventDefault()
        const colName = column.name
        this.closeDatePicker()
        this.focusEditor(colName)

        return true
      }

      if (event.key === 'Tab') {
        event.preventDefault()
        const colName = column.name
        const shift = event.shiftKey
        this.closeDatePicker()
        this.focusEditor(colName)
        this.moveCell(shift ? -1 : 1)

        return true
      }

      const inControl = event.target?.matches?.('.fg-dp-month, .fg-dp-year, .fg-dp-time-input')

      if (event.key === 'Enter') {
        event.preventDefault()

        if (inControl) {
          event.target.dispatchEvent(new Event('change', { bubbles: true }))
        }

        if (!inControl && dp.navigated && column.date?.hasDate !== false) {
          if (!this.dateDayIsDisabled(column, dp.focusedIso)) {
            this.pickDateDay({ iso: dp.focusedIso, disabled: false })
          }

          return true
        }

        const colName = column.name
        this.closeDatePicker()
        this.focusEditor(colName)
        this.moveRow(1, { viaEnter: true })

        return true
      }

      if (inControl) return false

      if (column.date?.hasDate !== false) {
        let nextIso = null

        switch (event.key) {
          case 'ArrowLeft': nextIso = addDaysIso(dp.focusedIso, -1); break
          case 'ArrowRight': nextIso = addDaysIso(dp.focusedIso, 1); break
          case 'ArrowUp': nextIso = addDaysIso(dp.focusedIso, -7); break
          case 'ArrowDown': nextIso = addDaysIso(dp.focusedIso, 7); break
          case 'PageUp': nextIso = addMonthsIso(dp.focusedIso, event.shiftKey ? -12 : -1); break
          case 'PageDown': nextIso = addMonthsIso(dp.focusedIso, event.shiftKey ? 12 : 1); break
        }

        if (nextIso) {
          event.preventDefault()
          const parts = parseDateParts(nextIso)

          if (parts) {
            dp.focusedIso = nextIso
            dp.viewYear = parts.year
            dp.viewMonth = parts.month
            dp.navigated = true
          }

          return true
        }
      }

      if (event.key === 'Backspace' || event.key === 'Delete') {
        event.preventDefault()
        this.clearDatePicker()

        return true
      }

      return false
    },

    // -----------------------------------------------------------------
    // Popovers & dialogs
    // -----------------------------------------------------------------

    openPopover(type, anchor, align = 'start') {
      this.popover = { type, anchor, align, style: '' }
      this.positionPopover()
    },

    togglePopover(type, anchor, align = 'start') {
      if (this.popover?.type === type) {
        this.closePopover()

        return
      }

      this.openPopover(type, anchor, align)
    },

    closePopover() {
      this.popover = null
    },

    positionPopover() {
      if (!this.popover?.anchor) return

      const rect = this.popover.anchor.getBoundingClientRect()

      this.popover.style = this.popover.align === 'end'
        ? `top:${rect.bottom + 4}px; right:${Math.max(8, window.innerWidth - rect.right)}px`
        : `top:${rect.bottom + 4}px; left:${Math.max(8, rect.left)}px; min-width:${rect.width}px`
    },

    repositionPopovers() {
      this.positionPopover()
      this.positionRelation()
      this.positionDatePicker()
    },

    confirm({ title, body = null, confirmLabel = null, color = null, details = null }) {
      return new Promise((resolve) => {
        this.dialog = { title, body, details, confirmLabel: confirmLabel || this.t.ok, color, resolve }
        this.$nextTick(() => document.querySelector('[data-fg-dialog-confirm]')?.focus())
      })
    },

    resolveDialog(value) {
      const dialog = this.dialog

      this.dialog = null
      dialog?.resolve(value)
    },

    // -----------------------------------------------------------------
    // Drag-handle reordering
    // -----------------------------------------------------------------

    get canReorder() {
      if (!this.f.reorderable || !this.f.editable) return false
      if (this.isField) return true

      return !this.sort || this.sort.column === '__sequence'
    },

    scrollParent(element) {
      let node = element.parentElement

      while (node && node !== document.body) {
        const style = getComputedStyle(node)

        if (/(auto|scroll)/.test(style.overflowY) && node.scrollHeight > node.clientHeight) return node

        node = node.parentElement
      }

      return document.scrollingElement || document.documentElement
    },

    async startDrag(event, row) {
      if (!this.canReorder || event.button !== 0) return

      event.preventDefault()

      const handle = event.currentTarget
      const pointerId = event.pointerId
      const startY = event.clientY

      if (this.edit && this.edit.key !== row.key && !(await this.commitEdit())) return

      const rowEl = handle.closest('tr')
      const tbody = rowEl?.parentElement

      if (!tbody) return

      const els = [...tbody.querySelectorAll(':scope > tr[data-fg-row]')]
      const index = els.indexOf(rowEl)
      const scroller = this.scrollParent(rowEl)

      this.drag = {
        key: row.key,
        list: this.listOf(row.key),
        els,
        index,
        target: index,
        startY,
        y: startY,
        rects: els.map((el) => el.getBoundingClientRect()),
        scroller,
        startScroll: scroller.scrollTop,
        rowEl,
        frame: null,
      }

      rowEl.classList.add('fg-dragging')
      this.gridEl.classList.add('fg-is-dragging')
      els.forEach((el, i) => {
        if (i !== index) el.classList.add('fg-drag-sibling')
      })

      try {
        handle.setPointerCapture(pointerId)
      } catch (error) {
        // Pointer already released.
      }

      const move = (moveEvent) => {
        if (!this.drag) return

        this.drag.y = moveEvent.clientY
        this.updateDrag()
      }

      const up = () => {
        handle.removeEventListener('pointermove', move)
        handle.removeEventListener('pointerup', up)
        handle.removeEventListener('pointercancel', up)
        this.endDrag()
      }

      handle.addEventListener('pointermove', move)
      handle.addEventListener('pointerup', up)
      handle.addEventListener('pointercancel', up)

      this.autoScroll()
    },

    updateDrag() {
      const drag = this.drag

      if (!drag) return

      const original = drag.rects[drag.index]
      const first = drag.rects[0]
      const last = drag.rects[drag.rects.length - 1]
      let delta = drag.y - drag.startY + (drag.scroller.scrollTop - drag.startScroll)

      delta = Math.max(first.top - original.top, Math.min(last.bottom - original.bottom, delta))

      drag.rowEl.style.transform = `translateY(${delta}px)`

      const center = original.top + original.height / 2 + delta
      let target = 0

      drag.rects.forEach((rect, i) => {
        if (i !== drag.index && rect.top + rect.height / 2 < center) target++
      })

      drag.target = target

      drag.els.forEach((el, i) => {
        if (i === drag.index) return

        let shift = 0

        if (drag.index < target && i > drag.index && i <= target) shift = -original.height
        else if (drag.index > target && i >= target && i < drag.index) shift = original.height

        el.style.transform = shift ? `translateY(${shift}px)` : ''
      })
    },

    autoScroll() {
      const drag = this.drag

      if (!drag) return

      const scroller = drag.scroller
      const isDocument = scroller === document.scrollingElement || scroller === document.documentElement
      const top = isDocument ? 0 : scroller.getBoundingClientRect().top
      const bottom = isDocument ? window.innerHeight : scroller.getBoundingClientRect().bottom
      const edge = 48
      let speed = 0

      if (drag.y < top + edge) speed = -Math.ceil((top + edge - drag.y) / 4)
      else if (drag.y > bottom - edge) speed = Math.ceil((drag.y - (bottom - edge)) / 4)

      if (speed !== 0) {
        scroller.scrollTop += speed
        this.updateDrag()
      }

      drag.frame = requestAnimationFrame(() => this.autoScroll())
    },

    async endDrag() {
      const drag = this.drag

      if (!drag) return

      this.drag = null
      cancelAnimationFrame(drag.frame)

      drag.els.forEach((el) => {
        el.style.transition = 'none'
        el.style.transform = ''
        el.classList.remove('fg-drag-sibling')
      })
      drag.rowEl.classList.remove('fg-dragging')
      this.gridEl.classList.remove('fg-is-dragging')

      requestAnimationFrame(() => drag.els.forEach((el) => (el.style.transition = '')))

      if (drag.target === drag.index || !drag.list) return

      const [moved] = drag.list.splice(drag.index, 1)
      drag.list.splice(drag.target, 0, moved)

      if (this.baseRows && drag.list !== this.baseRows) {
        const visible = new Set(drag.list.map((row) => row.key))
        const queue = drag.list.slice()
        let cursor = 0

        this.baseRows = this.baseRows.map((row) => (visible.has(row.key) ? queue[cursor++] : row))
      }

      if (this.isField) {
        this.pushState()

        return
      }

      const keys = drag.list.filter((row) => !row.__new).map((row) => row.key)
      const result = await this.call('reorder', { keys })

      if (!result?.ok) await this.reload()
    },

    // -----------------------------------------------------------------
    // Form-field (one-to-many) state
    // -----------------------------------------------------------------

    pushState() {
      if (!this.isField) return

      const state = {}
      const source = this._baseCaptured && this.baseRows ? this.baseRows : this.rows

      source.forEach((row) => {
        if (!row.__new) state[row.key] = clone(row.values)
      })

      this._lastState = JSON.stringify(state)
      this.state = state
    },

    async onExternalState(value) {
      const serialized = JSON.stringify(value ?? {})

      if (serialized === this._lastState) return

      this._lastState = serialized

      this.cancelAutosave()
      this.closeRelation()
      this.closeDatePicker()
      if (this.edit) this.edit = null

      const rows = await this.call('presentRows', { rows: value ?? {} })

      this.rows = Array.isArray(rows) ? rows : []

      if (this.isLocalTools || this.hasFieldFilters) {
        this._baseCaptured = false
        this.baseRows = null
        this.captureBaseRows()

        if (this.facets.filters.length || this.facets.search.length || this.facets.groupBy) {
          this.applyLocalQuery()
        }
      }
    },

    async deleteLine(row) {
      if (this.edit?.key === row.key) {
        this.cancelAutosave()
        this.closeRelation()
        this.closeDatePicker()
        this.edit = null
      } else if (!(await this.commitEdit())) {
        return
      }

      this.removeRow(row.key)
      this.pushState()
    },

    get fillerRows() {
      if (!this.isField) return 0

      const shown = this.mode === 'groups'
        ? this.groups.reduce((sum, group) => sum + (group.expanded ? group.rows.length : 0), 0)
        : this.rows.length

      return Math.max(0, (this.config.minimumRows ?? 3) - shown)
    },

    // -----------------------------------------------------------------
    // Aggregates
    // -----------------------------------------------------------------

    get hasAggregates() {
      return this.visibleColumns.some((column) => column.aggregate)
    },

    footerValue(column) {
      if (!column.aggregate) return null

      if (this.mode === 'groups' && this.selectionCount === 0) {
        return this.totals?.[column.name] ?? null
      }

      let rows = this.loadedRows

      if (this.selectionCount > 0 && !this.selectAll) rows = rows.filter((row) => this.isSelected(row))

      const values = rows
        .map((row) => parseNumber(this.cellValue(row, column), column.format?.locale))
        .filter((value) => Number.isFinite(value))

      if (!values.length) return column.aggregate === 'sum' ? 0 : null

      switch (column.aggregate) {
        case 'avg':
          return values.reduce((sum, value) => sum + value, 0) / values.length
        case 'min':
          return Math.min(...values)
        case 'max':
          return Math.max(...values)
        default:
          return values.reduce((sum, value) => sum + value, 0)
      }
    },

    formatAggregate(column, value) {
      if (value === null || value === undefined || !column.aggregate) return ''

      const format = column.format || { style: 'decimal', decimals: 0 }
      const options = {
        minimumFractionDigits: format.decimals ?? 0,
        maximumFractionDigits: format.decimals ?? 0,
      }

      if (format.style === 'currency' && format.currency) {
        options.style = 'currency'
        options.currency = format.currency
      }

      try {
        return new Intl.NumberFormat(format.locale || undefined, options).format(value)
      } catch (error) {
        return String(value)
      }
    },

    // -----------------------------------------------------------------
    // Template helpers
    // -----------------------------------------------------------------

    rowClass(row) {
      return {
        'fg-row-selected': this.f.selectable && this.isSelected(row),
        'fg-row-editing': this.isEditing(row),
        'fg-row-focused': this.focusKey === row.key && !this.isEditing(row),
        'fg-row-readonly': !this.canEditRow(row) && !row.url,
        'fg-row-link': !this.f.editable && !!row.url,
        'fg-row-saving': this.isEditing(row) && this.edit.saving,
      }
    },

    cellClass(row, column) {
      return {
        'fg-align-end': column.align === 'end',
        'fg-align-center': column.align === 'center',
        'fg-invalid': this.isEditing(row) && !!this.edit.errors[column.name],
        'fg-cell-editing': this.isCellEditing(row, column),
        'fg-cell-readonly': this.isEditing(row) && !this.isCellEditing(row, column),
        'fg-cell-multi-target': this.isMultiTarget(row, column),
        [`fg-type-${column.type}`]: true,
        'fg-card-title': !!this.f.cards && column.name === this.cardTitleName,
        'fg-card-hidden': !!this.f.cards && !!column.cardHidden,
        'fg-card-blank': !!this.f.cards && !this.isCellEditing(row, column) && !row.cells?.[column.name] && !this.isColumnEditable(row, column),
        ...this.pinClass(column),
      }
    },

    // While multi-editing, every selected row's cell in the edited column is marked as "will change".
    isMultiTarget(row, column) {
      return !!this.edit?.multi && this.edit.column === column.name && this.isSelected(row) && !this.isEditing(row)
    },

    cellTitle(row, column) {
      if (this.isEditing(row) && this.edit.errors[column.name]) return this.edit.errors[column.name]

      const html = row.cells?.[column.name] || ''

      return html.includes('<') ? '' : html.replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#039;/g, "'")
    },

    setStars(column, value) {
      if (!this.edit) return

      this.onDraftChange()
      this.edit.draft[column.name] = this.edit.draft[column.name] === value ? 0 : value
    },

    starRange(column) {
      return Array.from({ length: column.stars || 3 }, (_, i) => i + 1)
    },
  }
}
