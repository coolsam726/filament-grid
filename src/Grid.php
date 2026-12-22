<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid;

use Closure;
use Coolsam\FilamentGrid\Actions\BulkAction;
use Coolsam\FilamentGrid\Actions\RecordAction;
use Coolsam\FilamentGrid\Columns\Column;
use Coolsam\FilamentGrid\Enums\NewRowPosition;
use Coolsam\FilamentGrid\Filters\Filter;
use Coolsam\FilamentGrid\Support\GridEndpoints;
use Coolsam\FilamentGrid\Support\PreferenceStore;
use Coolsam\FilamentGrid\Support\RowPresenter;
use Filament\Support\Concerns\EvaluatesClosures;
use Filament\Support\Concerns\HasDefaultDataFormattingSettings;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Livewire\Component;
use LogicException;
use Throwable;

class Grid implements Htmlable
{
    use EvaluatesClosures;
    use HasDefaultDataFormattingSettings;

    /** @var Builder<Model> | Relation<Model, Model, mixed> | Closure | class-string<Model> | null */
    protected Builder | Relation | Closure | string | null $query = null;

    /** @var class-string<Model> | null */
    protected ?string $model = null;

    /** @var array<string, Column> */
    protected array $columns = [];

    /** @var array<string, Filter> */
    protected array $filters = [];

    /** @var array<string, BulkAction> */
    protected array $bulkActions = [];

    /** @var array<string, RecordAction> */
    protected array $recordActions = [];

    protected bool $recordActionsConfigured = false;

    protected bool | Closure $isEditable = false;

    public const DEFAULT_AUTOSAVE_DEBOUNCE = 800;

    protected bool | int | Closure $autosave = false;

    protected NewRowPosition $newRowPosition = NewRowPosition::Bottom;

    protected bool | Closure | null $isCreatable = null;

    protected string | Closure | null $createUrl = null;

    protected ?string $reorderColumn = null;

    protected bool | Closure $hasCards = false;

    protected string | Closure | null $cardTitle = null;

    protected bool | Closure $isSelectable = true;

    protected bool | Closure | null $isMultiEditable = null;

    protected int $perPage;

    /** @var array<int> */
    protected array $perPageOptions;

    protected ?string $defaultSortColumn = null;

    protected string $defaultSortDirection = 'asc';

    protected ?string $defaultGroup = null;

    protected ?Closure $recordUrl = null;

    protected ?Closure $canEditRecord = null;

    protected ?Closure $canCreate = null;

    protected ?Closure $canDeleteRecord = null;

    protected ?Closure $createRecordUsing = null;

    protected ?Closure $saveRecordUsing = null;

    protected ?Closure $mutateRecordBeforeCreateUsing = null;

    protected ?string $preferencesDriver = null;

    protected ?string $preferencesKey = null;

    protected string | Closure | null $emptyStateHeading = null;

    protected string | Closure | null $emptyStateDescription = null;

    protected ?string $componentKey = null;

    protected ?string $statePath = null;

    protected ?Closure $resolveFieldRecordUsing = null;

    final public function __construct(protected Component $livewire, protected string $name = 'default')
    {
        $this->evaluationIdentifier = 'grid';
        $this->perPage = (int) config('filament-grid.per_page', 10);
        $this->perPageOptions = (array) config('filament-grid.per_page_options', [10, 15, 20]);
    }

    public static function make(Component $livewire, string $name = 'default'): static
    {
        return app(static::class, ['livewire' => $livewire, 'name' => $name]);
    }

    public function getLivewire(): Component
    {
        return $this->livewire;
    }

    public function getName(): string
    {
        return $this->name;
    }

    // ---------------------------------------------------------------------
    // Data source
    // ---------------------------------------------------------------------

    /**
     * @param  Builder<Model> | Relation<Model, Model, mixed> | Closure | class-string<Model>  $query
     */
    public function query(Builder | Relation | Closure | string $query): static
    {
        $this->query = $query;

        return $this;
    }

    /**
     * @param  class-string<Model>  $model
     */
    public function model(string $model): static
    {
        $this->model = $model;

        return $this;
    }

    /**
     * @return Builder<Model> | Relation<Model, Model, mixed>
     */
    protected function resolveQuerySource(): Builder | Relation
    {
        $query = $this->evaluate($this->query);

        if (is_string($query)) {
            $query = $query::query();
        }

        if ($query === null && $this->model) {
            $query = $this->model::query();
        }

        if (! $query instanceof Builder && ! $query instanceof Relation) {
            throw new LogicException('Grid [' . $this->name . '] needs a query() or model().');
        }

        return $query;
    }

