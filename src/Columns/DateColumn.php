<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Carbon\CarbonInterface;
use Closure;
use Coolsam\FilamentGrid\Enums\DateInterval;
use DateTimeInterface;
use Filament\Forms\Components\DateTimePicker;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class DateColumn extends Column
{
    protected DateTimePicker $picker;

    protected ?string $displayMode = null;

    protected string | Closure | null $cellFormat = null;

    protected string | Closure | null $displayTimezone = null;

    protected bool $hasExplicitDisplayFormat = false;

    protected bool $hasExplicitFormat = false;

    protected function setUp(): void
    {
        $this->picker = DateTimePicker::make($this->name)
            ->time(false)
            ->seconds(false);

        $this->width(145);
    }

    public function __clone(): void
    {
        $this->picker = clone $this->picker;
    }

    public function getPicker(): DateTimePicker
    {
        return $this->picker;
    }

    /**
     * @param  Closure(DateTimePicker $picker): mixed  $callback
     */
    public function configurePicker(Closure $callback): static
    {
        $this->evaluate($callback, ['picker' => $this->picker], [DateTimePicker::class => $this->picker]);

        return $this;
    }

    public function getType(): string
    {
        if (! $this->hasDate() && $this->hasTime()) {
            return 'time';
        }

        return $this->hasTime() ? 'datetime' : 'date';
    }

    public function getEditor(): ?string
    {
        return $this->getType();
    }

    // ---------------------------------------------------------------------
    // Display formatting (Filament TextColumn / TextEntry semantics)
    // ---------------------------------------------------------------------

    public function date(bool | string | Closure | null $format = true, string | Closure | null $timezone = null): static
    {
        if (is_bool($format)) {
            $this->picker->date($format);

            if ($format) {
                $this->displayMode = 'date';
            }

            if ($timezone !== null) {
                $this->displayTimezone = $timezone;
            }

            return $this;
        }

        $this->picker->date(true);
        $this->displayMode = 'date';
        $this->cellFormat = $format;

        if ($timezone !== null) {
            $this->displayTimezone = $timezone;
        }

        return $this;
    }

    public function dateTime(string | Closure | null $format = null, string | Closure | null $timezone = null): static
    {
        $this->picker->date(true)->time(true);
        $this->displayMode = 'datetime';
        $this->cellFormat = $format;

        if ($timezone !== null) {
            $this->displayTimezone = $timezone;
        }

        if ($this->width === 145) {
            $this->width(185);
        }

        return $this;
    }

    public function time(bool | string | Closure | null $format = true, string | Closure | null $timezone = null): static
    {
        if (is_bool($format)) {
            $this->picker->time($format);

            if ($timezone !== null) {
                $this->displayTimezone = $timezone;
            }

            return $this->width($format ? 185 : 145);
        }

        $this->picker->date(false)->time(true);
        $this->displayMode = 'time';
        $this->cellFormat = $format;

        if ($timezone !== null) {
            $this->displayTimezone = $timezone;
        }

        return $this->width(110);
    }

    public function since(string | Closure | null $timezone = null): static
    {
        $this->displayMode = 'since';

        if ($timezone !== null) {
            $this->displayTimezone = $timezone;
        }

        return $this;
    }

    public function isoDate(string | Closure | null $format = null, string | Closure | null $timezone = null): static
    {
        $this->picker->date(true);
        $this->displayMode = 'isoDate';
        $this->cellFormat = $format;

        if ($timezone !== null) {
            $this->displayTimezone = $timezone;
        }

        return $this;
    }

    public function isoDateTime(string | Closure | null $format = null, string | Closure | null $timezone = null): static
    {
        $this->picker->date(true)->time(true);
        $this->displayMode = 'isoDateTime';
        $this->cellFormat = $format;

        if ($timezone !== null) {
            $this->displayTimezone = $timezone;
        }

        if ($this->width === 145) {
            $this->width(185);
        }

        return $this;
    }

    public function isoTime(string | Closure | null $format = null, string | Closure | null $timezone = null): static
    {
        $this->picker->date(false)->time(true);
        $this->displayMode = 'isoTime';
        $this->cellFormat = $format;

        if ($timezone !== null) {
            $this->displayTimezone = $timezone;
        }

        return $this->width(110);
    }

    public function timezone(string | Closure | null $timezone): static
    {
        $this->picker->timezone($timezone);
        $this->displayTimezone = $timezone;

        return $this;
    }

    public function locale(string | Closure | null $locale): static
    {
        $this->picker->locale($locale);

        return $this;
    }

    // ---------------------------------------------------------------------
    // Editing / Picker configuration (delegated to Filament DateTimePicker)
    // ---------------------------------------------------------------------

    public function native(bool | Closure $condition = true): static
    {
        $this->picker->native($condition);

        return $this;
    }

    public function isNative(): bool
    {
        return $this->picker->isNative();
    }

    public function seconds(bool | Closure $condition = true): static
    {
        $this->picker->seconds($condition);

        return $this;
    }

    public function hasSeconds(): bool
    {
        return $this->picker->hasSeconds();
    }

    public function hasDate(): bool
    {
        return $this->picker->hasDate();
    }

    public function hasTime(): bool
    {
        return $this->picker->hasTime();
    }

    public function displayFormat(string | Closure | null $format): static
    {
        $this->picker->displayFormat($format);
        $this->hasExplicitDisplayFormat = $format !== null;

        return $this;
    }

    public function getDisplayFormat(): string
    {
        if ($this->hasExplicitDisplayFormat) {
            return $this->picker->getDisplayFormat();
        }

        if ($this->cellFormat !== null && ! in_array($this->displayMode, ['isoDate', 'isoDateTime', 'isoTime', 'since'], true)) {
            $evaluated = $this->evaluate($this->cellFormat);

            if (is_string($evaluated) && $evaluated !== '') {
                return $evaluated;
            }
        }

        if (! $this->hasTime() && $this->grid !== null) {
            return $this->grid->getDefaultDateDisplayFormat();
        }

        return $this->picker->getDisplayFormat();
    }

    public function format(string | Closure | null $format): static
    {
        $this->picker->format($format);
        $this->hasExplicitFormat = $format !== null;

        return $this;
    }

    public function getFormat(): string
    {
        return $this->picker->getFormat();
    }

    public function minDate(CarbonInterface | string | Closure | null $date): static
    {
        $this->picker->minDate($date);

        return $this;
    }

    public function maxDate(CarbonInterface | string | Closure | null $date): static
    {
        $this->picker->maxDate($date);

        return $this;
    }

    public function getMinDate(): ?string
    {
        return $this->picker->getMinDate();
    }

    public function getMaxDate(): ?string
    {
        return $this->picker->getMaxDate();
    }

    /**
     * @param  array<DateTimeInterface | string> | Closure  $dates
     */
    public function disabledDates(array | Closure $dates): static
    {
        $this->picker->disabledDates($dates);

        return $this;
    }

    /**
     * @return array<DateTimeInterface | string>
     */
    public function getDisabledDates(): array
    {
        return $this->picker->getDisabledDates();
    }

    public function firstDayOfWeek(?int $day): static
    {
        $this->picker->firstDayOfWeek($day);

        return $this;
    }

    public function getFirstDayOfWeek(): int
    {
        return $this->picker->getFirstDayOfWeek();
    }

    public function weekStartsOnMonday(): static
    {
        $this->picker->weekStartsOnMonday();

        return $this;
    }

    public function weekStartsOnSunday(): static
    {
        $this->picker->weekStartsOnSunday();

        return $this;
    }

    public function closeOnDateSelection(bool | Closure $condition = true): static
    {
        $this->picker->closeOnDateSelection($condition);

        return $this;
    }

    public function shouldCloseOnDateSelection(): bool
    {
        return $this->picker->shouldCloseOnDateSelection();
    }

    public function defaultFocusedDate(CarbonInterface | string | Closure | null $date): static
    {
        $this->picker->defaultFocusedDate($date);

        return $this;
    }

    public function hoursStep(int | Closure | null $step): static
    {
        $this->picker->hoursStep($step);

        return $this;
    }

    public function minutesStep(int | Closure | null $step): static
    {
        $this->picker->minutesStep($step);

        return $this;
    }

    public function secondsStep(int | Closure | null $step): static
    {
        $this->picker->secondsStep($step);

        return $this;
    }

    public function step(int | float | string | Closure | null $step): static
    {
        $this->picker->step($step);

        return $this;
    }

    public function getTimezone(): string
    {
        return $this->picker->getTimezone();
    }

    public function getLocale(): string
    {
        return $this->picker->getLocale();
    }

    // ---------------------------------------------------------------------
    // Validation, state casting & rendering
    // ---------------------------------------------------------------------

    /**
     * Convert submitted datetime values from the picker's timezone into the app timezone
     * before Laravel's `date` / `after_or_equal` / `before_or_equal` rules run.
     */
    public function prepareForValidation(mixed $value): mixed
    {
        if (blank($value) || ! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        if (! $this->hasDate() || ! $this->hasTime()) {
            return $value;
        }

        $pickerTz = $this->picker->getTimezone();
        $appTz = (string) config('app.timezone', 'UTC');

        if ($pickerTz === $appTz) {
            return $value;
        }

        try {
            return Carbon::parse($value, $pickerTz)->toIso8601String();
        } catch (\Throwable) {
            return $value;
        }
    }

    protected function getTypeRules(): array
    {
        $pickerRules = $this->picker->getValidationRules();

        // Column::getValidationRules() already prepends required/nullable.
        if (isset($pickerRules[0]) && in_array($pickerRules[0], ['required', 'nullable'], true)) {
            array_shift($pickerRules);
        }

        if (! $this->hasDate() && $this->hasTime()) {
            $pickerRules[] = function (string $attribute, mixed $value, Closure $fail): void {
                if (blank($value)) {
                    return;
                }

                if (! is_string($value) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value)) {
                    $fail(__('validation.date_format', ['attribute' => $this->getLabel(), 'format' => $this->hasSeconds() ? 'H:i:s' : 'H:i']));
                }
            };
        }

        $disabledDates = $this->normalizeDisabledDates();

        if ($this->hasDate() && $disabledDates !== []) {
            $pickerTz = $this->hasTime() ? $this->picker->getTimezone() : (string) config('app.timezone', 'UTC');

            $pickerRules[] = function (string $attribute, mixed $value, Closure $fail) use ($disabledDates, $pickerTz): void {
                $date = $this->toCarbon($value);

                if (! $date) {
                    return;
                }

                $day = ($this->hasTime() ? $date->copy()->setTimezone($pickerTz) : $date)->toDateString();

                if (in_array($day, $disabledDates, true)) {
                    $fail(__('validation.not_in', ['attribute' => $this->getLabel()]));
                }
            };
        }

        return $pickerRules;
    }

    public function getGroupIntervals(): array
    {
        if (! $this->hasDate()) {
            return [];
        }

        return [DateInterval::Month, DateInterval::Year, DateInterval::Day];
    }

    protected function toCarbon(mixed $state, ?string $parseTimezone = null): ?CarbonInterface
    {
        if (blank($state)) {
            return null;
        }

        if ($state instanceof CarbonInterface) {
            return $state;
        }

        if ($state instanceof DateTimeInterface) {
            return Carbon::instance($state);
        }

        $tz = $parseTimezone ?? (string) config('app.timezone', 'UTC');

        if ($this->hasExplicitFormat && is_string($state)) {
            try {
                $parsed = Carbon::createFromFormat($this->picker->getFormat(), $state, $tz);

                if ($parsed instanceof CarbonInterface) {
                    return $parsed;
                }
            } catch (\Throwable) {
                // Fall back to Carbon::parse() below.
            }
        }

        try {
            return Carbon::parse($state, $tz);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function resolveDisplayTimezone(mixed $state, Model $record): string
    {
        if ($this->displayTimezone !== null) {
            $evaluated = $this->evaluate(
                $this->displayTimezone,
                ['state' => $state, 'record' => $record],
                [Model::class => $record, $record::class => $record],
            );

            if (is_string($evaluated) && $evaluated !== '') {
                return $evaluated;
            }
        }

        $hasTimeContext = $this->hasTime()
            || in_array($this->displayMode, ['datetime', 'isoDateTime', 'time', 'isoTime', 'since'], true);

        return $hasTimeContext ? FilamentTimezone::get() : (string) config('app.timezone', 'UTC');
    }

    protected function evaluateCellFormat(mixed $state, Model $record): ?string
    {
        if ($this->cellFormat === null) {
            return null;
        }

        $evaluated = $this->evaluate(
            $this->cellFormat,
            ['state' => $state, 'record' => $record],
            [Model::class => $record, $record::class => $record],
        );

        return is_string($evaluated) && $evaluated !== '' ? $evaluated : null;
    }

    public function toEditorValue(mixed $state): mixed
    {
        $date = $this->toCarbon($state);

        if (! $date) {
            return null;
        }

        if ($this->hasTime()) {
            $date = $date->copy()->setTimezone($this->picker->getTimezone());
        }

        if (! $this->hasDate()) {
            return $date->format($this->hasSeconds() ? 'H:i:s' : 'H:i');
        }

        if (! $this->hasTime()) {
            return $date->format('Y-m-d');
        }

        return $date->format($this->hasSeconds() ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i');
    }

    public function dehydrate(mixed $value): mixed
    {
        if (blank($value)) {
            return null;
        }

        $parseTz = $this->hasTime() ? $this->picker->getTimezone() : (string) config('app.timezone', 'UTC');
        $date = $this->toCarbon($value, $parseTz);

        if (! $date) {
            return null;
        }

        if ($this->hasTime()) {
            $date = $date->copy()->setTimezone((string) config('app.timezone', 'UTC'));
        }

        if ($this->hasExplicitFormat) {
            return $date->format($this->picker->getFormat());
        }

        if (! $this->hasDate()) {
            return $date->format($this->hasSeconds() ? 'H:i:s' : 'H:i');
        }

        return $this->hasTime() ? $date : $date->format('Y-m-d');
    }

    protected function renderState(mixed $state, Model $record): string
    {
        $date = $this->toCarbon($state);

        if (! $date) {
            return '';
        }

        $shouldShiftTimezone = $this->hasTime()
            || $this->displayTimezone !== null
            || in_array($this->displayMode, ['datetime', 'isoDateTime', 'time', 'isoTime', 'since'], true);

        if ($shouldShiftTimezone) {
            $date = $date->copy()->setTimezone($this->resolveDisplayTimezone($state, $record));
        }

        $locale = $this->picker->getLocale();

        if ($locale !== '') {
            $date = $date->copy()->locale($locale);
        }

        $formatted = match ($this->displayMode) {
            'since' => $date->diffForHumans(),
            'isoDate' => $date->isoFormat($this->evaluateCellFormat($state, $record) ?? $this->grid?->getDefaultIsoDateDisplayFormat() ?? 'L'),
            'isoDateTime' => $date->isoFormat($this->evaluateCellFormat($state, $record) ?? $this->grid?->getDefaultIsoDateTimeDisplayFormat() ?? 'LLL'),
            'isoTime' => $date->isoFormat($this->evaluateCellFormat($state, $record) ?? $this->grid?->getDefaultIsoTimeDisplayFormat() ?? 'LT'),
            'date' => $date->translatedFormat(
                $this->evaluateCellFormat($state, $record)
                ?? ($this->hasExplicitDisplayFormat ? $this->picker->getDisplayFormat() : null)
                ?? $this->grid?->getDefaultDateDisplayFormat()
                ?? 'M j, Y'
            ),
            'datetime' => $date->translatedFormat(
                $this->evaluateCellFormat($state, $record)
                ?? ($this->hasExplicitDisplayFormat ? $this->picker->getDisplayFormat() : null)
                ?? $this->grid?->getDefaultDateTimeDisplayFormat()
                ?? 'M j, Y H:i:s'
            ),
            'time' => $date->translatedFormat(
                $this->evaluateCellFormat($state, $record)
                ?? ($this->hasExplicitDisplayFormat ? $this->picker->getDisplayFormat() : null)
                ?? $this->grid?->getDefaultTimeDisplayFormat()
                ?? 'H:i:s'
            ),
            default => $date->translatedFormat(
                (! $this->hasExplicitDisplayFormat && ! $this->hasTime() && $this->grid !== null)
                    ? $this->grid->getDefaultDateDisplayFormat()
                    : $this->picker->getDisplayFormat()
            ),
        };

        return e($formatted);
    }

    public function groupExpression(Builder $query, ?DateInterval $interval = null): string
    {
        $wrapped = parent::groupExpression($query);

        return ($interval ?? DateInterval::Month)->expression($query->getModel()->getConnection()->getDriverName(), $wrapped);
    }

    public function groupLabels(array $keys, ?DateInterval $interval = null): array
    {
        $labels = [];

        foreach ($keys as $key) {
            $labels[(string) $key] = blank($key)
                ? __('filament-grid::grid.none')
                : ($interval ?? DateInterval::Month)->formatKey((string) $key);
        }

        return $labels;
    }

    protected function formatDateLimitForClient(?string $date, bool $isMaximum): ?string
    {
        if (blank($date)) {
            return null;
        }

        try {
            $parsed = Carbon::parse($date, $this->hasTime() ? null : 'UTC');
        } catch (\Throwable) {
            return null;
        }

        if (! $this->hasTime()) {
            return $parsed->toDateString();
        }

        $parsed = $parsed->setTimezone($this->picker->getTimezone());

        if (! $this->hasSeconds()) {
            $parsed = $parsed->second($isMaximum ? 59 : 0);
        }

        if (! $this->hasDate()) {
            return $parsed->format($this->hasSeconds() ? 'H:i:s' : 'H:i');
        }

        return $parsed->format($this->hasSeconds() ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i');
    }

    /**
     * @return array<string>
     */
    protected function normalizeDisabledDates(): array
    {
        $normalized = [];

        foreach ($this->picker->getDisabledDates() as $date) {
            if ($date instanceof DateTimeInterface) {
                $normalized[] = Carbon::instance($date)->toDateString();

                continue;
            }

            if ($date !== '') {
                try {
                    $normalized[] = Carbon::parse($date, 'UTC')->toDateString();
                } catch (\Throwable) {
                    // Ignore malformed disabled date entries.
                }
            }
        }

        return array_values(array_unique($normalized));
    }

    protected function formatDefaultFocusedDateForClient(): ?string
    {
        $default = $this->picker->getDefaultFocusedDate();

        if (blank($default)) {
            return null;
        }

        try {
            return Carbon::parse($default, 'UTC')->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function getExtraClientConfig(): array
    {
        $hasDate = $this->hasDate();
        $hasTime = $this->hasTime();
        $minDate = $this->formatDateLimitForClient($this->getMinDate(), isMaximum: false);
        $maxDate = $this->formatDateLimitForClient($this->getMaxDate(), isMaximum: true);

        if ($this->isNative() && ! $hasDate && filled($minDate) && filled($maxDate) && $minDate > $maxDate) {
            $minDate = $maxDate = null;
        }

        return [
            'date' => [
                'native' => $this->isNative(),
                'hasDate' => $hasDate,
                'hasTime' => $hasTime,
                'hasSeconds' => $this->hasSeconds(),
                'displayFormat' => $this->getDisplayFormat(),
                'minDate' => $minDate,
                'maxDate' => $maxDate,
                'disabledDates' => $this->normalizeDisabledDates(),
                'firstDayOfWeek' => $this->getFirstDayOfWeek(),
                'closeOnDateSelection' => $this->shouldCloseOnDateSelection(),
                'defaultFocusedDate' => $this->formatDefaultFocusedDateForClient(),
                'locale' => str_replace('_', '-', $this->getLocale()),
                'hoursStep' => $this->picker->getHoursStep(),
                'minutesStep' => $this->picker->getMinutesStep(),
                'secondsStep' => $this->picker->getSecondsStep(),
                'step' => $this->picker->getStep(),
            ],
        ];
    }
}
