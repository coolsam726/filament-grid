<div class="fg-toolbar" x-show="hasToolbar">
    <div class="fg-toolbar-start">
        <button
            type="button"
            class="fg-btn fg-btn-primary fi-btn fi-color fi-color-primary"
            x-show="f.creatable && !isField"
            x-on:click="addRow()"
            x-text="t.new"
            data-fg-keep-edit
            data-fg-new
        ></button>
        <a
            class="fg-btn fg-btn-primary fi-btn fi-color fi-color-primary"
            x-show="!f.creatable && f.createUrl"
            :href="f.createUrl"
            x-text="t.new"
            data-fg-keep-edit
            data-fg-new
        ></a>

        <template x-if="edit && !edit.multi">
            <span class="fg-edit-buttons" data-fg-keep-edit>
                <button type="button" class="fg-icon-btn" x-on:click="commitEdit()" :title="t.save" :aria-label="t.save">
                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.5 17a4.5 4.5 0 0 1-1.44-8.765 4.5 4.5 0 0 1 8.302-3.046 3.5 3.5 0 0 1 4.504 4.272A4 4 0 0 1 15 17H5.5Zm3.75-2.75a.75.75 0 0 0 1.5 0V9.66l1.95 2.1a.75.75 0 1 0 1.1-1.02l-3.25-3.5a.75.75 0 0 0-1.1 0l-3.25 3.5a.75.75 0 1 0 1.1 1.02l1.95-2.1v4.59Z" clip-rule="evenodd"/></svg>
                </button>
                <button type="button" class="fg-icon-btn" x-on:click="discardEdit()" :title="t.discard" :aria-label="t.discard">
                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
                </button>
            </span>
        </template>

        <template x-if="edit && edit.multi">
            <span class="fg-multi-banner" data-fg-keep-edit role="status" data-fg-multi-banner>
                <span class="fg-multi-text" x-text="multiEditSummary"></span>
                <button type="button" class="fg-btn fg-btn-primary fi-btn fi-color fi-color-primary" :disabled="!isDirty() || edit.saving" x-on:click="commitEdit()" x-text="t.multi_edit.review" data-fg-multi-apply></button>
                <button type="button" class="fg-btn fg-btn-secondary fi-btn" x-on:click="discardEdit()" x-text="t.cancel" data-fg-multi-cancel></button>
            </span>
        </template>

        <template x-if="selectionCount > 0">
            <span class="fg-selection">
                <span class="fg-selection-chip">
                    <span x-text="t.selected.replace(':count', selectionCount)"></span>
                    <button type="button" class="fg-chip-close" x-on:click="clearSelection()" :aria-label="t.unselect">&times;</button>
                </span>

                <template x-if="config.bulkActions.length">
                    <button type="button" class="fg-btn fg-btn-secondary fi-btn" x-on:click="togglePopover('actions', $el)">
                        <svg class="fg-btn-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.84 1.804A1 1 0 0 1 8.82 1h2.36a1 1 0 0 1 .98.804l.331 1.652a6.993 6.993 0 0 1 1.929 1.115l1.598-.54a1 1 0 0 1 1.186.447l1.18 2.044a1 1 0 0 1-.205 1.251l-1.267 1.113a7.047 7.047 0 0 1 0 2.228l1.267 1.113a1 1 0 0 1 .206 1.25l-1.18 2.045a1 1 0 0 1-1.187.447l-1.598-.54a6.993 6.993 0 0 1-1.929 1.115l-.33 1.652a1 1 0 0 1-.98.804H8.82a1 1 0 0 1-.98-.804l-.331-1.652a6.993 6.993 0 0 1-1.929-1.115l-1.598.54a1 1 0 0 1-1.186-.447l-1.18-2.044a1 1 0 0 1 .205-1.251l1.267-1.114a7.05 7.05 0 0 1 0-2.227L1.821 7.773a1 1 0 0 1-.206-1.25l1.18-2.045a1 1 0 0 1 1.187-.447l1.598.54A6.992 6.992 0 0 1 7.51 3.456l.33-1.652ZM10 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" clip-rule="evenodd"/></svg>
                        <span x-text="t.actions_menu"></span>
                    </button>
                </template>
            </span>
        </template>
    </div>

    <div class="fg-search fi-input-wrp" x-show="hasSearchPanel" x-on:click="$refs.searchInput?.focus()">
        <svg class="fg-search-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd"/></svg>

        <template x-for="chip in facetChips" :key="chip.id">
            <span class="fg-facet" :class="'fg-facet-' + chip.kind">
                <span class="fg-facet-label">
                    <template x-if="chip.kind === 'filters'">
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M2.628 1.601C5.028 1.206 7.49 1 10 1s4.973.206 7.372.601a.75.75 0 0 1 .628.74v2.288a2.25 2.25 0 0 1-.659 1.59l-4.682 4.683a2.25 2.25 0 0 0-.659 1.59v3.037c0 .684-.31 1.33-.844 1.757l-1.937 1.55A.75.75 0 0 1 8 18.25v-5.757a2.25 2.25 0 0 0-.659-1.591L2.659 6.22A2.25 2.25 0 0 1 2 4.629V2.34a.75.75 0 0 1 .628-.74Z" clip-rule="evenodd"/></svg>
                    </template>
                    <template x-if="chip.kind === 'groupBy'">
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M3.196 12.87l-.825.483a.75.75 0 0 0 0 1.294l7.25 4.25a.75.75 0 0 0 .758 0l7.25-4.25a.75.75 0 0 0 0-1.294l-.825-.484-5.666 3.322a2.25 2.25 0 0 1-2.276 0L3.196 12.87Z"/><path d="M3.196 8.87l-.825.483a.75.75 0 0 0 0 1.294l7.25 4.25a.75.75 0 0 0 .758 0l7.25-4.25a.75.75 0 0 0 0-1.294l-.825-.484-5.666 3.322a2.25 2.25 0 0 1-2.276 0L3.196 8.87Z"/><path d="M10.38 1.103a.75.75 0 0 0-.76 0l-7.25 4.25a.75.75 0 0 0 0 1.294l7.25 4.25a.75.75 0 0 0 .76 0l7.25-4.25a.75.75 0 0 0 0-1.294l-7.25-4.25Z"/></svg>
                    </template>
                    <template x-if="chip.label"><span x-text="chip.label"></span></template>
                </span>
                <span class="fg-facet-values">
                    <template x-for="(value, index) in chip.values" :key="index">
                        <span>
                            <span x-show="index > 0" class="fg-facet-or" x-text="' ' + t.or + ' '"></span><span x-text="value"></span>
                        </span>
                    </template>
                </span>
                <button type="button" class="fg-facet-remove" x-on:click.stop="removeFacet(chip)" :aria-label="t.remove">&times;</button>
            </span>
        </template>

        <input
            x-ref="searchInput"
            type="text"
            class="fg-search-input"
            :placeholder="t.search"
            x-model="searchTerm"
            x-on:input="onSearchInput($event)"
            x-on:keydown.stop="onSearchKeydown($event)"
            autocomplete="off"
        />

        <button
            type="button"
            class="fg-search-toggle"
            x-show="(config.filters || []).length || (config.groupables || []).length"
            x-on:click.stop="togglePopover('panel', $el.closest('.fg-search'), 'end')"
            :aria-label="t.filters"
        >
            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
        </button>
    </div>

    <div class="fg-pager" x-show="showPager">
        <span class="fg-pager-value">
            {{-- Both controls stay mounted (no x-if) so the typed value survives and the width never jumps. --}}
            <span class="fg-pager-edit" :class="{ 'fg-editing': pagerEditing }">
                <button
                    type="button"
                    class="fg-pager-range"
                    data-fg-pager-range
                    x-on:click="editPager()"
                    :tabindex="pagerEditing ? -1 : 0"
                    :title="t.pager_edit"
                    :aria-label="t.pager_edit + ': ' + pagerRange"
                >
                    <span x-text="pagerRange"></span>
                    <svg class="fg-pager-pencil" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z"/><path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z"/></svg>
                </button>
                <input
                    type="text"
                    size="1"
                    inputmode="numeric"
                    class="fg-pager-input"
                    :class="{ 'fg-invalid': pagerInvalid }"
                    data-fg-pager-input
                    x-model="pagerInput"
                    :tabindex="pagerEditing ? 0 : -1"
                    :title="t.pager_hint"
                    :aria-label="t.pager_edit"
                    :aria-invalid="String(pagerInvalid)"
                    autocomplete="off"
                    x-on:keydown.stop
                    x-on:keydown.enter.prevent.stop="applyPager(); $el.blur()"
                    x-on:keydown.escape.prevent.stop="cancelPager()"
                    x-on:blur="applyPager()"
                />
            </span>
            <span class="fg-pager-sep">/</span>
            <span x-text="total"></span>
        </span>
        <select
            class="fg-pager-size"
            data-fg-pager-size
            x-show="perPageChoices.length > 0"
            x-on:change="setPerPage($event.target.value)"
            :title="t.per_page"
            :aria-label="t.per_page"
        >
            {{-- A typed range that is not an offered size shows its length here, until another size is picked. --}}
            <template x-if="!perPageChoices.includes(limit)">
                <option value="" disabled selected x-text="limit"></option>
            </template>
            <template x-for="size in perPageChoices" :key="size">
                <option :value="size" :selected="size === limit" x-text="size"></option>
            </template>
        </select>
        <span class="fg-pager-buttons fi-btn-group">
            <button type="button" class="fg-pager-btn fi-btn" x-on:click="pagePrevious()" :disabled="total <= limit" :aria-label="t.previous">
                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M11.78 5.22a.75.75 0 0 1 0 1.06L8.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06l-4.25-4.25a.75.75 0 0 1 0-1.06l4.25-4.25a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd"/></svg>
            </button>
            <button type="button" class="fg-pager-btn fi-btn" x-on:click="pageNext()" :disabled="total <= limit" :aria-label="t.next">
                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
            </button>
        </span>
    </div>
</div>

<div class="fg-select-all" x-show="!isField && f.selectable && allLoadedSelected && recordCount > loadedRows.length" x-cloak>
    <template x-if="!selectAll">
        <span>
            <span x-text="t.page_selected.replace(':count', loadedRows.length)"></span>
            <button type="button" class="fg-link" x-on:click="selectAllRecords()" x-text="t.select_all.replace(':count', recordCount)"></button>
        </span>
    </template>
    <template x-if="selectAll">
        <span>
            <span x-text="t.all_selected.replace(':count', recordCount)"></span>
            <button type="button" class="fg-link" x-on:click="clearSelection()" x-text="t.unselect"></button>
        </span>
    </template>
</div>