    /**
     * A fresh, unsorted Eloquent query for the grid's records.
     *
     * @return Builder<Model>
     */
    public function getQuery(): Builder
    {
        $source = $this->resolveQuerySource();

        return $source instanceof Relation ? (clone $source)->getQuery() : clone $source;
    }

    public function getModelInstance(): Model
    {
        if ($this->model) {
            return new $this->model;
        }

        return $this->resolveQuerySource() instanceof Relation
            ? $this->resolveQuerySource()->getRelated()
            : $this->resolveQuerySource()->getModel();
    }

    /**
     * A new, unsaved record, scoped to the grid's relationship when there is one.
     */
    public function newRecord(): Model
    {
        if ($this->query !== null) {
            $source = $this->resolveQuerySource();

            if ($source instanceof Relation && method_exists($source, 'make')) {
                return $source->make();
            }
        }

        return $this->getModelInstance()->newInstance();
    }

    // ---------------------------------------------------------------------
    // Columns, filters, actions
    // ---------------------------------------------------------------------

    /**
     * @param  array<Column>  $columns
     */
    public function columns(array $columns): static
    {
        $this->columns = [];

        foreach ($columns as $column) {
            $column->grid($this);
            $this->columns[$column->getName()] = $column;
        }

        return $this;
    }

    /**
     * @return array<string, Column>
     */
    public function getColumns(): array
    {
        return array_filter($this->columns, fn (Column $column): bool => ! $column->isHidden());
    }

    public function getColumn(string $name): ?Column
    {
        return $this->getColumns()[$name] ?? null;
    }

    /**
     * @param  array<Filter>  $filters
     */
    public function filters(array $filters): static
    {
        $this->filters = [];

        foreach ($filters as $filter) {
            $this->filters[$filter->getName()] = $filter;
        }

        return $this;
    }

    /**
     * @return array<string, Filter>
     */
    public function getFilters(): array
    {
        return $this->filters;
    }

    /**
     * @param  array<BulkAction>  $actions
     */
    public function bulkActions(array $actions): static
    {
        $this->bulkActions = [];

        foreach ($actions as $action) {
            $action->grid($this);
            $this->bulkActions[$action->getName()] = $action;
        }

        return $this;
    }

    /**
     * @return array<string, BulkAction>
     */
    public function getBulkActions(): array
    {
        return array_filter($this->bulkActions, fn (BulkAction $action): bool => $action->isAuthorized());
    }

    /**
     * Per-record actions (View, Edit, Delete, …). Passing this replaces any defaults
     * a listing page would have added, including an empty list.
     *
     * @param  array<RecordAction>  $actions
     */
    public function recordActions(array $actions): static
    {
        $this->recordActionsConfigured = true;
        $this->recordActions = [];

        foreach ($actions as $action) {
            $action->grid($this);
            $this->recordActions[$action->getName()] = $action;
        }

        return $this;
    }

    public function hasRecordActionsConfigured(): bool
    {
        return $this->recordActionsConfigured;
    }

    /**
     * Every registered record action, including ones a particular row may not see.
     * Authorization is checked per record.
     *
     * @return array<string, RecordAction>
     */
    public function getRecordActions(): array
    {
        return $this->recordActions;
    }

