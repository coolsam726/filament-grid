<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use NumberFormatter;

class NumberColumn extends Column
{
    protected int $decimals = 0;

    protected string | Closure | null $locale = null;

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

    /**
     * Number locale for display and typed input. Defaults to the grid's `defaultNumberLocale()`, then the app locale.
     */
    public function locale(string | Closure | null $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getLocale(): string
    {
        $locale = $this->evaluate($this->locale) ?? $this->getGrid()?->getDefaultNumberLocale() ?? app()->getLocale();

        return str_replace('_', '-', (string) $locale);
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

        $value = $this->normalizeNumber((string) $value);

        return $this->decimals === 0 ? (int) $value : round((float) $value, $this->decimals);
    }

    /**
     * Turn typed input into a plain `1234.5` before the numeric rule runs.
     */
    public function prepareForValidation(mixed $value): mixed
    {
        return is_string($value) ? $this->normalizeNumber($value) : $value;
    }

    /**
     * The editor shows `1234.5`. The locale's own decimal separator is accepted too, so `1234,5` is
     * 1234.5 in German. Its thousands separators and Arabic or Persian digits are dropped or converted.
     */
    public function normalizeNumber(string $value): string
    {
        [$decimal, $group] = $this->getSeparators();

        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٫' => '.',
        ]);
        $value = (string) preg_replace("/[\s\x{00A0}\x{202F}'’٬]/u", '', $value);

        if ($decimal !== '.' && str_contains($value, $decimal)) {
            return str_replace(['.', $group, $decimal], ['', '', '.'], $value);
        }

        return str_replace($group === '.' ? [','] : [',', $group], '', $value);
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function getSeparators(): array
    {
        if (! class_exists(NumberFormatter::class)) {
            return ['.', ','];
        }

        $formatter = new NumberFormatter($this->getLocale(), NumberFormatter::DECIMAL);

        return [
            $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL) ?: '.',
            $formatter->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL) ?: ',',
        ];
    }

    protected function renderState(mixed $state, Model $record): string
    {
        if (! is_numeric($state)) {
            return blank($state) ? '' : e((string) $state);
        }

        if (class_exists(NumberFormatter::class)) {
            return e((string) Number::format((float) $state, $this->decimals, locale: $this->getLocale()));
        }

        return e(number_format((float) $state, $this->decimals));
    }

    protected function getExtraClientConfig(): array
    {
        return [
            'format' => ['style' => 'decimal', 'decimals' => $this->decimals, 'locale' => $this->getLocale()],
        ];
    }
}
