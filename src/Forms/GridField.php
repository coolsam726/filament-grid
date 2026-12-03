<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Forms;

use Closure;
use Coolsam\FilamentGrid\Columns\Column;
use Coolsam\FilamentGrid\Concerns\HasNotebook;
use Coolsam\FilamentGrid\Filters\Filter;
use Coolsam\FilamentGrid\Grid;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Renderless;
use LogicException;

/**
 * An editable Odoo-style grid inside a form, like Odoo's one2many field.
 *
 * Lines are edited inline and kept in the form state; they are written to the
 * relationship (or the field's own array state) when the form is saved.
 * `relationship()` accepts a has-many, has-one, or belongs-to-many.
 */
class GridField extends Field
{
    use HasNotebook;

    protected string $view = 'filament-grid::forms.grid-field';

    /** @var array<Column> | Closure */
    protected array | Closure $gridColumns = [];

    protected string | Closure | null $relationship = null;

    protected ?Closure $modifyRelationshipQueryUsing = null;

    protected ?string $orderColumn = null;

    /** @var class-string<Model> | null */
    protected ?string $lineModel = null;

    protected bool | Closure $isAddable = true;

    protected bool | Closure $isDeletable = true;

    protected int $minimumRows = 3;

    protected bool | int | Closure $autosave = false;

    /** @var array<Filter> | Closure */
    protected array | Closure $filters = [];

    protected bool | Closure $hasCards = false;

    protected string | Closure | null $cardTitle = null;

    protected ?Grid $cachedGrid = null;

    /** @var Collection<string, Model> | null */
    protected ?Collection $cachedExistingRecords = null;

    /** @var array<string, array<int, string>> */
    protected array $pivotColumnsCache = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->default([]);

        $this->afterStateHydrated(static function (GridField $component, mixed $state): void {
            if (! is_array($state)) {
                $component->state([]);

                return;
            }

            if (array_is_list($state)) {
                $keyed = [];

                foreach ($state as $values) {
                    $keyed[(string) Str::uuid()] = (array) $values;
                }

                $component->state($keyed);
            }
        });

        $this->dehydrateStateUsing(static fn (?array $state): array => array_values($state ?? []));

        $this->rule(static fn (GridField $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($component): void {
            $component->validateLines((array) $value, $fail);
        });
    }

    /**
     * @param  array<Column> | Closure  $columns
     */
    public function gridColumns(array | Closure $columns): static
    {
        $this->gridColumns = $columns;
        $this->cachedGrid = null;

        return $this;
    }

    /**
     * Edit a has-many, has-one, or belongs-to-many relationship. Lines are synced when the form is saved.
     * A belongs-to-many detaches removed lines and, when `reorderable()` is set, stores the order on the pivot.
     */
    public function relationship(string | Closure | null $name = null, ?Closure $modifyQueryUsing = null): static
    {
        $this->relationship = $name ?? $this->getName();
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;

        $this->loadStateFromRelationshipsUsing(static function (GridField $component): void {
            $component->fillFromRelationship();
        });

        $this->saveRelationshipsUsing(static function (GridField $component): void {
            $component->saveToRelationship();
        });

        $this->dehydrated(false);

        return $this;
    }

    /**
     * Model used to render and validate lines when the field is not a relationship.
     *
     * @param  class-string<Model>  $model
     */
    public function lineModel(string $model): static
    {
        $this->lineModel = $model;

        return $this;
    }

    /**
     * Show the drag handle; with a relationship the order is saved to this column.
     */
    public function reorderable(?string $column = 'sort'): static
    {
        $this->orderColumn = $column;
        $this->cachedGrid = null;

        return $this;
    }

    /**
     * Predefined filters, shown in the search panel and applied in the browser
     * from the per-row `matchedFilters` tags (the same path as a read-only entry).
     *
     * @param  array<Filter> | Closure  $filters
     */
    public function filters(array | Closure $filters): static
    {
        $this->filters = $filters;
        $this->cachedGrid = null;

        return $this;
    }

    public function addable(bool | Closure $condition = true): static
    {
        $this->isAddable = $condition;

        return $this;
    }

    public function deletable(bool | Closure $condition = true): static
    {
        $this->isDeletable = $condition;

        return $this;
    }

