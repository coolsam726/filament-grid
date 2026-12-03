@props([
    'label' => null,
    'enabled' => true,
])

@if ($enabled)
    {{-- Odoo's notebook: a text tab strip with an underline on the active page, the grid flush in the panel. --}}
    <div class="fg-notebook">
        <div class="fg-notebook-tabs" role="tablist">
            <button type="button" class="fg-notebook-tab fg-active" role="tab" aria-selected="true" aria-controls="{{ $id = 'fg-nb-' . \Illuminate\Support\Str::random(6) }}">{{ $label }}</button>
        </div>
        <div class="fg-notebook-panel" role="tabpanel" id="{{ $id }}">
            {{ $slot }}
        </div>
    </div>
@else
    {{ $slot }}
@endif
