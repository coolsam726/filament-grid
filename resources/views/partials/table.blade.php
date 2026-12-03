<div class="fg-frame {{ empty($config['notebook']) ? 'fi-ta-ctn' : '' }}" :class="{ 'fg-loading': loading, 'fg-more-x': scrollMoreX }">
@if (! empty($config['features']['cards']))
    {{-- Phone cards only (hidden by CSS above 640px): the controls that live in the table header on wider screens. --}}
    <div class="fg-cardbar" x-show="hasCardBar" x-cloak>
        <label class="fg-cardbar-all" x-show="!isField && f.selectable">
            <input
                type="checkbox"
                class="fi-checkbox-input fg-cb"
                :checked="allLoadedSelected"
                x-effect="$el.indeterminate = someLoadedSelected"
                x-on:change="toggleAllLoaded()"
                :aria-label="t.select_all.replace(':count', recordCount)"
            />
            <span x-text="t.select_visible"></span>
        </label>

        <select class="fg-cardbar-sort" x-show="sortableColumns.length" x-on:change="setCardSort($event.target.value)" :aria-label="t.sort_by">
            <option value="" :selected="cardSortValue === ''" x-text="t.sort_default"></option>
            <template x-for="column in sortableColumns" :key="column.name">
                <optgroup :label="column.label">
                    <option :value="column.name + ':asc'" :selected="cardSortValue === column.name + ':asc'" x-text="column.label + ' · ' + t.sort_asc"></option>
                    <option :value="column.name + ':desc'" :selected="cardSortValue === column.name + ':desc'" x-text="column.label + ' · ' + t.sort_desc"></option>
                </optgroup>
            </template>
        </select>

        <button
            type="button"
            class="fg-cardbar-cols"
            x-show="optionalColumns.length"
            x-on:click.stop="togglePopover('columns', $el, 'end')"
            :title="t.optional_columns"
            :aria-label="t.optional_columns"
        >
            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 3.75a2 2 0 1 0-4 0 2 2 0 0 0 4 0ZM17.25 4.5a.75.75 0 0 0 0-1.5h-5.5a.75.75 0 0 0 0 1.5h5.5ZM5 3.75a.75.75 0 0 1-.75.75h-1.5a.75.75 0 0 1 0-1.5h1.5a.75.75 0 0 1 .75.75ZM4.25 17a.75.75 0 0 0 0-1.5h-1.5a.75.75 0 0 0 0 1.5h1.5ZM17.25 17a.75.75 0 0 0 0-1.5h-5.5a.75.75 0 0 0 0 1.5h5.5ZM9 10a.75.75 0 0 1-.75.75h-5.5a.75.75 0 0 1 0-1.5h5.5A.75.75 0 0 1 9 10ZM17.25 10.75a.75.75 0 0 0 0-1.5h-1.5a.75.75 0 0 0 0 1.5h1.5ZM14 10a2 2 0 1 0-4 0 2 2 0 0 0 4 0ZM10 16.25a2 2 0 1 0-4 0 2 2 0 0 0 4 0Z"/></svg>
        </button>
    </div>