    /**
     * Commit the line being edited into the form state once the user pauses (opt-in).
     * The form itself is not saved: that stays on Ctrl/Cmd+S and the Save button.
     *
     * @see Grid::autosave()
     */
    public function autosave(bool | int | Closure $debounce = true): static
    {
        $this->autosave = $debounce;
        $this->cachedGrid = null;

        return $this;
    }

    /**
     * Render each line as a card on phones (up to 640px wide). Off by default.
     *
     * @see Grid::cards()
     */
    public function cards(bool | Closure $condition = true): static
    {
        $this->hasCards = $condition;
        $this->cachedGrid = null;

        return $this;
    }

    /**
     * The column used as the card heading (default: the first text, badge or belongs-to column).
     *
     * @see Grid::cardTitle()
     */
    public function cardTitle(string | Closure | null $column): static
    {
        $this->cardTitle = $column;
        $this->cachedGrid = null;

        return $this;
    }

    public function minimumRows(int $rows): static
    {
        $this->minimumRows = max(0, $rows);

        return $this;
    }

    public function getMinimumRows(): int
    {
        return $this->minimumRows;
    }

    public function hasGridRelationship(): bool
    {
        return filled($this->evaluate($this->relationship));
    }

    public function getGridRelationship(): HasOneOrMany | BelongsToMany
    {
        $name = (string) $this->evaluate($this->relationship);
        $record = $this->getModelInstance();

        if (! $record || ! $record->isRelation($name)) {
            throw new LogicException("The relationship [{$name}] does not exist on the model [" . ($record ? $record::class : 'null') . '].');
        }

        $relation = $record->{$name}();

        if (! $relation instanceof HasOneOrMany && ! $relation instanceof BelongsToMany) {
            throw new LogicException('GridField supports has-many and belongs-to-many relationships; [' . $name . '] is ' . $relation::class . '.');
        }

        return $relation;
    }

    /**
     * @return class-string<Model>
     */
    protected function getLineModelClass(): string
    {
        if ($this->hasGridRelationship()) {
            return $this->getGridRelationship()->getRelated()::class;
        }

        return $this->lineModel ?? GridLine::class;
    }

    public function getGrid(): Grid
    {
        if ($this->cachedGrid) {
            return $this->cachedGrid;
        }

        $livewire = $this->getLivewire();
        $statePath = $this->getStatePath();

        $grid = Grid::make($livewire, 'field:' . $statePath)
            ->model($this->getLineModelClass())
            ->columns(array_map(fn (Column $column): Column => clone $column, (array) $this->evaluate($this->gridColumns)))
            ->editable(! $this->isDisabled())
            ->creatable(! $this->isDisabled() && (bool) $this->evaluate($this->isAddable))
            ->selectable(false)
            ->autosave($this->evaluate($this->autosave))
            ->cards($this->evaluate($this->hasCards))
            ->cardTitle($this->evaluate($this->cardTitle))
            ->forField($this->getKey(), $statePath)
            ->resolveFieldRecordUsing(fn (string $key): Model => $this->resolveLineRecord($key))
            ->preferencesKey(Str::of($livewire::class)->replace('\\', '.')->lower()->append(':' . $statePath)->toString());

        if ($this->orderColumn !== null) {
            $grid->reorderable($this->orderColumn);
        }

        $filters = $this->evaluate($this->filters);

        if (is_array($filters) && $filters !== []) {
            $grid->filters($filters);
        }

        if ($this->hasGridRelationship()) {
            $grid->query(function (): Builder {
                $query = $this->getGridRelationship()->getQuery();

                if ($this->modifyRelationshipQueryUsing) {
                    $query = $this->evaluate($this->modifyRelationshipQueryUsing, ['query' => $query], [Builder::class => $query]) ?? $query;
                }

                return clone $query;
            });
        }

        return $this->cachedGrid = $grid;
    }

    public function isLineDeletable(): bool
    {
        return ! $this->isDisabled() && (bool) $this->evaluate($this->isDeletable);
    }

    /**
     * Browser entry point (validate / render lines, relation search, quick create).
     *
     * @param  array<string, mixed>  $args
     */
    #[Exposed]
    #[Renderless]
    public function callGrid(string $method, array $args = []): mixed
    {
        return $this->getGrid()->handle($method, $args);
    }

