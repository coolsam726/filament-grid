<template x-teleport="body">
    <div class="fg-portal" :data-fg-ready="booted ? '' : null" x-on:keydown="onKeydown($event)">
        <div class="fg-popover" data-fg-popover x-show="popover" x-cloak :style="popover?.style">
            <template x-if="popover?.type === 'columns'">
                <div class="fg-menu">
                    <div class="fg-menu-title" x-text="t.optional_columns"></div>
                    <template x-for="column in optionalColumns" :key="column.name">
                        <label class="fg-menu-item fg-menu-check">
                            <input type="checkbox" class="fi-checkbox-input fg-cb" :checked="isColumnVisible(column)" x-on:change="toggleColumn(column)" />
                            <span x-text="column.label"></span>
                        </label>
                    </template>
                </div>
            </template>

            <template x-if="popover?.type === 'actions'">
                <div class="fg-menu">
                    <template x-for="action in config.bulkActions" :key="action.name">
                        <button type="button" class="fg-menu-item" :class="{ 'fg-menu-danger': action.color === 'danger' }" x-on:click="runBulkAction(action)" x-text="action.label"></button>
                    </template>
                </div>
            </template>

            <template x-if="popover?.type === 'record'">
                <div class="fg-menu" data-fg-record-menu-panel>
                    <template x-for="action in recordMenuActions" :key="action.name">
                        <a
                            x-show="action.url"
                            class="fg-menu-item"
                            :class="{ 'fg-menu-danger': action.color === 'danger' }"
                            :href="action.url"
                            :data-fg-record-action="action.name"
                            x-on:click.stop
                        >
                            <span class="fg-menu-icon" x-show="actionIcon(action)" x-html="actionIconSvg(action)"></span>
                            <span x-text="action.label"></span>
                        </a>
                    </template>
                    <template x-for="action in recordMenuActions" :key="'run-' + action.name">
                        <button
                            type="button"
                            x-show="!action.url"
                            class="fg-menu-item"
                            :class="{ 'fg-menu-danger': action.color === 'danger' }"
                            :data-fg-record-action="action.name"
                            x-on:click.stop="runRecordAction(action)"
                        >
                            <span class="fg-menu-icon" x-show="actionIcon(action)" x-html="actionIconSvg(action)"></span>
                            <span x-text="action.label"></span>
                        </button>
                    </template>
                </div>
            </template>

            <template x-if="popover?.type === 'search'">
                <div class="fg-menu fg-search-menu">
                    <template x-for="(column, index) in searchableColumns" :key="column.name">
                        <button
                            type="button"
                            class="fg-menu-item"
                            :class="{ 'fg-active': searchActive === index }"
                            x-on:mousedown.prevent
                            x-on:mouseenter="searchActive = index"
                            x-on:click="addSearchFacet(column)"
                            x-text="searchForLabel(column)"
                        ></button>
                    </template>
                </div>
            </template>

            <template x-if="popover?.type === 'panel'">
                <div class="fg-panel">
                    <template x-if="(config.filters || []).length">
                        <div class="fg-panel-col">
                            <div class="fg-panel-title">
                                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M2.628 1.601C5.028 1.206 7.49 1 10 1s4.973.206 7.372.601a.75.75 0 0 1 .628.74v2.288a2.25 2.25 0 0 1-.659 1.59l-4.682 4.683a2.25 2.25 0 0 0-.659 1.59v3.037c0 .684-.31 1.33-.844 1.757l-1.937 1.55A.75.75 0 0 1 8 18.25v-5.757a2.25 2.25 0 0 0-.659-1.591L2.659 6.22A2.25 2.25 0 0 1 2 4.629V2.34a.75.75 0 0 1 .628-.74Z" clip-rule="evenodd"/></svg>
                                <span x-text="t.filters"></span>
                            </div>
                            <template x-for="(group, groupIndex) in filterGroups" :key="group.name">
                                <div class="fg-panel-group" :class="{ 'fg-panel-sep': groupIndex > 0 }">
                                    <template x-for="filter in group.filters" :key="filter.name">
                                        <button type="button" class="fg-menu-item fg-menu-toggle" :class="{ 'fg-checked': isFilterActive(filter) }" x-on:click="toggleFilter(filter)" x-text="filter.label"></button>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </template>

                    <template x-if="(config.groupables || []).length">
                        <div class="fg-panel-col">
                            <div class="fg-panel-title">
                                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.38 1.103a.75.75 0 0 0-.76 0l-7.25 4.25a.75.75 0 0 0 0 1.294l7.25 4.25a.75.75 0 0 0 .76 0l7.25-4.25a.75.75 0 0 0 0-1.294l-7.25-4.25Z"/><path d="M3.196 8.87l-.825.483a.75.75 0 0 0 0 1.294l7.25 4.25a.75.75 0 0 0 .758 0l7.25-4.25a.75.75 0 0 0 0-1.294l-.825-.484-5.666 3.322a2.25 2.25 0 0 1-2.276 0L3.196 8.87Z"/></svg>
                                <span x-text="t.group_by"></span>
                            </div>
                            <template x-for="groupable in config.groupables" :key="groupable.column">
                                <div class="fg-panel-group">
                                    <template x-if="!groupable.intervals.length">
                                        <button type="button" class="fg-menu-item fg-menu-toggle" :class="{ 'fg-checked': isGroupedBy(groupable) }" x-on:click="toggleGroupBy(groupable)" x-text="groupable.label"></button>
                                    </template>
                                    <template x-if="groupable.intervals.length">
                                        <div>
                                            <div class="fg-menu-item fg-menu-static" x-text="groupable.label"></div>
                                            <template x-for="interval in groupable.intervals" :key="interval.value">
                                                <button type="button" class="fg-menu-item fg-menu-toggle fg-menu-indent" :class="{ 'fg-checked': isGroupedBy(groupable, interval.value) }" x-on:click="toggleGroupBy(groupable, interval.value)" x-text="interval.label"></button>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
        </div>

        <div class="fg-popover fg-ac" data-fg-popover x-show="relation?.open" x-cloak :style="relation?.style" role="listbox">
            <template x-if="relation && relation.loading && !relation.options.length">
                <div class="fg-ac-empty" x-text="t.loading"></div>
            </template>
            <template x-if="relation && !relation.loading && !relationItems.length">
                <div class="fg-ac-empty" x-text="t.no_records_found"></div>
            </template>
            <template x-for="(item, index) in relationItems" :key="item.kind + ':' + (item.option ? item.option.value : index)">
                <button
                    type="button"
                    class="fg-ac-item"
                    role="option"
                    :class="{ 'fg-active': relation.active === index, 'fg-ac-more': item.kind === 'more', 'fg-ac-create': item.kind === 'create' }"
                    :aria-selected="String(relation.active === index)"
                    x-on:mousedown.prevent
                    x-on:mouseenter="relation.active = index"
                    x-on:click="pickRelationItem(item)"
                    x-text="item.label"
                ></button>
            </template>
        </div>

        <div
            class="fg-popover fg-dp"
            data-fg-popover
            data-fg-date-picker
            x-show="datePicker?.open"
            x-cloak
            :style="datePicker?.style"
            role="dialog"
            :aria-label="datePickerColumn?.label"
        >
            <template x-if="datePicker?.open && datePickerColumn">
                <div class="fg-dp-inner">
                    <template x-if="datePickerColumn.date?.hasDate !== false">
                        <div>
                            <div class="fg-dp-header">
                                <button type="button" class="fg-dp-nav" x-on:mousedown.prevent x-on:click.stop="stepDatePickerMonth(-1)" :aria-label="t.date_picker?.previous_month || 'Previous month'">
                                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M11.78 5.22a.75.75 0 0 1 0 1.06L8.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06l-4.25-4.25a.75.75 0 0 1 0-1.06l4.25-4.25a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd"/></svg>
                                </button>
                                <select
                                    class="fg-dp-month"
                                    :aria-label="t.date_picker?.month || 'Month'"
                                    :value="datePicker.viewMonth"
                                    x-on:change="setDatePickerMonth($event.target.value)"
                                >
                                    <template x-for="(monthLabel, monthIndex) in datePickerMonths" :key="monthIndex">
                                        <option :value="monthIndex" :selected="monthIndex === datePicker.viewMonth" x-text="monthLabel"></option>
                                    </template>
                                </select>
                                <input
                                    type="number"
                                    inputmode="numeric"
                                    class="fg-dp-year"
                                    :aria-label="t.date_picker?.year || 'Year'"
                                    :value="datePicker.viewYear"
                                    x-on:change="setDatePickerYear($event.target.value)"
                                />
                                <button type="button" class="fg-dp-nav" x-on:mousedown.prevent x-on:click.stop="stepDatePickerMonth(1)" :aria-label="t.date_picker?.next_month || 'Next month'">
                                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                                </button>
                            </div>

                            <div class="fg-dp-weekdays" role="row">
                                <template x-for="(dayLabel, dayIndex) in datePickerWeekdays" :key="dayIndex">
                                    <div class="fg-dp-weekday" role="columnheader" x-text="dayLabel"></div>
                                </template>
                            </div>

                            <div class="fg-dp-grid" role="grid">
                                <template x-for="cell in datePickerDays" :key="cell.key">
                                    <button
                                        type="button"
                                        class="fg-dp-day"
                                        :class="{
                                            'fg-dp-empty': !cell.day,
                                            'fg-dp-today': cell.today,
                                            'fg-dp-selected': cell.selected,
                                            'fg-dp-focused': cell.focused,
                                            'fg-dp-disabled': cell.disabled,
                                        }"
                                        :disabled="!cell.day || cell.disabled"
                                        :data-fg-dp-day="cell.iso || null"
                                        :aria-selected="cell.day ? String(cell.selected) : null"
                                        :aria-disabled="cell.day && cell.disabled ? 'true' : null"
                                        tabindex="-1"
                                        x-on:mousedown.prevent
                                        x-on:click.stop="cell.day && !cell.disabled && pickDateDay(cell)"
                                        x-text="cell.day || ''"
                                    ></button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <template x-if="datePickerColumn.date?.hasTime">
                        <div class="fg-dp-time">
                            <input
                                type="number"
                                inputmode="numeric"
                                min="0"
                                max="23"
                                :step="datePickerColumn.date?.hoursStep || 1"
                                class="fg-dp-time-input"
                                :aria-label="t.date_picker?.hour || 'Hour'"
                                :value="pad2(datePicker.hour)"
                                x-on:change="setDatePickerTime('hour', $event.target.value)"
                            />
                            <span class="fg-dp-time-sep">:</span>
                            <input
                                type="number"
                                inputmode="numeric"
                                min="0"
                                max="59"
                                :step="datePickerColumn.date?.minutesStep || 1"
                                class="fg-dp-time-input"
                                :aria-label="t.date_picker?.minute || 'Minute'"
                                :value="pad2(datePicker.minute)"
                                x-on:change="setDatePickerTime('minute', $event.target.value)"
                            />
                            <template x-if="datePickerColumn.date?.hasSeconds">
                                <span class="fg-dp-time-sec">
                                    <span class="fg-dp-time-sep">:</span>
                                    <input
                                        type="number"
                                        inputmode="numeric"
                                        min="0"
                                        max="59"
                                        :step="datePickerColumn.date?.secondsStep || 1"
                                        class="fg-dp-time-input"
                                        :aria-label="t.date_picker?.second || 'Second'"
                                        :value="pad2(datePicker.second)"
                                        x-on:change="setDatePickerTime('second', $event.target.value)"
                                    />
                                </span>
                            </template>
                        </div>
                    </template>

                    <div class="fg-dp-footer">
                        <button
                            type="button"
                            class="fg-dp-action"
                            x-on:mousedown.prevent
                            x-on:click.stop="pickDateToday()"
                            :disabled="isTodayDisabledForPicker"
                            x-text="datePickerColumn.date?.hasTime ? (t.date_picker?.now || 'Now') : (t.date_picker?.today || 'Today')"
                        ></button>
                        <button
                            type="button"
                            class="fg-dp-action fg-dp-clear"
                            x-on:mousedown.prevent
                            x-on:click.stop="clearDatePicker()"
                            x-text="t.date_picker?.clear || 'Clear'"
                        ></button>
                    </div>
                </div>
            </template>
        </div>

        <div class="fg-dialog-backdrop" data-fg-popover x-show="dialog" x-cloak x-transition.opacity.duration.120ms x-on:click.self="resolveDialog(false)">
            <div class="fg-dialog" role="dialog" aria-modal="true">
                <header class="fg-dialog-header">
                    <h3 x-text="dialog?.title"></h3>
                    <button type="button" class="fg-dialog-close" x-on:click="resolveDialog(false)" :aria-label="t.cancel">&times;</button>
                </header>
                <div class="fg-dialog-body" x-show="dialog?.body" x-text="dialog?.body"></div>
                <dl class="fg-dialog-details" x-show="dialog?.details?.length" data-fg-dialog-details>
                    <template x-for="detail in dialog?.details || []" :key="detail.label">
                        <div class="fg-dialog-detail">
                            <dt x-text="detail.label"></dt>
                            <dd x-text="detail.value"></dd>
                        </div>
                    </template>
                </dl>
                <footer class="fg-dialog-footer">
                    <button type="button" data-fg-dialog-confirm class="fg-btn fi-btn fi-color" :class="dialog?.color === 'danger' ? 'fg-btn-danger fi-color-danger' : 'fg-btn-primary fi-color-primary'" x-on:click="resolveDialog(true)" x-text="dialog?.confirmLabel"></button>
                    <button type="button" class="fg-btn fg-btn-secondary fi-btn" x-on:click="resolveDialog(false)" x-text="t.cancel"></button>
                </footer>
            </div>
        </div>
    </div>
</template>
