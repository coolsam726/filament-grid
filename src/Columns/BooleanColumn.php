<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Illuminate\Database\Eloquent\Model;

class BooleanColumn extends Column
{
    protected bool $isToggle = false;

    protected function setUp(): void
    {
        $this->alignment('center');
        $this->width(80);
    }

    public function getType(): string
    {
        return 'boolean';
    }

    public function getEditor(): ?string
    {
        return 'boolean';
    }

    /**
     * Render as a switch that can be flipped without entering edit mode (Odoo's boolean_toggle).
     */
    public function toggle(bool $condition = true): static
    {
        $this->isToggle = $condition;

        return $this;
    }

    public function isRequired(?Model $record = null): bool
    {
        return false;
    }

    protected function getTypeRules(): array
    {
        return ['boolean'];
    }

    public function toEditorValue(mixed $state): mixed
    {
        return (bool) $state;
    }

    public function dehydrate(mixed $value): mixed
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function getState(Model $record): mixed
    {
        return (bool) parent::getState($record);
    }

    protected function renderState(mixed $state, Model $record): string
    {
        $checked = $state ? ' fg-on' : '';
        $quick = $this->isToggle && $this->canQuickEdit($record) ? ' data-fg-quick="toggle"' : '';
        $label = e($this->getLabel());

        if ($this->isToggle) {
            return '<span role="switch" aria-checked="' . ($state ? 'true' : 'false') . '" aria-label="' . $label . '" class="fg-switch' . $checked . '"' . $quick . '><span></span></span>';
        }

        return '<span role="checkbox" aria-checked="' . ($state ? 'true' : 'false') . '" aria-label="' . $label . '" class="fg-check' . $checked . '"></span>';
    }

    public function groupLabels(array $keys, $interval = null): array
    {
        $labels = [];

        foreach ($keys as $key) {
            $labels[(string) $key] = $key ? __('filament-grid::grid.yes') : __('filament-grid::grid.no');
        }

        return $labels;
    }

    protected function getExtraClientConfig(): array
    {
        return ['toggle' => $this->isToggle];
    }
}
