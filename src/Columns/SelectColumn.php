<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use BackedEnum;
use Closure;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class SelectColumn extends Column
{
    /** @var array<string | int, string> | class-string<BackedEnum> | Closure */
    protected array | string | Closure $options = [];

    /**
     * @param  array<string | int, string> | class-string<BackedEnum> | Closure  $options
     */
    public function options(array | string | Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getOptions(): array
    {
        $options = $this->evaluate($this->options);

        if (is_string($options) && enum_exists($options)) {
            $resolved = [];

            foreach ($options::cases() as $case) {
                $value = $case instanceof BackedEnum ? (string) $case->value : $case->name;
                $resolved[$value] = $case instanceof HasLabel ? (string) $case->getLabel() : $case->name;
            }

            return $resolved;
        }

        $resolved = [];

        foreach ((array) $options as $value => $label) {
            $resolved[(string) $value] = (string) $label;
        }

        return $resolved;
    }

    public function getType(): string
    {
        return 'select';
    }

    public function getEditor(): ?string
    {
        return 'select';
    }

    protected function getTypeRules(): array
    {
        return [Rule::in(array_map('strval', array_keys($this->getOptions())))];
    }

    public function toEditorValue(mixed $state): mixed
    {
        if ($state instanceof BackedEnum) {
            return (string) $state->value;
        }

        return $state === null ? null : (string) $state;
    }

    public function getState(Model $record): mixed
    {
        return $this->toEditorValue(parent::getState($record));
    }

    protected function renderState(mixed $state, Model $record): string
    {
        if (blank($state)) {
            return '';
        }

        return e($this->getOptions()[(string) $state] ?? (string) $state);
    }

    public function applySearch(Builder $query, string $term, string $operator): void
    {
        $matches = array_keys(array_filter(
            $this->getOptions(),
            fn (string $label): bool => str_contains(mb_strtolower($label), mb_strtolower($term)),
        ));

        if ($matches !== []) {
            $query->orWhereIn($this->qualifiedColumn($query), $matches);
        }
    }

    public function groupLabels(array $keys, $interval = null): array
    {
        $options = $this->getOptions();
        $labels = [];

        foreach ($keys as $key) {
            $labels[(string) $key] = blank($key) ? __('filament-grid::grid.none') : ($options[(string) $key] ?? (string) $key);
        }

        return $labels;
    }

    protected function getExtraClientConfig(): array
    {
        $options = [];

        foreach ($this->getOptions() as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return ['options' => $options];
    }
}
