<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use BackedEnum;
use Closure;
use Filament\Support\Contracts\HasColor;
use Illuminate\Database\Eloquent\Model;

class BadgeColumn extends SelectColumn
{
    /** @var array<string, string> | Closure */
    protected array | Closure $colors = [];

    protected function setUp(): void
    {
        $this->width(120);
    }

    public function getType(): string
    {
        return 'badge';
    }

    /**
     * Map option values to Filament color names (primary, success, warning, danger, info, gray).
     *
     * @param  array<string, string> | Closure  $colors
     */
    public function colors(array | Closure $colors): static
    {
        $this->colors = $colors;

        return $this;
    }

    protected function getColor(string $value): string
    {
        $colors = (array) $this->evaluate($this->colors);

        if (isset($colors[$value])) {
            return $colors[$value];
        }

        $options = $this->evaluate($this->options);

        if (is_string($options) && enum_exists($options) && is_subclass_of($options, BackedEnum::class)) {
            $case = $options::tryFrom($value);

            if ($case instanceof HasColor && is_string($color = $case->getColor())) {
                return $color;
            }
        }

        return 'gray';
    }

    protected function renderState(mixed $state, Model $record): string
    {
        if (blank($state)) {
            return '';
        }

        $value = (string) $state;
        $label = $this->getOptions()[$value] ?? $value;
        $color = preg_replace('/[^a-z0-9_-]/i', '', $this->getColor($value));

        return '<span class="fg-badge" style="--fg-badge-c: var(--' . $color . '-600, var(--gray-600)); --fg-badge-bg: var(--' . $color . '-50, var(--gray-50)); --fg-badge-bd: var(--' . $color . '-200, var(--gray-200)); --fg-badge-c-dark: var(--' . $color . '-300, var(--gray-300)); --fg-badge-bg-dark: color-mix(in oklab, var(--' . $color . '-500, var(--gray-500)) 15%, transparent)">' . e($label) . '</span>';
    }
}