    /**
     * @return Collection<string, Model>
     */
    public function getCachedExistingRecords(): Collection
    {
        if ($this->cachedExistingRecords) {
            return $this->cachedExistingRecords;
        }

        if (! $this->hasGridRelationship() || ! $this->getModelInstance()?->exists) {
            return $this->cachedExistingRecords = new Collection;
        }

        $relationship = $this->getGridRelationship();

        if ($relationship instanceof BelongsToMany) {
            $pivot = $this->pivotColumnsToLoad($relationship);

            if ($pivot !== []) {
                $relationship->withPivot($pivot);
            }
        }

        $query = $relationship->getQuery();

        if ($this->modifyRelationshipQueryUsing) {
            $query = $this->evaluate($this->modifyRelationshipQueryUsing, ['query' => $query], [Builder::class => $query]) ?? $query;
        }

        if ($relationship instanceof BelongsToMany && $this->orderColumn) {
            $query->orderBy($relationship->getTable() . '.' . $this->orderColumn);
        } elseif ($this->orderColumn) {
            $query->orderBy($relationship->getRelated()->qualifyColumn($this->orderColumn));
        }

        $query->orderBy($relationship->getRelated()->getQualifiedKeyName());

        $eagerLoads = array_merge([], ...array_map(fn (Column $column): array => $column->getEagerLoads(), array_values($this->getGrid()->getColumns())));

        $records = $query->with(array_unique($eagerLoads))->get()
            ->keyBy(fn (Model $record): string => 'record-' . $record->getKey());

        if ($relationship instanceof BelongsToMany) {
            $records->each(fn (Model $record) => $this->copyPivotAttributesOnto($record, $relationship));
        }

        return $this->cachedExistingRecords = $records;
    }

    public function fillFromRelationship(): void
    {
        $this->cachedExistingRecords = null;
        $presenter = $this->getGrid()->presenter();
        $state = [];

        foreach ($this->getCachedExistingRecords() as $key => $record) {
            $state[$key] = $presenter->present($record, $key)['values'];
        }

        $this->state($state);
    }

    public function saveToRelationship(): void
    {
        $relationship = $this->getGridRelationship();

        if ($relationship instanceof BelongsToMany) {
            $this->saveBelongsToMany($relationship);

            return;
        }

        $state = (array) $this->getState();
        $existing = $this->getCachedExistingRecords();
        $columns = $this->getGrid()->getColumns();

        $existing->except(array_keys($state))->each(fn (Model $record) => $record->delete());

        $position = 1;

        foreach ($state as $key => $values) {
            $record = $existing->get((string) $key) ?? $relationship->make();
            $values = (array) $values;

            foreach ($columns as $name => $column) {
                if (array_key_exists($name, $values) && ! $column->isReadOnly($record)) {
                    $column->fill($record, method_exists($column, 'prepareForValidation') ? $column->prepareForValidation($values[$name]) : $values[$name]);
                }
            }

            if ($this->orderColumn) {
                $record->setAttribute($this->orderColumn, $position++);
            }

            $record->save();

            foreach ($columns as $name => $column) {
                if (array_key_exists($name, $values) && ! $column->isReadOnly($record)) {
                    $column->afterSave($record, $values[$name]);
                }
            }
        }

        $this->fillFromRelationship();
    }

    protected function saveBelongsToMany(BelongsToMany $relationship): void
    {
        $state = (array) $this->getState();
        $existing = $this->getCachedExistingRecords();
        $columns = $this->getGrid()->getColumns();
        $pivotNames = $this->pivotValueColumns($relationship);
        $relatedKey = $relationship->getRelatedPivotKeyName();
        $keep = [];
        $position = 1;

        foreach ($state as $key => $values) {
            $values = (array) $values;
            $record = $existing->get((string) $key) ?? $relationship->getRelated()->newInstance();
            $pivot = [];

            foreach ($columns as $name => $column) {
                if (! array_key_exists($name, $values) || $column->isReadOnly($record)) {
                    continue;
                }

                $prepared = method_exists($column, 'prepareForValidation') ? $column->prepareForValidation($values[$name]) : $values[$name];

                if ($name === $relatedKey || $name === $this->orderColumn) {
                    continue;
                }

                if (in_array($name, $pivotNames, true)) {
                    $pivot[$name] = $column->dehydrate($prepared);

                    continue;
                }

                $column->fill($record, $prepared);
            }

            if ($this->orderColumn) {
                $pivot[$this->orderColumn] = $position++;
            }

            $record->save();

            if ($existing->has((string) $key)) {
                if ($pivot !== []) {
                    $relationship->updateExistingPivot($record->getKey(), $pivot);
                }
            } else {
                $relationship->attach($record->getKey(), $pivot);
            }

            $keep[] = $record->getKey();

            foreach ($columns as $name => $column) {
                if (! array_key_exists($name, $values) || $column->isReadOnly($record) || in_array($name, $pivotNames, true)) {
                    continue;
                }

                $column->afterSave($record, $values[$name]);
            }
        }

        $existing->each(function (Model $record) use ($relationship, $keep): void {
            if (! in_array($record->getKey(), $keep, false)) {
                $relationship->detach($record->getKey());
            }
        });

        $this->fillFromRelationship();
    }