    /**
     * Actions this record is allowed to show. Empty when the row should have no menu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recordActionsFor(Model $record): array
    {
        $actions = [];

        foreach ($this->recordActions as $action) {
            if (! $action->isVisible($record) || ! $action->isAuthorized($record)) {
                continue;
            }

            $config = $action->toClientConfig($record);

            if (blank($config['url'] ?? null) && ! $action->hasServerAction()) {
                continue;
            }

            $actions[] = $config;
        }

        return $actions;
    }

    /**
     * Which predefined filters each already-loaded record matches, so a read-only
     * field or entry can filter in the browser without a second query.
     *
     * Row keys are the grid key (`record-{id}` in a field, the primary key on a page).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  iterable<Model>  $records
     * @return array<int, array<string, mixed>>
     */
    public function annotateFilterMatches(array $rows, iterable $records): array
    {
        $filters = $this->getFilters();

        if ($filters === [] || $rows === []) {
            return $rows;
        }

        try {
            $base = $this->getQuery();
        } catch (LogicException) {
            return $rows;
        }

        $ids = [];
        $recordList = [];

        foreach ($records as $record) {
            $recordList[] = $record;

            if ($record->getKey() !== null) {
                $ids[] = $record->getKey();
            }
        }

        $ids = array_values(array_unique($ids, SORT_REGULAR));

        /** @var array<string, array<int, string>> $matched */
        $matched = [];

        if ($ids !== []) {
            foreach ($filters as $name => $filter) {
                try {
                    $query = clone $base;
                    $query->whereKey($ids);
                    $filter->apply($query);

                    foreach ($query->pluck($query->getModel()->getKeyName()) as $id) {
                        $matched[(string) $id][] = $name;
                    }
                } catch (Throwable) {
                    continue;
                }
            }
        }

        $filterNames = array_keys($filters);

        foreach ($rows as $index => $row) {
            $record = $recordList[$index] ?? null;

            if ($record instanceof Model && $record->getKey() === null) {
                $rows[$index]['matchedFilters'] = $filterNames;

                continue;
            }

            $key = (string) ($row['key'] ?? '');
            $id = str_starts_with($key, 'record-') ? substr($key, strlen('record-')) : $key;
            $rows[$index]['matchedFilters'] = $matched[$id] ?? [];
        }

        return $rows;
    }

    // ---------------------------------------------------------------------
    // Behaviour
    // ---------------------------------------------------------------------

    /**
     * Edit rows inline. New rows are added at the bottom unless told otherwise.
     */
    public function editable(bool | NewRowPosition | Closure $condition = true): static
    {
        if ($condition instanceof NewRowPosition) {
            $this->newRowPosition = $condition;
            $condition = true;
        }

        $this->isEditable = $condition;

        return $this;
    }

    public function isEditable(): bool
    {
        return (bool) $this->evaluate($this->isEditable);
    }

    /**
     * Save a row on its own once the user pauses typing. Off by default.
     *
     * `true` uses {@see DEFAULT_AUTOSAVE_DEBOUNCE} ms, an int is the debounce in ms (zero or less turns it off).
     * Only the row is saved (the record in a list, the line in a form field): the parent form is never
     * autosaved, it still saves with Ctrl/Cmd+S or its Save button.
     */
    public function autosave(bool | int | Closure $debounce = true): static
    {
        $this->autosave = $debounce;

        return $this;
    }

    /**
     * Autosave debounce in milliseconds, or null when autosave is off (or the grid is not editable).
     */
    public function getAutosaveDebounce(): ?int
    {
        $debounce = $this->evaluate($this->autosave);

        if (! $this->isEditable() || $debounce === false || $debounce === null) {
            return null;
        }

        $debounce = $debounce === true ? self::DEFAULT_AUTOSAVE_DEBOUNCE : (int) $debounce;

        return $debounce > 0 ? $debounce : null;
    }

    public function newRowPosition(NewRowPosition $position): static
    {
        $this->newRowPosition = $position;

        return $this;
    }

    public function getNewRowPosition(): NewRowPosition
    {
        return $this->newRowPosition;
    }

    /**
     * Whether the "New" button is wanted at all. When the grid is inline-editable it adds a line; otherwise it
     * goes to {@see createUrl()} (when there is one). `creatable(false)` hides it either way.
     */
    public function creatable(bool | Closure $condition = true): static
    {
        $this->isCreatable = $condition;

        return $this;
    }

    protected function wantsCreate(): bool
    {
        return $this->isCreatable === null ? true : (bool) $this->evaluate($this->isCreatable);
    }

    /**
     * Whether "New" / "Add a line" creates rows inline: needs an inline-editable grid.
     */
    public function isCreatable(): bool
    {
        return $this->wantsCreate() && $this->isEditable() && $this->canCreate();
    }

    /**
     * Full-page create URL, used by "New" when the grid is not inline-editable.
     */
    public function createUrl(string | Closure | null $url): static
    {
        $this->createUrl = $url;

        return $this;
    }

    public function getCreateUrl(): ?string
    {
        if ($this->createUrl === null || ! $this->wantsCreate() || ! $this->canCreate()) {
            return null;
        }

        $url = $this->evaluate($this->createUrl);

        return filled($url) ? (string) $url : null;
    }

    /**
     * Show Odoo's drag handle and persist the order in this integer column.
     */
    public function reorderable(?string $column = 'sort'): static
    {
        $this->reorderColumn = $column;

        return $this;
    }

    public function getReorderColumn(): ?string
    {
        return $this->reorderColumn;
    }

    public function isReorderable(): bool
    {
        return $this->reorderColumn !== null;
    }