@endif
<div class="fg-scroll">
    <div class="fg-progress-line" x-show="loading" x-cloak></div>

    <table class="fg-table" :style="tableStyle" role="grid" :aria-rowcount="isField ? rows.length : recordCount">
        <colgroup>
            <template x-if="f.reorderable"><col class="fg-col-handle" /></template>
            <template x-if="f.selectable"><col class="fg-col-check" /></template>
            <template x-for="column in visibleColumns" :key="column.name">
                <col :style="columnWidth(column) ? `width: ${columnWidth(column)}px` : ''" />
            </template>
            <col class="fg-col-trailing" />
        </colgroup>

        <thead>
            <tr>
                <template x-if="f.reorderable"><th class="fg-handle-cell" :class="leadingPinClass('handle')" :style="leadingPinStyle('handle')" aria-hidden="true"></th></template>
                <template x-if="f.selectable">
                    <th class="fg-check-cell" :class="leadingPinClass('check')" :style="leadingPinStyle('check')">
                        <input
                            type="checkbox"
                            class="fi-checkbox-input fg-cb"
                            :checked="allLoadedSelected"
                            x-effect="$el.indeterminate = someLoadedSelected"
                            x-on:change="toggleAllLoaded()"
                            :aria-label="t.select_all.replace(':count', recordCount)"
                        />
                    </th>
                </template>

                <template x-for="column in visibleColumns" :key="column.name">
                    <th
                        :data-fg-column="column.name"
                        class="fg-th-cell"
                        :class="{
                            'fg-sortable': column.sortable && (!isField || isLocalTools),
                            'fg-sorted': isSortedBy(column),
                            'fg-align-end': column.align === 'end',
                            'fg-align-center': column.align === 'center',
                            ...pinClass(column),
                        }"
                        :style="pinStyle(column)"
                        :title="column.tooltip || column.label"
                        :aria-sort="isSortedBy(column) ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'"
                        x-on:pointerdown="startColumnReorder($event, column)"
                        x-on:click="onHeaderClick(column)"
                    >
                        <div class="fg-th">
                            <span class="fg-th-label" x-text="column.label"></span>
                            <span class="fg-sort-icon" x-show="column.sortable && (!isField || isLocalTools)" :class="{ 'fg-desc': isSortedBy(column) && sort.direction === 'desc' }" aria-hidden="true">
                                <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 0 1-1.06-.02L10 8.832 6.29 12.77a.75.75 0 1 1-1.08-1.04l4.25-4.5a.75.75 0 0 1 1.08 0l4.25 4.5a.75.75 0 0 1-.02 1.06Z" clip-rule="evenodd"/></svg>
                            </span>
                        </div>
                        <span class="fg-resizer" x-on:pointerdown="startResize($event, column)" x-on:click.stop aria-hidden="true"></span>
                    </th>
                </template>

                <th class="fg-trailing" :class="leadingPinClass('trailing')" :style="leadingPinStyle('trailing')">
                    <button
                        type="button"
                        class="fg-col-toggler"
                        x-show="optionalColumns.length"
                        x-on:click.stop="togglePopover('columns', $el, 'end')"
                        :title="t.optional_columns"
                        :aria-label="t.optional_columns"
                    >
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 3.75a2 2 0 1 0-4 0 2 2 0 0 0 4 0ZM17.25 4.5a.75.75 0 0 0 0-1.5h-5.5a.75.75 0 0 0 0 1.5h5.5ZM5 3.75a.75.75 0 0 1-.75.75h-1.5a.75.75 0 0 1 0-1.5h1.5a.75.75 0 0 1 .75.75ZM4.25 17a.75.75 0 0 0 0-1.5h-1.5a.75.75 0 0 0 0 1.5h1.5ZM17.25 17a.75.75 0 0 0 0-1.5h-5.5a.75.75 0 0 0 0 1.5h5.5ZM9 10a.75.75 0 0 1-.75.75h-5.5a.75.75 0 0 1 0-1.5h5.5A.75.75 0 0 1 9 10ZM17.25 10.75a.75.75 0 0 0 0-1.5h-1.5a.75.75 0 0 0 0 1.5h1.5ZM14 10a2 2 0 1 0-4 0 2 2 0 0 0 4 0ZM10 16.25a2 2 0 1 0-4 0 2 2 0 0 0 4 0Z"/></svg>
                    </button>
                </th>
            </tr>
        </thead>

        <template x-for="section in sections" :key="section.id">
            <tbody data-fg-body tabindex="-1" :data-fg-section="section.id">
                <template x-if="section.group">
                    <tr class="fg-group-row" :class="{ 'fg-group-open': section.group.expanded }" x-on:click="toggleGroup(section.group)">
                        <td class="fg-group-label" :colspan="leadingCount + groupLabelSpan">
                            <span class="fg-group-title">
                                <svg class="fg-caret" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                                <span x-text="section.group.label"></span>
                                <span class="fg-group-count" x-text="'(' + section.group.count + ')'"></span>
                            </span>
                            <template x-if="section.group.expanded && section.group.rowsTotal > section.group.rowsLimit">
                                <span class="fg-group-pager" x-on:click.stop>
                                    <button type="button" x-on:click="groupPage(section.group, -1)" :aria-label="t.previous">&lsaquo;</button>
                                    <span x-text="groupPagerLabel(section.group)"></span>
                                    <button type="button" x-on:click="groupPage(section.group, 1)" :aria-label="t.next">&rsaquo;</button>
                                </span>
                            </template>
                        </td>
                        <template x-for="column in visibleColumns.slice(groupLabelSpan)" :key="column.name">
                            <td class="fg-agg" :class="{ 'fg-align-end': column.align === 'end', 'fg-align-center': column.align === 'center', ...pinClass(column) }" :style="pinStyle(column)" x-text="formatAggregate(column, section.group.aggregates?.[column.name])"></td>
                        </template>
                        <td class="fg-trailing" :class="leadingPinClass('trailing')" :style="leadingPinStyle('trailing')"></td>
                    </tr>
                </template>

                <template x-for="row in section.rows" :key="row.key">
                    <tr class="fg-row" :data-fg-row="row.key" :class="rowClass(row)" :aria-selected="f.selectable ? String(isSelected(row)) : null" x-on:click="onCardClick($event, row)">
                        <template x-if="f.reorderable">
                            <td class="fg-handle-cell" :class="leadingPinClass('handle')" :style="leadingPinStyle('handle')">
                                <span
                                    class="fg-handle"
                                    :class="{ 'fg-disabled': !canReorder }"
                                    :title="canReorder ? t.drag_to_reorder : t.reorder_disabled"
                                    x-on:pointerdown="startDrag($event, row)"
                                >
                                    <svg viewBox="0 0 10 16" fill="currentColor" aria-hidden="true"><circle cx="2.5" cy="3" r="1.4"/><circle cx="7.5" cy="3" r="1.4"/><circle cx="2.5" cy="8" r="1.4"/><circle cx="7.5" cy="8" r="1.4"/><circle cx="2.5" cy="13" r="1.4"/><circle cx="7.5" cy="13" r="1.4"/></svg>
                                </span>
                            </td>
                        </template>

                        <template x-if="f.selectable">
                            <td class="fg-check-cell" :class="leadingPinClass('check')" :style="leadingPinStyle('check')" x-on:click.stop="toggleRow(row)">
                                <input type="checkbox" class="fi-checkbox-input fg-cb" :checked="isSelected(row)" x-on:click.stop x-on:change="toggleRow(row)" :aria-label="t.select_record" />
                            </td>
                        </template>

                        <template x-for="column in visibleColumns" :key="column.name">
                            <td
                                class="fg-cell"
                                :class="cellClass(row, column)"
                                :style="pinStyle(column)"
                                :data-fg-cell="column.name"
                                :data-fg-label="column.label"
                                :title="cellTitle(row, column)"
                                x-on:click="onCellClick($event, row, column)"
                            >
                                <div class="fg-cell-content" x-show="!isCellEditing(row, column)" x-html="row.cells[column.name] ?? ''"></div>
                                <template x-if="isCellEditing(row, column)">
                                    <div class="fg-editor" :class="'fg-editor-' + column.editor">
                                        @include('filament-grid::partials.editors')
                                    </div>
                                </template>
                            </td>
                        </template>

                        <td class="fg-trailing" :class="leadingPinClass('trailing')" :style="leadingPinStyle('trailing')">
                            <template x-if="f.deletable">
                                <button type="button" class="fg-row-icon fg-row-delete" x-on:click.stop="deleteLine(row)" :title="t.delete_line" :aria-label="t.delete_line" data-fg-keep-edit>
                                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd"/></svg>
                                </button>
                            </template>
                            <template x-if="showOpenIcon(row)">
                                <a class="fg-row-icon fg-row-open" :href="row.url" x-on:click.stop :title="t.open_record" :aria-label="t.open_record">
                                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 0 0-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 0 0 .75-.75v-4a.75.75 0 0 1 1.5 0v4A2.25 2.25 0 0 1 12.75 17h-8.5A2.25 2.25 0 0 1 2 14.75v-8.5A2.25 2.25 0 0 1 4.25 4h5a.75.75 0 0 1 0 1.5h-5Zm7.25-.75a.75.75 0 0 1 .75-.75h3.5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0V6.56l-5.22 5.22a.75.75 0 1 1-1.06-1.06l5.22-5.22h-1.69a.75.75 0 0 1-.75-.75Z" clip-rule="evenodd"/></svg>
                                </a>
                            </template>
                            <template x-if="(row.actions || []).length">
                                <button
                                    type="button"
                                    class="fg-row-icon fg-row-actions fi-btn"
                                    x-on:click.stop="openRecordMenu($event, row)"
                                    :title="t.actions_menu"
                                    :aria-label="t.actions_menu"
                                    :aria-expanded="String(popover?.type === 'record' && recordMenuKey === row.key)"
                                    data-fg-record-menu
                                >
                                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M2 10a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0Zm6.5 0a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0Zm6.5 0a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0Z" clip-rule="evenodd"/></svg>
                                </button>
                            </template>
                        </td>
                    </tr>
                </template>

                <template x-if="section.group && section.group.expanded && f.creatable">
                    <tr class="fg-add-line-row">
                        <td :colspan="colspan">
                            <button type="button" class="fg-link" x-on:click.stop="addRow(section.group)" x-text="t.add_line" data-fg-keep-edit></button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </template>

        <template x-if="isField">
            <tbody class="fg-field-tail">
                <template x-if="f.creatable">
                    <tr class="fg-add-line-row">
                        <td :colspan="colspan">
                            <button type="button" class="fg-link" x-on:click.stop="addRow()" x-text="t.add_line" data-fg-keep-edit></button>
                        </td>
                    </tr>
                </template>
                <template x-for="index in fillerRows" :key="'filler-' + index">
                    <tr class="fg-filler-row" aria-hidden="true"><td :colspan="colspan">&nbsp;</td></tr>
                </template>
            </tbody>
        </template>

        <template x-if="(!isField || config.displayOnly) && !loading && ((mode === 'rows' && rows.length === 0) || (mode === 'groups' && groups.length === 0))">
            <tbody>
                <tr class="fg-empty-row">
                    <td :colspan="colspan">
                        <div class="fg-empty">
                            <p class="fg-empty-heading" x-text="config.emptyState.heading"></p>
                            <p class="fg-empty-description" x-show="config.emptyState.description" x-text="config.emptyState.description"></p>
                        </div>
                    </td>
                </tr>
            </tbody>
        </template>

        <template x-if="hasAggregates && (loadedRows.length || mode === 'groups')">
            <tfoot>
                <tr>
                    <template x-if="leadingCount > 0"><td :colspan="leadingCount" :class="leadingPinClass('handle')" :style="leadingPinStyle('handle')"></td></template>
                    <template x-for="column in visibleColumns" :key="column.name">
                        <td :data-fg-label="column.label" :class="{ 'fg-align-end': column.align === 'end', 'fg-align-center': column.align === 'center', ...pinClass(column) }" :style="pinStyle(column)" x-text="formatAggregate(column, footerValue(column))"></td>
                    </template>
                    <td class="fg-trailing" :class="leadingPinClass('trailing')" :style="leadingPinStyle('trailing')"></td>
                </tr>
            </tfoot>
        </template>
    </table>
</div>
<div
    class="fg-xbar"
    x-show="xbar"
    x-cloak
    x-on:pointerdown="startXBar($event)"
    role="scrollbar"
    aria-orientation="horizontal"
    aria-hidden="true"
    :aria-valuenow="xbar ? xbar.value : 0"
    :aria-valuemin="0"
    :aria-valuemax="100"
>
    <div class="fg-xbar-thumb" :style="xbar ? `width:${xbar.thumb}px; transform:translateX(${xbar.offset}px)` : ''"></div>
</div>
</div>