    /**
     * Pivot columns the grid can fill, excluding the foreign keys and the order column.
     *
     * @return array<int, string>
     */
    protected function pivotValueColumns(BelongsToMany $relationship): array
    {
        $skip = array_filter([
            $relationship->getForeignPivotKeyName(),
            $relationship->getRelatedPivotKeyName(),
            $this->orderColumn,
            'created_at',
            'updated_at',
        ]);

        return array_values(array_diff($this->pivotTableColumns($relationship), $skip));
    }

    /**
     * @return array<int, string>
     */
    protected function pivotTableColumns(BelongsToMany $relationship): array
    {
        $table = $relationship->getTable();

        return $this->pivotColumnsCache[$table] ??= Schema::getColumnListing($table);
    }

    /**
     * @return array<int, string>
     */
    protected function pivotColumnsToLoad(BelongsToMany $relationship): array
    {
        $names = array_intersect(
            array_keys($this->getGrid()->getColumns()),
            $this->pivotValueColumns($relationship),
        );

        if ($this->orderColumn) {
            $names[] = $this->orderColumn;
        }

        return array_values(array_unique($names));
    }

    protected function copyPivotAttributesOnto(Model $record, BelongsToMany $relationship): void
    {
        if (! $record->relationLoaded('pivot')) {
            return;
        }

        $pivot = $record->getRelation('pivot');

        if (! $pivot instanceof Model) {
            return;
        }

        foreach ($this->pivotValueColumns($relationship) as $name) {
            if (! array_key_exists($name, $this->getGrid()->getColumns())) {
                continue;
            }

            $record->setAttribute($name, $pivot->getAttribute($name));
            $record->syncOriginalAttribute($name);
        }
    }

    /**
     * Base record a line is rendered from: the saved related record when there is one.
     */
    public function resolveLineRecord(string $key): Model
    {
        $existing = $this->getCachedExistingRecords()->get($key);

        if ($existing) {
            return clone $existing;
        }

        return $this->getGrid()->newRecord();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getInitialRows(): array
    {
        $grid = $this->getGrid();
        $presenter = $grid->presenter();
        $rows = [];
        $records = [];

        foreach ((array) $this->getState() as $key => $values) {
            $record = $this->resolveLineRecord((string) $key);

            foreach ($grid->getColumns() as $name => $column) {
                if (array_key_exists($name, (array) $values) && ! $column->isReadOnly($record)) {
                    $column->fill($record, method_exists($column, 'prepareForValidation') ? $column->prepareForValidation($values[$name]) : $values[$name]);
                }
            }

            $rows[] = $presenter->present($record, (string) $key);
            $records[] = $record;
        }

        return $grid->annotateFilterMatches($rows, $records);
    }

    /**
     * @param  array<string, array<string, mixed>>  $lines
     */
    public function validateLines(array $lines, Closure $fail): void
    {
        $endpoints = $this->getGrid()->endpoints();
        $line = 0;

        foreach ($lines as $key => $values) {
            $line++;
            $result = $endpoints->validateAndFill($this->resolveLineRecord((string) $key), (array) $values, isNew: true, notify: false);

            if (! $result['ok']) {
                $fail(__('filament-grid::grid.field.invalid_line', ['line' => $line, 'message' => reset($result['errors'])]));

                return;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getGridClientConfig(): array
    {
        $rows = $this->getInitialRows();
        $config = $this->getGrid()->toClientConfig([
            'initial' => ['mode' => 'rows', 'rows' => $rows, 'total' => count($rows), 'offset' => 0, 'limit' => count($rows)],
            'minimumRows' => $this->minimumRows,
            'notebook' => $this->hasNotebook() || $this->insideNotebook(),
        ]);

        $config['features']['deletable'] = $this->isLineDeletable();

        return $config;
    }
}