    /**
     * Render each record as a card on phones (viewport up to 640px). Wider screens keep the table.
     * Off by default: a grid that does not opt in is the same table at every width.
     */
    public function cards(bool | Closure $condition = true): static
    {
        $this->hasCards = $condition;

        return $this;
    }

    public function hasCards(): bool
    {
        return (bool) $this->evaluate($this->hasCards);
    }

    /**
     * The column shown as the card's heading. By default it is the first visible text, badge or
     * belongs-to column. The title is left out of the card body.
     */
    public function cardTitle(string | Closure | null $column): static
    {
        $this->cardTitle = $column;

        return $this;
    }

    public function getCardTitle(): ?string
    {
        $column = $this->evaluate($this->cardTitle);

        return filled($column) ? (string) $column : null;
    }

    public function selectable(bool | Closure $condition = true): static
    {
        $this->isSelectable = $condition;

        return $this;
    }

    public function isSelectable(): bool
    {
        return (bool) $this->evaluate($this->isSelectable);
    }

    /**
     * Editing a cell while several rows are selected updates all of them (after confirmation).
     */
    public function multiEdit(bool | Closure $condition = true): static
    {
        $this->isMultiEditable = $condition;

        return $this;
    }

    public function isMultiEditable(): bool
    {
        if ($this->isMultiEditable === null) {
            return $this->isEditable() && $this->isSelectable();
        }

        return (bool) $this->evaluate($this->isMultiEditable);
    }

