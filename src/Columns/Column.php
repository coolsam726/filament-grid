<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Closure;
use Coolsam\FilamentGrid\Concerns\CanTranslateLabel;
use Coolsam\FilamentGrid\Enums\Aggregate;
use Coolsam\FilamentGrid\Enums\DateInterval;
use Coolsam\FilamentGrid\Grid;
use Filament\Support\Concerns\EvaluatesClosures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

abstract class Column
{
    use CanTranslateLabel;
    use EvaluatesClosures;

    protected ?Grid $grid = null;

    protected string | Closure | null $label = null;

    /** Null = always visible; `show` / `hide` = optional, shown or hidden by default. */
    protected ?string $optional = null;

    protected ?int $width = null;

    protected ?string $alignment = null;

    protected bool $isSortable = false;

    protected bool $isSearchable = false;

    protected bool $isGroupable = false;

    protected bool | Closure $isReadOnly = false;

    protected bool | Closure $isHidden = false;

    protected bool | Closure $isHiddenOnCards = false;

    protected bool | Closure $isRequired = false;

    /** @var array<mixed> | Closure */
    protected array | Closure $rules = [];

    protected mixed $default = null;

    protected string | Closure | null $placeholder = null;

    protected ?Aggregate $aggregate = null;

    protected ?Closure $formatStateUsing = null;

    protected bool $isHtml = false;

    protected ?Closure $getStateUsing = null;

    protected string | Closure | null $tooltip = null;

    protected string | Closure | null $prefix = null;

    protected string | Closure | null $suffix = null;

    /** True uses the state when it looks like a URL. A string or closure is the href. */
    protected string | bool | Closure | null $url = null;

    protected bool | Closure | null $copyable = null;

    /** `left`, `right`, or null when the column scrolls with the grid. */
    protected ?string $pin = null;

    final public function __construct(protected string $name)
    {
        $this->evaluationIdentifier = 'column';
    }

    public static function make(string $name): static
    {
        $static = app(static::class, ['name' => $name]);
        $static->setUp();

        return $static;
    }

    protected function setUp(): void {}

    /** Display type sent to the browser. */
    abstract public function getType(): string;

    /** Editor sent to the browser; null when the column can never be edited inline. */
    public function getEditor(): ?string
    {
        return null;
    }

    public function grid(Grid $grid): static
    {
        $this->grid = $grid;

        return $this;
    }

