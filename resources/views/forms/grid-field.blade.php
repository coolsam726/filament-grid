@php
    use Coolsam\FilamentGrid\Support\Boot;
    use Filament\Support\Facades\FilamentAsset;

    $config = $getGridClientConfig();
    $statePath = $getStatePath();
@endphp

@include('filament-grid::partials.boot')

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-filament-grid::notebook :enabled="$hasNotebook()" :label="$getLabel()">
    <div
        wire:ignore
        x-load
        x-load-src="{{ FilamentAsset::getAlpineComponentSrc('filament-grid', 'coolsam/filament-grid') }}"
        x-load-css="[@js(FilamentAsset::getStyleHref('filament-grid', 'coolsam/filament-grid'))]"
        x-data="filamentGrid({ config: @js($config), state: $wire.$entangle(@js($statePath)) })"
        x-on:keydown="onKeydown($event)"
        class="fg-root fg-field{{ ! empty($config['features']['cards']) ? ' fg-cards' : '' }}"
        data-fg-booting
        style="--fg-boot-h: {{ Boot::height($config) }}px"
        data-fg-grid="{{ $config['name'] }}"
    >
        @if (empty($config['features']['editable']) || ! empty($config['filters']))
            @include('filament-grid::partials.toolbar')
        @endif

        @include('filament-grid::partials.table')

        @include('filament-grid::partials.overlays')
    </div>
    </x-filament-grid::notebook>
</x-dynamic-component>