    public function perPage(int $perPage): static
    {
        $this->perPage = max(1, $perPage);

        return $this;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    /**
     * Page sizes offered in the pager menu. Pass an empty array to hide the menu.
     *
     * @param  array<int>  $options
     */
    public function perPageOptions(array $options): static
    {
        $this->perPageOptions = $options;

        return $this;
    }

    /**
     * @return array<int>
     */
    public function getPerPageOptions(): array
    {
        if ($this->perPageOptions === []) {
            return [];
        }

        $options = array_map(fn ($option): int => max(1, min(500, (int) $option)), [...$this->perPageOptions, $this->perPage]);
        $options = array_values(array_unique($options));
        sort($options);

        return $options;
    }

    /**
     * The page size to start with: the user's saved choice when it is still offered, otherwise `perPage()`.
     *
     * @param  array<string, mixed> | null  $preferences
     */
    public function resolvePerPage(?array $preferences): int
    {
        $preferred = (int) ($preferences['perPage'] ?? 0);

        return in_array($preferred, $this->getPerPageOptions(), true) ? $preferred : $this->perPage;
    }

    public function defaultSort(string $column, string $direction = 'asc'): static
    {
        $this->defaultSortColumn = $column;
        $this->defaultSortDirection = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return $this;
    }

    /**
     * @return array{column: string, direction: string} | null
     */
    public function getDefaultSort(): ?array
    {
        if ($this->defaultSortColumn) {
            return ['column' => $this->defaultSortColumn, 'direction' => $this->defaultSortDirection];
        }

        return null;
    }

    public function defaultGroup(?string $column): static
    {
        $this->defaultGroup = $column;

        return $this;
    }

    public function getDefaultGroup(): ?string
    {
        return $this->defaultGroup;
    }

    /**
     * @param  Closure(Model $record): (string | null)  $callback
     */
    public function recordUrl(?Closure $callback): static
    {
        $this->recordUrl = $callback;

        return $this;
    }

    public function getRecordUrl(Model $record): ?string
    {
        return $this->recordUrl ? $this->evaluate($this->recordUrl, ['record' => $record], [Model::class => $record, $record::class => $record]) : null;
    }

    public function hasRecordUrl(): bool
    {
        return $this->recordUrl !== null;
    }

    // ---------------------------------------------------------------------
    // Authorization
    // ---------------------------------------------------------------------

    /**
     * @param  Closure(Model $record): bool  $callback
     */
    public function canEditRecordUsing(?Closure $callback): static
    {
        $this->canEditRecord = $callback;

        return $this;
    }

    /**
     * @param  Closure(): bool  $callback
     */
    public function canCreateUsing(?Closure $callback): static
    {
        $this->canCreate = $callback;

        return $this;
    }

    /**
     * @param  Closure(Model $record): bool  $callback
     */
    public function canDeleteRecordUsing(?Closure $callback): static
    {
        $this->canDeleteRecord = $callback;

        return $this;
    }

    public function canEditRecord(Model $record): bool
    {
        if (! $this->isEditable()) {
            return false;
        }

        return $this->canEditRecord ? (bool) $this->evaluate($this->canEditRecord, ['record' => $record], [Model::class => $record, $record::class => $record]) : true;
    }

    public function canCreate(): bool
    {
        return $this->canCreate ? (bool) $this->evaluate($this->canCreate) : true;
    }

    public function canDeleteRecord(Model $record): bool
    {
        return $this->canDeleteRecord ? (bool) $this->evaluate($this->canDeleteRecord, ['record' => $record], [Model::class => $record, $record::class => $record]) : true;
    }

    // ---------------------------------------------------------------------
    // Persistence hooks
    // ---------------------------------------------------------------------

    /**
     * @param  Closure(array<string, mixed> $data, Model $record): Model  $callback
     */
    public function createRecordUsing(?Closure $callback): static
    {
        $this->createRecordUsing = $callback;

        return $this;
    }

    /**
     * @param  Closure(Model $record, array<string, mixed> $data): mixed  $callback
     */
    public function saveRecordUsing(?Closure $callback): static
    {
        $this->saveRecordUsing = $callback;

        return $this;
    }

    /**
     * Adjust a new record (set owner, defaults...) right before it is first saved.
     *
     * @param  Closure(Model $record): mixed  $callback
     */
    public function mutateRecordBeforeCreateUsing(?Closure $callback): static
    {
        $this->mutateRecordBeforeCreateUsing = $callback;

        return $this;
    }

    public function getCreateRecordUsing(): ?Closure
    {
        return $this->createRecordUsing;
    }

    public function getSaveRecordUsing(): ?Closure
    {
        return $this->saveRecordUsing;
    }

    public function getMutateRecordBeforeCreateUsing(): ?Closure
    {
        return $this->mutateRecordBeforeCreateUsing;
    }

    // ---------------------------------------------------------------------
    // Preferences & presentation
    // ---------------------------------------------------------------------

    public function preferencesDriver(?string $driver): static
    {
        $this->preferencesDriver = $driver;

        return $this;
    }

    public function getPreferencesDriver(): string
    {
        return $this->preferencesDriver ?? (string) config('filament-grid.preferences.driver', 'local');
    }

    public function preferencesKey(?string $key): static
    {
        $this->preferencesKey = $key;

        return $this;
    }

    public function getPreferencesKey(): string
    {
        return $this->preferencesKey ?? Str::of($this->livewire::class)->replace('\\', '.')->lower()->append(':' . $this->name)->toString();
    }

    public function emptyState(string | Closure | null $heading, string | Closure | null $description = null): static
    {
        $this->emptyStateHeading = $heading;
        $this->emptyStateDescription = $description;

        return $this;
    }

    /**
     * Bind the grid to a form field (one-to-many editing). Rows then live in the
     * field's state instead of being saved one by one.
     */
    public function forField(string $componentKey, string $statePath): static
    {
        $this->componentKey = $componentKey;
        $this->statePath = $statePath;

        return $this;
    }

    /**
     * @param  Closure(string $key): Model  $callback
     */
    public function resolveFieldRecordUsing(?Closure $callback): static
    {
        $this->resolveFieldRecordUsing = $callback;

        return $this;
    }

    /**
     * Record a form-field line is validated and rendered on.
     */
    public function resolveFieldRecord(string $key): Model
    {
        return $this->resolveFieldRecordUsing ? ($this->resolveFieldRecordUsing)($key) : $this->newRecord();
    }

    public function isFieldMode(): bool
    {
        return $this->componentKey !== null;
    }

    public function presenter(): RowPresenter
    {
        return new RowPresenter($this);
    }

    public function endpoints(): GridEndpoints
    {
        return new GridEndpoints($this);
    }

    /**
     * Entry point for every browser → server grid call.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function handle(string $method, array $arguments = []): mixed
    {
        return $this->endpoints()->handle($method, $arguments);
    }

    /**
     * Apply a saved column order. Unknown names are dropped. Columns missing from the
     * saved list keep their relative order at the end, so a newly added column still appears.
     *
     * @param  array<int, array<string, mixed>>  $columns
     * @param  array<int, mixed>  $order
     * @return array<int, array<string, mixed>>
     */
    protected function sortColumnsByOrder(array $columns, array $order): array
    {
        if ($order === []) {
            return $columns;
        }

        $byName = [];

        foreach ($columns as $column) {
            $byName[(string) ($column['name'] ?? '')] = $column;
        }

        $sorted = [];

        foreach ($order as $name) {
            $name = (string) $name;

            if (! isset($byName[$name])) {
                continue;
            }

            $sorted[] = $byName[$name];
            unset($byName[$name]);
        }

        foreach ($columns as $column) {
            $name = (string) ($column['name'] ?? '');

            if (isset($byName[$name])) {
                $sorted[] = $column;
            }
        }

        return $sorted;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function toClientConfig(array $extra = []): array
    {
        $columns = array_values(array_map(fn (Column $column): array => $column->toClientConfig(), $this->getColumns()));

        $driver = $this->getPreferencesDriver();
        $preferencesValue = $driver === 'database' ? app(PreferenceStore::class)->get($this->getPreferencesKey()) : null;
        $columns = $this->sortColumnsByOrder($columns, (array) ($preferencesValue['order'] ?? []));

        $groupables = [];

        foreach ($this->getColumns() as $column) {
            if (! $column->isGroupable()) {
                continue;
            }

            $groupables[] = [
                'column' => $column->getName(),
                'label' => $column->getLabel(),
                'intervals' => array_map(fn ($interval): array => ['value' => $interval->value, 'label' => $interval->label()], $column->getGroupIntervals()),
            ];
        }

        return [
            'mode' => $this->isFieldMode() ? 'field' : 'page',
            'name' => $this->name,
            'componentKey' => $this->componentKey,
            'statePath' => $this->statePath,
            'columns' => $columns,
            'features' => [
                'editable' => $this->isEditable(),
                'creatable' => $this->isCreatable(),
                'createUrl' => $this->isFieldMode() ? null : $this->getCreateUrl(),
                'newRowPosition' => $this->newRowPosition->value,
                'reorderable' => $this->isReorderable(),
                'reorderColumn' => $this->reorderColumn,
                'selectable' => $this->isSelectable() && ! $this->isFieldMode(),
                'autosave' => $this->getAutosaveDebounce(),
                'multiEdit' => $this->isMultiEditable() && ! $this->isFieldMode(),
                'deletable' => $this->isFieldMode() && $this->isEditable(),
                'searchable' => collect($this->getColumns())->contains(fn (Column $column): bool => $column->isSearchable()),
                'openRecords' => $this->hasRecordUrl(),
                'cards' => $this->hasCards(),
                'cardTitle' => $this->hasCards() ? $this->getCardTitle() : null,
            ],
            'filters' => array_values(array_map(fn (Filter $filter): array => $filter->toClientConfig(), $this->getFilters())),
            'groupables' => $groupables,
            'bulkActions' => array_values(array_map(fn (BulkAction $action): array => $action->toClientConfig(), $this->getBulkActions())),
            'perPage' => $this->perPage,
            'perPageOptions' => $this->isFieldMode() ? [] : $this->getPerPageOptions(),
            'defaultSort' => $this->getDefaultSort() ?? ($this->isReorderable() ? ['column' => '__sequence', 'direction' => 'asc'] : null),
            'defaultGroup' => $this->defaultGroup,
            'preferences' => [
                'driver' => $driver,
                'key' => $this->getPreferencesKey(),
                'value' => $preferencesValue,
            ],
            'emptyState' => [
                'heading' => $this->evaluate($this->emptyStateHeading) ?? __('filament-grid::grid.empty.heading'),
                'description' => $this->evaluate($this->emptyStateDescription),
            ],
            'translations' => static::getClientTranslations(),
            ...$extra,
        ];
    }

    /**
     * The browser reads keys straight from this array, so a key missing from the current locale
     * falls back to the app's fallback locale, then to the English that ships with the package.
     *
     * @return array<string, mixed>
     */
    public static function getClientTranslations(): array
    {
        $translator = app('translator');
        $layers = array_unique(['en', $translator->getFallback(), $translator->getLocale()]);

        return array_replace_recursive(...array_map(function (string $locale) use ($translator): array {
            $lines = $translator->get('filament-grid::grid', [], $locale, false);

            return is_array($lines) ? $lines : [];
        }, $layers));
    }

    public function toHtml(): string
    {
        $initial = $this->endpoints()->fetch($this->endpoints()->defaultParams());

        return view('filament-grid::grid', [
            'grid' => $this,
            'config' => $this->toClientConfig(['initial' => $initial]),
        ])->render();
    }

    protected function resolveDefaultClosureDependencyForEvaluationByName(string $parameterName): array
    {
        return match ($parameterName) {
            'grid' => [$this],
            'livewire' => [$this->livewire],
            default => [],
        };
    }
}