    public function getGrid(): ?Grid
    {
        return $this->grid;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /** Model attribute written when the cell is saved. */
    public function getAttribute(): string
    {
        return $this->name;
    }

    public function label(string | Closure | null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->translateLabelIfNeeded((string) ($this->evaluate($this->label) ?? Str::of($this->name)->afterLast('.')->snake(' ')->replace('_', ' ')->ucfirst()));
    }

    /**
     * Let users hide or show this column from the optional-columns menu.
     */
    public function optional(bool $hidden = false): static
    {
        $this->optional = $hidden ? 'hide' : 'show';

        return $this;
    }

    public function width(?int $pixels): static
    {
        $this->width = $pixels;

        return $this;
    }

    public function getWidth(): ?int
    {
        return $this->width;
    }

    public function alignment(?string $alignment): static
    {
        $this->alignment = $alignment;

        return $this;
    }

    public function getAlignment(): string
    {
        return $this->alignment ?? 'start';
    }

    /**
     * Keep this column fixed while the grid scrolls horizontally.
     * `true` and `'left'` pin to the left (after the handle and checkbox). `'right'` pins before the trailing actions.
     */
    public function pin(string | bool $side = 'left'): static
    {
        if ($side === false) {
            $this->pin = null;

            return $this;
        }

        $this->pin = $side === 'right' ? 'right' : 'left';

        return $this;
    }

    public function getPin(): ?string
    {
        return $this->pin;
    }

    public function prefix(string | Closure | null $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    public function suffix(string | Closure | null $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * Render the cell text as a link. `true` uses the state when it looks like a URL.
     * A string is the href. A closure receives `$state` and `$record` and returns the href.
     */
    public function url(string | bool | Closure | null $url = true): static
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Show a control that copies the state text. Clicking it does not start editing.
     */
    public function copyable(bool | Closure $condition = true): static
    {
        $this->copyable = $condition;

        return $this;
    }

    public function isCopyable(?Model $record = null): bool
    {
        if ($this->copyable === null) {
            return false;
        }

        return (bool) $this->evaluate($this->copyable, ['record' => $record], $record ? [Model::class => $record, $record::class => $record] : []);
    }

    public function sortable(bool $condition = true): static
    {
        $this->isSortable = $condition;

        return $this;
    }

    public function isSortable(): bool
    {
        return $this->isSortable;
    }

    public function searchable(bool $condition = true): static
    {
        $this->isSearchable = $condition;

        return $this;
    }

    public function isSearchable(): bool
    {
        return $this->isSearchable;
    }

    public function groupable(bool $condition = true): static
    {
        $this->isGroupable = $condition;

        return $this;
    }

    public function isGroupable(): bool
    {
        return $this->isGroupable;
    }

    /**
     * @return array<DateInterval>
     */
    public function getGroupIntervals(): array
    {
        return [];
    }

    public function readOnly(bool | Closure $condition = true): static
    {
        $this->isReadOnly = $condition;

        return $this;
    }

    public function isReadOnly(?Model $record = null): bool
    {
        if ($this->getEditor() === null) {
            return true;
        }

        return (bool) $this->evaluate($this->isReadOnly, ['record' => $record], $record ? [Model::class => $record, $record::class => $record] : []);
    }

    /**
     * Whether a closure decides read-only-ness per record (so rows must report it).
     */
    public function hasRecordDependentReadOnly(): bool
    {
        return $this->isReadOnly instanceof Closure;
    }

    public function hidden(bool | Closure $condition = true): static
    {
        $this->isHidden = $condition;

        return $this;
    }

    public function visible(bool | Closure $condition = true): static
    {
        $this->isHidden = $condition instanceof Closure
            ? fn (): bool => ! $this->evaluate($condition)
            : ! $condition;

        return $this;
    }

    public function isHidden(): bool
    {
        return (bool) $this->evaluate($this->isHidden);
    }

    /**
     * Leave this column out of the card body in the mobile card layout (see {@see Grid::cards()}),
     * for example when it only repeats the title. The table is unaffected.
     */
    public function cardHidden(bool | Closure $condition = true): static
    {
        $this->isHiddenOnCards = $condition;

        return $this;
    }

    public function hideOnCards(bool | Closure $condition = true): static
    {
        return $this->cardHidden($condition);
    }

    public function isCardHidden(): bool
    {
        return (bool) $this->evaluate($this->isHiddenOnCards);
    }

    public function required(bool | Closure $condition = true): static
    {
        $this->isRequired = $condition;

        return $this;
    }

    public function isRequired(?Model $record = null): bool
    {
        return (bool) $this->evaluate($this->isRequired, ['record' => $record]);
    }

    /**
     * @param  array<mixed> | Closure  $rules
     */
    public function rules(array | Closure $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * Rules for the value submitted by the inline editor.
     *
     * @return array<mixed>
     */
    public function getValidationRules(?Model $record = null): array
    {
        $rules = [$this->isRequired($record) ? 'required' : 'nullable'];

        return [
            ...$rules,
            ...$this->getTypeRules(),
            ...(array) $this->evaluate($this->rules, ['record' => $record]),
        ];
    }

    /**
     * @return array<mixed>
     */
    protected function getTypeRules(): array
    {
        return [];
    }

    public function default(mixed $value): static
    {
        $this->default = $value;

        return $this;
    }

    public function getDefault(): mixed
    {
        return $this->evaluate($this->default);
    }

    public function placeholder(string | Closure | null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function getPlaceholder(): ?string
    {
        return $this->evaluate($this->placeholder);
    }

    public function tooltip(string | Closure | null $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    public function aggregate(Aggregate | string | null $aggregate): static
    {
        $this->aggregate = is_string($aggregate) ? Aggregate::from($aggregate) : $aggregate;

        return $this;
    }

    public function sum(): static
    {
        return $this->aggregate(Aggregate::Sum);
    }

    public function avg(): static
    {
        return $this->aggregate(Aggregate::Avg);
    }

    public function getAggregate(): ?Aggregate
    {
        return $this->aggregate;
    }

    /**
     * @param  Closure(mixed $state, Model $record): (string | null)  $callback
     */
    public function formatStateUsing(?Closure $callback): static
    {
        $this->formatStateUsing = $callback;

        return $this;
    }

    /**
     * Treat the output of `formatStateUsing()` as trusted HTML.
     */
    public function html(bool $condition = true): static
    {
        $this->isHtml = $condition;

        return $this;
    }

    /**
     * @param  Closure(Model $record): mixed  $callback
     */
    public function getStateUsing(?Closure $callback): static
    {
        $this->getStateUsing = $callback;

        return $this->readOnly();
    }

    public function hasCustomState(): bool
    {
        return $this->getStateUsing !== null;
    }

    /**
     * Whether the cell can be changed straight from read mode (toggles, stars).
     */
    public function canQuickEdit(Model $record): bool
    {
        return ! $this->isReadOnly($record) && (bool) $this->grid?->isEditable();
    }

    public function getState(Model $record): mixed
    {
        if ($this->getStateUsing) {
            return $this->evaluate($this->getStateUsing, ['record' => $record], [Model::class => $record, $record::class => $record]);
        }

        return data_get($record, $this->getAttribute());
    }

    /**
     * Value handed to the inline editor.
     */
    public function toEditorValue(mixed $state): mixed
    {
        return $state;
    }

    /**
     * Human label for values the editor cannot show by itself (relations).
     */
    public function getEditorLabel(Model $record, mixed $state): mixed
    {
        return null;
    }

    /**
     * Raw value used client-side for footer aggregates.
     */
    public function toAggregateValue(mixed $state): float | int | null
    {
        return null;
    }

    public function renderCell(Model $record): string
    {
        $state = $this->getState($record);

        if ($this->formatStateUsing) {
            $formatted = $this->evaluate($this->formatStateUsing, ['state' => $state, 'record' => $record], [Model::class => $record, $record::class => $record]);
            $html = $this->isHtml ? (string) $formatted : e((string) $formatted);
        } else {
            $html = $this->renderState($state, $record);
        }

        return $this->decorateDisplayedHtml($html, $state, $record);
    }

    /**
     * Prefix and suffix for one record, evaluated for the cell and the inline editor.
     *
     * @return array{prefix: string, suffix: string}
     */
    public function affixesFor(Model $record, mixed $state = null): array
    {
        $state ??= $this->getState($record);

        return [
            'prefix' => $this->affixText($this->prefix, $state, $record),
            'suffix' => $this->affixText($this->suffix, $state, $record),
        ];
    }

    protected function affixText(string | Closure | null $value, mixed $state, Model $record): string
    {
        if ($value === null) {
            return '';
        }

        $text = $this->evaluate($value, ['state' => $state, 'record' => $record], [Model::class => $record, $record::class => $record]);

        return filled($text) ? (string) $text : '';
    }

    protected function decorateDisplayedHtml(string $html, mixed $state, Model $record): string
    {
        $affixes = $this->affixesFor($record, $state);
        $body = $html;

        if ($affixes['prefix'] !== '' || $affixes['suffix'] !== '') {
            $body = ($affixes['prefix'] !== '' ? '<span class="fg-affix">' . e($affixes['prefix']) . '</span>' : '')
                . $html
                . ($affixes['suffix'] !== '' ? '<span class="fg-affix">' . e($affixes['suffix']) . '</span>' : '');
        }

        $url = $this->resolveUrl($state, $record);

        if ($url !== null) {
            $body = '<a class="fg-cell-link" href="' . e($url) . '" data-fg-link>' . $body . '</a>';
        }

        if ($this->isCopyable($record)) {
            $body .= '<button type="button" class="fg-copy" data-fg-copy="' . e($this->copyText($state)) . '" aria-label="' . e(__('filament-grid::grid.copy')) . '">'
                . '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M7 3.5A1.5 1.5 0 0 1 8.5 2h6A1.5 1.5 0 0 1 16 3.5v8a1.5 1.5 0 0 1-1.5 1.5H13V14h1.5A2.5 2.5 0 0 0 17 11.5v-8A2.5 2.5 0 0 0 14.5 1h-6A2.5 2.5 0 0 0 6 3.5V5h1V3.5Z"/><path d="M3.5 6A1.5 1.5 0 0 0 2 7.5v9A1.5 1.5 0 0 0 3.5 18h7a1.5 1.5 0 0 0 1.5-1.5v-9A1.5 1.5 0 0 0 10.5 6h-7ZM3 7.5a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 .5.5v9a.5.5 0 0 1-.5.5h-7a.5.5 0 0 1-.5-.5v-9Z"/></svg>'
                . '</button>';
        }

        return $body;
    }

    protected function resolveUrl(mixed $state, Model $record): ?string
    {
        if ($this->url === null || $this->url === false) {
            return null;
        }

        $url = $this->url === true
            ? (is_scalar($state) ? (string) $state : null)
            : $this->evaluate($this->url, ['state' => $state, 'record' => $record], [Model::class => $record, $record::class => $record]);

        if (! is_string($url) || blank($url)) {
            return null;
        }

        if ($this->url === true && ! $this->looksLikeUrl($url)) {
            return null;
        }

        return $url;
    }

    protected function looksLikeUrl(string $value): bool
    {
        return (bool) preg_match('#^(https?:)?//#i', $value) || str_starts_with(strtolower($value), 'mailto:');
    }

    protected function copyText(mixed $state): string
    {
        if (is_array($state)) {
            $parts = [];

            foreach ($state as $item) {
                if (is_scalar($item) || $item instanceof \Stringable) {
                    $parts[] = (string) $item;
                }
            }

            return implode(', ', $parts);
        }

        if (is_scalar($state) || $state instanceof \Stringable) {
            return (string) $state;
        }

        return '';
    }

    /**
     * Static prefix/suffix/url/copyable/pin sent with the column. Closures are resolved per row instead.
     *
     * @return array<string, mixed>
     */
    protected function getDisplayClientConfig(): array
    {
        $config = [];

        if (is_string($this->prefix)) {
            $config['prefix'] = $this->prefix;
        }

        if (is_string($this->suffix)) {
            $config['suffix'] = $this->suffix;
        }

        if ($this->url === true || $this->url instanceof Closure) {
            $config['url'] = true;
        } elseif (is_string($this->url)) {
            $config['url'] = $this->url;
        }

        if ($this->copyable !== null) {
            $config['copyable'] = $this->copyable instanceof Closure ? true : (bool) $this->copyable;
        }

        if ($this->pin !== null) {
            $config['pin'] = $this->pin;
        }

        return $config;
    }

    protected function renderState(mixed $state, Model $record): string
    {
        if (blank($state)) {
            return '';
        }

        return e(is_scalar($state) || $state instanceof \Stringable ? (string) $state : json_encode($state));
    }

    /**
     * Convert a value submitted by the editor into what is stored on the model.
     */
    public function dehydrate(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }

    public function fill(Model $record, mixed $value): void
    {
        $record->setAttribute($this->getAttribute(), $this->dehydrate($value));
    }

    public function afterSave(Model $record, mixed $value): void {}

    /**
     * @return array<string>
     */
    public function getEagerLoads(): array
    {
        return [];
    }

    public function qualifiedColumn(Builder $query): string
    {
        return $query->getModel()->qualifyColumn($this->getAttribute());
    }

    public function applySort(Builder $query, string $direction): void
    {
        $query->orderBy($this->qualifiedColumn($query), $direction);
    }

    /**
     * Add an OR condition matching the search term.
     */
    public function applySearch(Builder $query, string $term, string $operator): void
    {
        $query->orWhere($this->qualifiedColumn($query), $operator, '%' . $term . '%');
    }

    public function groupExpression(Builder $query, ?DateInterval $interval = null): string
    {
        return $query->getQuery()->getGrammar()->wrap($this->qualifiedColumn($query));
    }

    /**
     * @param  array<int | string | null>  $keys
     * @return array<string, string>
     */
    public function groupLabels(array $keys, ?DateInterval $interval = null): array
    {
        $labels = [];

        foreach ($keys as $key) {
            $labels[(string) $key] = blank($key) ? __('filament-grid::grid.none') : (string) $key;
        }

        return $labels;
    }

    /**
     * Extra column settings the editor or renderer needs in the browser.
     *
     * @return array<string, mixed>
     */
    protected function getExtraClientConfig(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toClientConfig(): array
    {
        return [
            'name' => $this->getName(),
            'label' => $this->getLabel(),
            'type' => $this->getType(),
            'editor' => $this->getEditor(),
            'readonly' => $this->getEditor() === null || ($this->isReadOnly instanceof Closure ? false : (bool) $this->isReadOnly),
            'required' => $this->isRequired instanceof Closure ? false : (bool) $this->isRequired,
            'optional' => $this->optional,
            'cardHidden' => $this->isCardHidden(),
            'width' => $this->getWidth(),
            'align' => $this->getAlignment(),
            'sortable' => $this->isSortable(),
            'searchable' => $this->isSearchable(),
            'aggregate' => $this->aggregate?->value,
            'placeholder' => $this->getPlaceholder(),
            'tooltip' => $this->evaluate($this->tooltip),
            'default' => $this->toEditorValue($this->getDefault()),
            ...$this->getDisplayClientConfig(),
            ...$this->getExtraClientConfig(),
        ];
    }

    protected function resolveDefaultClosureDependencyForEvaluationByName(string $parameterName): array
    {
        return match ($parameterName) {
            'column' => [$this],
            'grid' => [$this->grid],
            'livewire' => [$this->grid?->getLivewire()],
            default => [],
        };
    }
}
