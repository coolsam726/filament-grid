<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Enums;

use Carbon\CarbonImmutable;

enum DateInterval: string
{
    case Year = 'year';
    case Month = 'month';
    case Day = 'day';

    public function label(): string
    {
        return __('filament-grid::grid.intervals.' . $this->value);
    }

    /**
     * SQL expression producing a sortable period string such as `2026-12`.
     */
    public function expression(string $driver, string $wrappedColumn): string
    {
        return match ($driver) {
            'sqlite' => "strftime('" . $this->sqlitePattern() . "', {$wrappedColumn})",
            'pgsql' => "to_char({$wrappedColumn}, '" . $this->pgsqlPattern() . "')",
            'sqlsrv' => "FORMAT({$wrappedColumn}, '" . $this->sqlsrvPattern() . "')",
            default => "DATE_FORMAT({$wrappedColumn}, '" . $this->sqlitePattern() . "')",
        };
    }

    public function formatKey(string $key): string
    {
        try {
            return match ($this) {
                self::Year => $key,
                self::Month => CarbonImmutable::createFromFormat('!Y-m', $key)->translatedFormat('F Y'),
                self::Day => CarbonImmutable::createFromFormat('!Y-m-d', $key)->translatedFormat('j M Y'),
            };
        } catch (\Throwable) {
            return $key;
        }
    }

    protected function sqlitePattern(): string
    {
        return match ($this) {
            self::Year => '%Y',
            self::Month => '%Y-%m',
            self::Day => '%Y-%m-%d',
        };
    }

    protected function pgsqlPattern(): string
    {
        return match ($this) {
            self::Year => 'YYYY',
            self::Month => 'YYYY-MM',
            self::Day => 'YYYY-MM-DD',
        };
    }

    protected function sqlsrvPattern(): string
    {
        return match ($this) {
            self::Year => 'yyyy',
            self::Month => 'yyyy-MM',
            self::Day => 'yyyy-MM-dd',
        };
    }
}
