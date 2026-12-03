@php
    use Coolsam\FilamentGrid\Support\Boot;
    use Filament\Support\Facades\FilamentAsset;
@endphp

@include('filament-grid::partials.boot')

<div
    wire:ignore
    x-load
    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('filament-grid', 'coolsam/filament-grid') }}"
    x-load-css="[@js(FilamentAsset::getStyleHref('filament-grid', 'coolsam/filament-grid'))]"
    x-data="filamentGrid({ config: @js($config) })"
    x-on:keydown="onKeydown($event)"
    class="fg-root fg-page{{ ! empty($config['features']['cards']) ? ' fg-cards' : '' }}"
    data-fg-booting
    style="--fg-boot-h: {{ Boot::height($config) }}px"
    data-fg-grid="{{ $config['name'] }}"
>
    @include('filament-grid::partials.toolbar')

    @include('filament-grid::partials.table')

    @include('filament-grid::partials.overlays')
</div>
