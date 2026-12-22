<template x-if="column.editor === 'text'">
    <span class="fg-affixed">
        <span class="fg-affix" x-show="editorAffix(column, 'prefix')" x-text="editorAffix(column, 'prefix')"></span>
        <input
            :type="column.inputType || 'text'"
            class="fg-input"
            :data-fg-editor="column.name"
            x-model="edit.draft[column.name]"
            x-on:input="onMaskedInput($event, column)"
            :maxlength="column.maxLength"
            :placeholder="column.placeholder"
            autocomplete="off"
        />
        <span class="fg-affix" x-show="editorAffix(column, 'suffix')" x-text="editorAffix(column, 'suffix')"></span>
    </span>
</template>

<template x-if="column.editor === 'number'">
    <input
        type="text"
        inputmode="decimal"
        class="fg-input fg-input-number"
        :data-fg-editor="column.name"
        x-model="edit.draft[column.name]"
        x-on:input="onDraftChange()"
        :placeholder="column.placeholder"
        autocomplete="off"
    />
</template>

<template x-if="column.editor === 'date' || column.editor === 'datetime' || column.editor === 'time'">
    <div class="fg-date-editor">
        <template x-if="column.date?.native !== false">
            <input
                :type="column.editor === 'time' ? 'time' : (column.editor === 'datetime' ? 'datetime-local' : 'date')"
                class="fg-input"
                :data-fg-editor="column.name"
                x-model="edit.draft[column.name]"
                x-on:input="onDraftChange()"
                :min="column.date?.minDate || null"
                :max="column.date?.maxDate || null"
                :step="column.date?.step || null"
            />
        </template>
        <template x-if="column.date?.native === false">
            <span class="fg-date-wrap">
                <input
                    type="text"
                    readonly
                    class="fg-input fg-date-trigger"
                    :data-fg-editor="column.name"
                    :value="formatDateInput(column, edit.draft[column.name])"
                    :placeholder="column.placeholder || ''"
                    x-on:click.stop="toggleDatePicker(column, $el)"
                    role="combobox"
                    aria-haspopup="dialog"
                    :aria-expanded="String(!!(datePicker?.open && datePicker?.column === column.name))"
                    autocomplete="off"
                />
                <button
                    type="button"
                    tabindex="-1"
                    class="fg-date-btn"
                    x-on:mousedown.prevent
                    x-on:click.stop="toggleDatePicker(column, $el.previousElementSibling); $el.previousElementSibling.focus()"
                    aria-hidden="true"
                >
                    <svg x-show="column.date?.hasDate !== false" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd"/></svg>
                    <svg x-show="column.date?.hasDate === false" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z" clip-rule="evenodd"/></svg>
                </button>
            </span>
        </template>
    </div>
</template>

<template x-if="column.editor === 'select'">
    <select class="fg-input fg-select" :data-fg-editor="column.name" x-model="edit.draft[column.name]" x-on:change="onDraftChange()">
        <option value="" x-text="column.placeholder || ''"></option>
        <template x-for="option in column.options" :key="option.value">
            <option :value="option.value" x-text="option.label" :selected="option.value === edit.draft[column.name]"></option>
        </template>
    </select>
</template>

<template x-if="column.editor === 'boolean'">
    <span class="fg-bool">
        <input
            type="checkbox"
            :class="column.toggle ? 'fg-checkbox fg-switch-input' : 'fi-checkbox-input fg-cb'"
            :data-fg-editor="column.name"
            x-model="edit.draft[column.name]"
            x-on:change="onDraftChange()"
            :aria-label="column.label"
        />
    </span>
</template>

<template x-if="column.editor === 'priority'">
    <span
        class="fg-stars fg-stars-edit"
        :data-fg-editor="column.name"
        tabindex="0"
        role="radiogroup"
        :aria-label="column.label"
        x-on:keydown.arrow-right.prevent="setStars(column, Math.min(column.stars, (edit.draft[column.name] || 0) + 1))"
        x-on:keydown.arrow-left.prevent="edit.draft[column.name] = Math.max(0, (edit.draft[column.name] || 0) - 1); onDraftChange()"
    >
        <template x-for="star in starRange(column)" :key="star">
            <button type="button" tabindex="-1" class="fg-star" :class="{ 'fg-on': star <= (edit.draft[column.name] || 0) }" x-on:click.stop="setStars(column, star)" :aria-label="star"></button>
        </template>
    </span>
</template>

<template x-if="column.editor === 'belongs_to'">
    <span class="fg-ac-wrap">
        <input
            type="text"
            class="fg-input"
            :data-fg-editor="column.name"
            x-model="edit.text[column.name]"
            x-on:input="relationInput(column, $event.target)"
            x-on:click="relation?.column === column.name || openRelation(column, $el, '')"
            x-on:blur="onRelationBlur(column)"
            :placeholder="column.placeholder"
            autocomplete="off"
            role="combobox"
            :aria-expanded="String(relation?.column === column.name)"
        />
        <button
            type="button"
            tabindex="-1"
            class="fg-ac-caret"
            x-on:mousedown.prevent
            x-on:click.stop="relation?.column === column.name ? closeRelation() : (openRelation(column, $el.previousElementSibling, ''), $el.previousElementSibling.focus())"
            aria-hidden="true"
        >
            <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
        </button>
    </span>
</template>

<template x-if="column.editor === 'tags'">
    <span class="fg-tags-editor">
        <template x-for="tag in (edit.labels[column.name] || [])" :key="tag.value">
            <span class="fg-tag" :data-fg-tag-color="parseInt(tag.value, 10) % 8">
                <span x-text="tag.label"></span>
                <button type="button" tabindex="-1" class="fg-tag-remove" x-on:mousedown.prevent x-on:click.stop="removeTag(column, tag.value)" :aria-label="t.remove">&times;</button>
            </span>
        </template>
        <input
            type="text"
            class="fg-input fg-tags-input"
            :data-fg-editor="column.name"
            x-model="edit.text[column.name]"
            x-on:input="relationInput(column, $event.target)"
            x-on:click="relation?.column === column.name || openRelation(column, $el, '')"
            x-on:blur="onRelationBlur(column)"
            autocomplete="off"
            role="combobox"
        />
    </span>
</template>
