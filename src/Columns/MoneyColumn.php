<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Illuminate\Database\Eloquent\Model;

class MoneyColumn extends NumberColumn
{
    protected string $currency = 'USD';

    protected ?string $locale = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->decimals(2);
        $this->width(130);
    }

    public function getType(): string
    {
        return 'money';
    }

    public function currency(string $currency): static
    {
        $this->currency = strtoupper($currency);

        return $this;
    }

    public function locale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    protected function getLocale(): string
    {
        return $this->locale ?? str_replace('_', '-', app()->getLocale());
    }

    protected function renderState(mixed $state, Model $record): string
    {
        if (! is_numeric($state)) {
            return blank($state) ? '' : e((string) $state);
        }

        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($this->getLocale(), \NumberFormatter::CURRENCY);
            $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $this->decimals);
            $formatted = $formatter->formatCurrency((float) $state, $this->currency);

            if ($formatted !== false) {
                return e($formatted);
            }
        }

        return e($this->currency . ' ' . number_format((float) $state, $this->decimals));
    }

    protected function getExtraClientConfig(): array
    {
        return [
            'format' => [
                'style' => 'currency',
                'currency' => $this->currency,
                'decimals' => $this->decimals,
                'locale' => $this->getLocale(),
            ],
        ];
    }
}
