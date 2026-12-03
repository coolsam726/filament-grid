<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Illuminate\Database\Eloquent\Model;

class NumberColumn extends Column
{
    protected int $decimals = 0;

    protected ?float $minValue = null;

    protected ?float $maxValue = null;

    protected function setUp(): void
    {
        $this->alignment('end');
        $this->width(110);
    }

    public function getType(): string
    {
        return 'number';
    }

    public function getEditor(): ?string
    {
        return 'number';
    }

    public function decimals(int $decimals): static
    {
        $this->decimals = $decimals;

        return $this;
    }

    public function integer(): static
    {
        return $this->decimals(0);
    }

    public function getDecimals(): int
    {
        return $this->decimals;
    }

    public function minValue(?float $value): static
    {
        $this->minValue = $value;

        return $this;
    }

    public function maxValue(?float $value): static
    {
        $this->maxValue = $value;

        return $this;
    }

    protected function getTypeRules(): array
    {
        $rules = [$this->decimals === 0 ? 'integer' : 'numeric'];

        if ($this->minValue !== null) {
            $rules[] = 'min:' . $this->minValue;
        }

        if ($this->maxValue !== null) {
            $rules[] = 'max:' . $this->maxValue;
        }

        return $rules;
    }

    public function toEditorValue(mixed $state): mixed
    {
        if ($state === null || $state === '') {
            return null;
        }

        return number_format((float) $state, $this->decimals, '.', '');
    }

    public function toAggregateValue(mixed $state): float | int | null
    {
        return is_numeric($state) ? (float) $state : null;
    }

    public function dehydrate(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = str_replace([',', ' '], '', (string) $value);

        return $this->decimals === 0 ? (int) $value : round((float) $value, $this->decimals);
    }

    /**
     * Normalise thousands separators before the numeric rule runs.
     */
    public function prepareForValidation(mixed $value): mixed
    {
        return is_string($value) ? str_replace([',', ' '], '', $value) : $value;
    }

    protected function renderState(mixed $state, Model $record): string
    {
        if (! is_numeric($state)) {
            return blank($state) ? '' : e((string) $state);
        }

        return e(number_format((float) $state, $this->decimals));
    }

    protected function getExtraClientConfig(): array
    {
        return [
            'format' => ['style' => 'decimal', 'decimals' => $this->decimals],
        ];
    }
}
