@php
    use Coolsam\FilamentGrid\Support\Boot;
    use Filament\Support\Facades\FilamentAsset;
@endphp

@include('filament-grid::partials.boot')

<x-filament-grid::notebook :enabled="$notebook" :label="$label">
<div
    wire:ignore
    x-load
    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('filament-grid', 'coolsam/filament-grid') }}"
    x-load-css="[@js(FilamentAsset::getStyleHref('filament-grid', 'coolsam/filament-grid'))]"
    x-data="filamentGrid({ config: @js($config) })"
    class="fg-root fg-field fg-entry{{ ! empty($config['features']['cards']) ? ' fg-cards' : '' }}"
    data-fg-booting
    style="--fg-boot-h: {{ Boot::height($config) }}px"
    :class="{ 'fg-no-trailing': !optionalColumns.length }"
    data-fg-grid="{{ $config['name'] }}"
>
    @include('filament-grid::partials.toolbar')

    @include('filament-grid::partials.table')

    @include('filament-grid::partials.overlays')
</div>
</x-filament-grid::notebook>
