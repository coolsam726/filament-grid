@php
    $count = count($tabs);
    $last = max(0, $count - 1);
    $notebookId = \Illuminate\Support\Str::slug((string) $notebookId) ?: 'notebook';
@endphp

@once
    <style>
        .fg-notebook [x-cloak] { display: none !important; }
    </style>
@endonce

{{-- Arrow keys move between tabs only while focus is on this strip. Tab and Ctrl/Cmd+S are left alone. --}}
<div
    class="fg-notebook"
    x-data="{
        tab: 0,
        focusTab(index) {
            this.tab = index
            this.$nextTick(() => this.$root.querySelectorAll('[role=tab]')[index]?.focus())
        }
    }"
>
    <div
        class="fg-notebook-tabs"
        role="tablist"
        x-on:keydown.right.prevent.stop="focusTab(Math.min(tab + 1, {{ $last }}))"
        x-on:keydown.left.prevent.stop="focusTab(Math.max(tab - 1, 0))"
        x-on:keydown.home.prevent.stop="focusTab(0)"
        x-on:keydown.end.prevent.stop="focusTab({{ $last }})"
    >
        @foreach ($tabs as $index => $tab)
            <button
                type="button"
                class="fg-notebook-tab"
                role="tab"
                id="fg-nbt-{{ $notebookId }}-{{ $index }}"
                :class="{ 'fg-active': tab === {{ $index }} }"
                :aria-selected="tab === {{ $index }} ? 'true' : 'false'"
                :tabindex="tab === {{ $index }} ? 0 : -1"
                aria-controls="fg-nbp-{{ $notebookId }}-{{ $index }}"
                x-on:click="tab = {{ $index }}"
            >{{ $tab->getLabel() }}</button>
        @endforeach
    </div>

    @foreach ($tabs as $index => $tab)
        <div
            class="fg-notebook-panel"
            role="tabpanel"
            id="fg-nbp-{{ $notebookId }}-{{ $index }}"
            aria-labelledby="fg-nbt-{{ $notebookId }}-{{ $index }}"
            x-show="tab === {{ $index }}"
            @if ($index > 0) x-cloak @endif
        >
            {!! $tab->getChildSchema()->toHtml() !!}
        </div>
    @endforeach
</div>
