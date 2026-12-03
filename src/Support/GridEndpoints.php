<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Support;

use Coolsam\FilamentGrid\Columns\BelongsToColumn;
use Coolsam\FilamentGrid\Columns\Column;
use Coolsam\FilamentGrid\Columns\NumberColumn;
use Coolsam\FilamentGrid\Columns\TagsColumn;
use Coolsam\FilamentGrid\Enums\DateInterval;
use Coolsam\FilamentGrid\Enums\NewRowPosition;
use Coolsam\FilamentGrid\Grid;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Server side of the grid: every browser call lands here through {@see Grid::handle()}.
 *
 * Arguments arrive straight from the browser, so every column, filter and
 * action name is checked against the grid definition before use.
 */
class GridEndpoints
{
    public function __construct(protected Grid $grid) {}

    /**
     * @param  array<string, mixed>  $args
     */
    public function handle(string $method, array $args): mixed
    {
        if ($this->grid->isFieldMode()) {
            return match ($method) {
                'validateRow' => $this->validateRow((string) ($args['key'] ?? ''), (array) ($args['values'] ?? [])),
                'presentRows' => $this->presentRows((array) ($args['rows'] ?? [])),
                'search' => $this->search((string) ($args['column'] ?? ''), (string) ($args['search'] ?? ''), (int) ($args['offset'] ?? 0), (array) ($args['exclude'] ?? [])),
                'quickCreate' => $this->quickCreate((string) ($args['column'] ?? ''), (string) ($args['search'] ?? '')),
                'savePreferences' => $this->savePreferences((array) ($args['value'] ?? [])),
                default => throw new InvalidArgumentException("Unknown grid method [{$method}]."),
            };
        }

        return match ($method) {
            'fetch' => $this->fetch((array) ($args['params'] ?? [])),
            'fetchGroup' => $this->fetchGroup((array) ($args['params'] ?? []), $args['group'] ?? null, (int) ($args['offset'] ?? 0)),
            'saveRow' => $this->saveRow((string) ($args['key'] ?? ''), (array) ($args['values'] ?? [])),
            'createRow' => $this->createRow((array) ($args['values'] ?? []), (array) ($args['context'] ?? [])),
            'bulkUpdate' => $this->bulkUpdate((array) ($args['keys'] ?? []), (string) ($args['column'] ?? ''), $args['value'] ?? null),
            'reorder' => $this->reorder((array) ($args['keys'] ?? [])),
            'search' => $this->search((string) ($args['column'] ?? ''), (string) ($args['search'] ?? ''), (int) ($args['offset'] ?? 0), (array) ($args['exclude'] ?? [])),
            'quickCreate' => $this->quickCreate((string) ($args['column'] ?? ''), (string) ($args['search'] ?? '')),
            'prepareBulkAction' => $this->prepareBulkAction((string) ($args['action'] ?? ''), (array) ($args['selection'] ?? [])),
            'runBulkAction' => $this->runBulkAction((string) ($args['action'] ?? ''), (array) ($args['selection'] ?? [])),
            'recordAction' => $this->recordAction((string) ($args['action'] ?? ''), (string) ($args['key'] ?? '')),
            'savePreferences' => $this->savePreferences((array) ($args['value'] ?? [])),
            default => throw new InvalidArgumentException("Unknown grid method [{$method}]."),
        };
    }

    // ---------------------------------------------------------------------
    // Reading
    // ---------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function defaultParams(): array
    {
        $sort = $this->grid->getDefaultSort() ?? ($this->grid->isReorderable() ? ['column' => '__sequence', 'direction' => 'asc'] : null);

        return [
            'offset' => 0,
            'limit' => $this->grid->resolvePerPage(
                $this->grid->getPreferencesDriver() === 'database' ? app(PreferenceStore::class)->get($this->grid->getPreferencesKey()) : null,
            ),
            'sort' => $sort,
            'search' => [],
            'filters' => array_keys(array_filter($this->grid->getFilters(), fn ($filter): bool => $filter->isDefault())),
            'groupBy' => $this->grid->getColumn((string) $this->grid->getDefaultGroup())?->isGroupable() ? ['column' => $this->grid->getDefaultGroup(), 'interval' => null] : null,
        ];
    }

    /**
     * Filters and search facets, without sorting or paging.
     *
     * @param  array<string, mixed>  $params
     * @return Builder<Model>
     */
    public function baseQuery(array $params): Builder
    {
        $query = $this->grid->getQuery();

        $filters = Arr::only($this->grid->getFilters(), array_map('strval', (array) ($params['filters'] ?? [])));

        foreach (collect($filters)->groupBy(fn ($filter): string => $filter->getGroup()) as $group) {
            $query->where(function (Builder $query) use ($group): void {
                foreach ($group as $filter) {
                    $query->orWhere(fn (Builder $query) => $filter->apply($query));
                }
            });
        }

        $operator = $query->getModel()->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        foreach ((array) ($params['search'] ?? []) as $facet) {
            $column = $this->grid->getColumn((string) ($facet['column'] ?? ''));
            $terms = array_filter(array_map('strval', (array) ($facet['terms'] ?? [])), 'filled');

            if (! $column?->isSearchable() || $terms === []) {
                continue;
            }

            $query->where(function (Builder $query) use ($column, $terms, $operator): void {
                foreach ($terms as $term) {
                    $column->applySearch($query, $term, $operator);
                }
            });
        }

        return $query;
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<string, mixed> | null  $sort
     */
    protected function applySort(Builder $query, ?array $sort): void
    {
        $direction = strtolower((string) ($sort['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $columnName = (string) ($sort['column'] ?? '');

        if ($columnName === '__sequence' && $this->grid->isReorderable()) {
            $query->orderBy($query->getModel()->qualifyColumn((string) $this->grid->getReorderColumn()), $direction);
        } elseif (($column = $this->grid->getColumn($columnName)) && $column->isSortable()) {
            $column->applySort($query, $direction);
        }

        $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);
    }

    /**
     * @return array<string>
     */
    protected function eagerLoads(): array
    {
        return array_values(array_unique(array_merge(...array_values(array_map(
            fn (Column $column): array => $column->getEagerLoads(),
            $this->grid->getColumns(),
        )) ?: [[]])));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{column: Column, interval: ?DateInterval} | null
     */
    protected function resolveGroupBy(array $params): ?array
    {
        $groupBy = $params['groupBy'] ?? null;

        if (! is_array($groupBy)) {
            return null;
        }

        $column = $this->grid->getColumn((string) ($groupBy['column'] ?? ''));

        if (! $column?->isGroupable()) {
            return null;
        }

        $interval = DateInterval::tryFrom((string) ($groupBy['interval'] ?? ''));

        if ($interval && ! in_array($interval, $column->getGroupIntervals(), true)) {
            $interval = null;
        }

        if (! $interval && $column->getGroupIntervals() !== []) {
            $interval = $column->getGroupIntervals()[0];
        }

        return ['column' => $column, 'interval' => $interval];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function fetch(array $params): array
    {
        $limit = max(1, min(500, (int) ($params['limit'] ?? $this->grid->getPerPage())));
        $offset = max(0, (int) ($params['offset'] ?? 0));

        if ($groupBy = $this->resolveGroupBy($params)) {
            return $this->fetchGroups($params, $groupBy['column'], $groupBy['interval'], $offset, $limit);
        }

        $query = $this->baseQuery($params);
        $total = (clone $query)->count();

        if ($offset >= $total && $total > 0) {
            $offset = (int) (floor(($total - 1) / $limit) * $limit);
        }

        $this->applySort($query, $params['sort'] ?? null);

        $records = $query->with($this->eagerLoads())->offset($offset)->limit($limit)->get();

        return [
            'mode' => 'rows',
            'rows' => $this->grid->presenter()->presentMany($records),
            'total' => $total,
            'offset' => $offset,
            'limit' => $limit,
        ];
    }

    /**
     * @return array<string, Column>
     */
    protected function aggregateColumns(): array
    {
        return array_filter(
            $this->grid->getColumns(),
            fn (Column $column): bool => $column->getAggregate() !== null && $column instanceof NumberColumn && ! $column->hasCustomState(),
        );
    }

    /**
     * @param  Builder<Model>  $query
     * @return array<string>
     */
    protected function aggregateSelects(Builder $query): array
    {
        $grammar = $query->getQuery()->getGrammar();
        $selects = [];
        $index = 0;

        foreach ($this->aggregateColumns() as $column) {
            $selects[] = $column->getAggregate()->sqlFunction() . '(' . $grammar->wrap($column->qualifiedColumn($query)) . ') as fg_agg_' . $index++;
        }

        return $selects;
    }

    /**
     * @return array<string, float | null>
     */
    protected function readAggregates(object $row): array
    {
        $values = [];
        $index = 0;

        foreach ($this->aggregateColumns() as $name => $column) {
            $value = $row->{'fg_agg_' . $index++} ?? null;
            $values[$name] = $value === null ? null : (float) $value;
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function fetchGroups(array $params, Column $column, ?DateInterval $interval, int $offset, int $limit): array
    {
        $query = $this->baseQuery($params);
        $expression = $column->groupExpression($query, $interval);
        $aggregates = $this->aggregateSelects($query);

        $sort = $params['sort'] ?? null;
        $direction = is_array($sort) && ($sort['column'] ?? null) === $column->getName() && strtolower((string) ($sort['direction'] ?? '')) === 'desc' ? 'desc' : 'asc';

        $groups = (clone $query)->toBase()
            ->selectRaw(implode(', ', ["{$expression} as fg_group_key", 'count(*) as fg_group_count', ...$aggregates]))
            ->groupByRaw($expression)
            ->orderByRaw("{$expression} {$direction}")
            ->get();

        $labels = $column->groupLabels($groups->pluck('fg_group_key')->all(), $interval);

        $totalsRow = $aggregates === [] ? null : (clone $query)->toBase()->selectRaw(implode(', ', $aggregates))->first();

        return [
            'mode' => 'groups',
            'groupBy' => ['column' => $column->getName(), 'interval' => $interval?->value],
            'groups' => $groups->slice($offset, $limit)->map(fn (object $group): array => [
                'key' => $group->fg_group_key === null ? null : (string) $group->fg_group_key,
                'label' => $labels[(string) $group->fg_group_key] ?? (string) $group->fg_group_key,
                'count' => (int) $group->fg_group_count,
                'aggregates' => $this->readAggregates($group),
            ])->values()->all(),
            'total' => $groups->count(),
            'offset' => $offset,
            'limit' => $limit,
            'totals' => $totalsRow ? $this->readAggregates($totalsRow) : (object) [],
        ];
    }

    /**
     * Rows of one group (loaded when the group is unfolded).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function fetchGroup(array $params, mixed $groupKey, int $offset): array
    {
        $groupBy = $this->resolveGroupBy($params);

        if (! $groupBy) {
            return ['rows' => [], 'total' => 0, 'offset' => 0];
        }

        $query = $this->baseQuery($params);
        $this->whereGroup($query, $groupBy['column'], $groupBy['interval'], $groupKey);

        $limit = max(1, min(500, (int) ($params['limit'] ?? $this->grid->getPerPage())));
        $total = (clone $query)->count();
        $offset = max(0, $offset);

        $this->applySort($query, $params['sort'] ?? null);

        return [
            'rows' => $this->grid->presenter()->presentMany($query->with($this->eagerLoads())->offset($offset)->limit($limit)->get()),
            'total' => $total,
            'offset' => $offset,
            'limit' => $limit,
        ];
    }

    /**
     * @param  Builder<Model>  $query
     */
    protected function whereGroup(Builder $query, Column $column, ?DateInterval $interval, mixed $groupKey): void
    {
        $expression = $column->groupExpression($query, $interval);

        if ($groupKey === null || $groupKey === '') {
            $query->whereRaw("{$expression} is null");
        } else {
            $query->whereRaw("{$expression} = ?", [(string) $groupKey]);
        }
    }

    // ---------------------------------------------------------------------
    // Writing
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function fail(string $message, array $extra = []): array
    {
        Notification::make()->danger()->title($message)->send();

        return ['ok' => false, 'errors' => (object) [], 'message' => $message, ...$extra];
    }

    /**
     * Validate the submitted cells and copy them onto the record.
     *
     * @param  array<string, mixed>  $values
     * @return array{ok: bool, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validateAndFill(Model $record, array $values, bool $isNew, bool $notify = true): array
    {
        $columns = array_filter(
            $this->grid->getColumns(),
            fn (Column $column, string $name): bool => ! $column->isReadOnly($record) && ($isNew || array_key_exists($name, $values)),
            ARRAY_FILTER_USE_BOTH,
        );

        $data = [];
        $rules = [];
        $attributes = [];

        foreach ($columns as $name => $column) {
            $value = array_key_exists($name, $values) ? $values[$name] : $column->toEditorValue($column->getDefault());

            if (method_exists($column, 'prepareForValidation')) {
                $value = $column->prepareForValidation($value);
            }

            if (is_string($value)) {
                $value = trim($value);
            }

            $data[$name] = $value;
            $rules[$name] = $column->getValidationRules($record);
            $attributes[$name] = $column->getLabel();
        }

        $validator = Validator::make($data, $rules, [], $attributes);

        if ($validator->fails()) {
            $errors = array_map(fn (array $messages): string => $messages[0], $validator->errors()->toArray());

            if ($notify) {
                Notification::make()
                    ->danger()
                    ->title(__('filament-grid::grid.invalid_fields'))
                    ->body(implode(', ', array_map(fn (string $name): string => $attributes[$name] ?? $name, array_keys($errors))))
                    ->send();
            }

            return ['ok' => false, 'errors' => $errors, 'data' => $data];
        }

        foreach ($columns as $name => $column) {
            $column->fill($record, $data[$name]);
        }

        return ['ok' => true, 'errors' => [], 'data' => $data];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function persist(Model $record, array $data, bool $isNew): Model
    {
        return DB::connection($record->getConnectionName())->transaction(function () use ($record, $data, $isNew): Model {
            if ($isNew && ($createUsing = $this->grid->getCreateRecordUsing())) {
                $record = $this->grid->evaluate($createUsing, ['data' => $data, 'record' => $record], [Model::class => $record]) ?? $record;
            } elseif ($saveUsing = $this->grid->getSaveRecordUsing()) {
                $this->grid->evaluate($saveUsing, ['record' => $record, 'data' => $data], [Model::class => $record]);
            } else {
                $record->save();
            }

            foreach ($this->grid->getColumns() as $name => $column) {
                if (array_key_exists($name, $data)) {
                    $column->afterSave($record, $data[$name]);
                }
            }

            return $record;
        });
    }

    protected function findRecord(string $key): ?Model
    {
        return $this->grid->getQuery()->whereKey($key)->first();
    }

    protected function presentFresh(Model $record): array
    {
        $fresh = $this->grid->getQuery()->with($this->eagerLoads())->whereKey($record->getKey())->first() ?? $record;

        return $this->grid->presenter()->present($fresh);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function saveRow(string $key, array $values): array
    {
        $record = $this->findRecord($key);

        if (! $record) {
            return $this->fail(__('filament-grid::grid.errors.missing'));
        }

        if (! $this->grid->canEditRecord($record)) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $result = $this->validateAndFill($record, $values, isNew: false);

        if (! $result['ok']) {
            return ['ok' => false, 'errors' => $result['errors']];
        }

        $this->persist($record, $result['data'], isNew: false);

        return ['ok' => true, 'row' => $this->presentFresh($record)];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function createRow(array $values, array $context): array
    {
        if (! $this->grid->isCreatable()) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $record = $this->grid->newRecord();

        $groupBy = $this->resolveGroupBy((array) ($context['params'] ?? []));

        if ($groupBy && ! $groupBy['interval'] && array_key_exists('group', $context) && $context['group'] !== null) {
            $name = $groupBy['column']->getName();

            if (blank($values[$name] ?? null) && ! $groupBy['column']->isReadOnly($record)) {
                $values[$name] = $context['group'];
            }
        }

        $result = $this->validateAndFill($record, $values, isNew: true);

        if (! $result['ok']) {
            return ['ok' => false, 'errors' => $result['errors']];
        }

        if ($column = $this->grid->getReorderColumn()) {
            $query = $this->grid->getQuery();
            $qualified = $query->getModel()->qualifyColumn($column);

            $record->setAttribute($column, $this->grid->getNewRowPosition() === NewRowPosition::Top
                ? ((int) $query->min($qualified)) - 1
                : ((int) $query->max($qualified)) + 1);
        }

        if ($mutate = $this->grid->getMutateRecordBeforeCreateUsing()) {
            $this->grid->evaluate($mutate, ['record' => $record], [Model::class => $record]);
        }

        $record = $this->persist($record, $result['data'], isNew: true);

        return ['ok' => true, 'row' => $this->presentFresh($record)];
    }

    /**
     * Multi-edit: set one column on several selected records.
     *
     * @param  array<int | string>  $keys
     * @return array<string, mixed>
     */
    public function bulkUpdate(array $keys, string $columnName, mixed $value): array
    {
        $column = $this->grid->getColumn($columnName);

        if (! $this->grid->isMultiEditable() || ! $column || $keys === []) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $records = $this->grid->getQuery()->whereKey(array_map('strval', $keys))->get();
        $rows = [];
        $skipped = 0;

        foreach ($records as $record) {
            if (! $this->grid->canEditRecord($record) || $column->isReadOnly($record)) {
                $skipped++;

                continue;
            }

            $result = $this->validateAndFill($record, [$columnName => $value], isNew: false);

            if (! $result['ok']) {
                return ['ok' => false, 'errors' => $result['errors']];
            }

            $this->persist($record, $result['data'], isNew: false);
            $rows[] = $this->presentFresh($record);
        }

        if ($skipped > 0) {
            Notification::make()
                ->warning()
                ->title(trans_choice('filament-grid::grid.multi_edit.skipped', $skipped, ['count' => $skipped]))
                ->send();
        }

        return ['ok' => true, 'rows' => $rows];
    }

    /**
     * @param  array<int | string>  $keys
     * @return array<string, mixed>
     */
    public function reorder(array $keys): array
    {
        $column = $this->grid->getReorderColumn();

        if (! $column || ! $this->grid->isEditable()) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $query = $this->grid->getQuery();
        $records = (clone $query)->whereKey(array_map('strval', $keys))->get();

        foreach ($records as $record) {
            if (! $this->grid->canEditRecord($record)) {
                return $this->fail(__('filament-grid::grid.errors.forbidden'));
            }
        }

        Resequencer::apply($query, $column, $keys);

        return ['ok' => true];
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    protected function relationColumn(string $name): BelongsToColumn | TagsColumn | null
    {
        $column = $this->grid->getColumn($name);

        return $column instanceof BelongsToColumn || $column instanceof TagsColumn ? $column : null;
    }

    /**
     * @param  array<int | string>  $exclude
     * @return array<string, mixed>
     */
    public function search(string $columnName, string $search, int $offset = 0, array $exclude = []): array
    {
        $column = $this->relationColumn($columnName);

        if (! $column) {
            return ['options' => [], 'hasMore' => false];
        }

        $limit = $offset > 0 ? 40 : (int) config('filament-grid.relation_search_limit', 8);

        return [
            ...$column->searchOptions(trim($search), max(0, $offset), $limit, array_map('strval', $exclude)),
            'offset' => $offset,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function quickCreate(string $columnName, string $search): array
    {
        $column = $this->relationColumn($columnName);

        if (! $column?->canQuickCreate() || ! $this->grid->isEditable() || blank($search)) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        try {
            return ['ok' => true, 'option' => $column->quickCreateOption(trim($search))];
        } catch (QueryException $exception) {
            report($exception);

            return $this->fail(__('filament-grid::grid.errors.quick_create', ['term' => trim($search)]));
        }
    }

    // ---------------------------------------------------------------------
    // Bulk actions
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $selection
     * @return Collection<int, Model>
     */
    protected function selectedRecords(array $selection): Collection
    {
        if (! empty($selection['all'])) {
            return $this->baseQuery((array) ($selection['params'] ?? []))->get();
        }

        return $this->grid->getQuery()->whereKey(array_map('strval', (array) ($selection['keys'] ?? [])))->get();
    }

    /**
     * @param  array<string, mixed>  $selection
     * @return array<string, mixed>
     */
    public function prepareBulkAction(string $name, array $selection): array
    {
        $action = $this->grid->getBulkActions()[$name] ?? null;

        if (! $action) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $records = $this->selectedRecords($selection);

        return ['ok' => true, 'count' => $records->count(), 'description' => $action->getConfirmationDescription($records)];
    }

    /**
     * @param  array<string, mixed>  $selection
     * @return array<string, mixed>
     */
    public function runBulkAction(string $name, array $selection): array
    {
        $action = $this->grid->getBulkActions()[$name] ?? null;

        if (! $action) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $action->run($this->selectedRecords($selection));

        return ['ok' => true];
    }

    /**
     * Run one record action. The name has to be one registered on the grid, and the
     * record has to pass that action's authorize() and visible() checks. Link actions
     * are not accepted here: the browser navigates to them directly.
     *
     * @return array<string, mixed>
     */
    public function recordAction(string $name, string $key): array
    {
        $action = $this->grid->getRecordActions()[$name] ?? null;

        if (! $action?->hasServerAction()) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $record = $this->findRecord($key);

        if (! $record) {
            return $this->fail(__('filament-grid::grid.errors.missing'));
        }

        if (! $action->isVisible($record) || ! $action->isAuthorized($record)) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $action->run($record);

        return ['ok' => true];
    }

    // ---------------------------------------------------------------------
    // Preferences
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    public function savePreferences(array $value): array
    {
        if ($this->grid->getPreferencesDriver() !== 'database') {
            return ['ok' => false];
        }

        $columns = array_keys($this->grid->getColumns());

        $clean = [
            'visible' => array_map('boolval', Arr::only((array) ($value['visible'] ?? []), $columns)),
            'widths' => array_map(fn ($width): int => max(40, min(2000, (int) $width)), Arr::only((array) ($value['widths'] ?? []), $columns)),
        ];

        if (array_key_exists('order', $value)) {
            $clean['order'] = $this->sanitizeColumnOrder($value['order'], $columns);
        }

        if (in_array((int) ($value['perPage'] ?? 0), $this->grid->getPerPageOptions(), true)) {
            $clean['perPage'] = (int) $value['perPage'];
        }

        return ['ok' => app(PreferenceStore::class)->put($this->grid->getPreferencesKey(), $clean)];
    }

    /**
     * Known column names only, in the saved order, with any new columns appended.
     *
     * @param  array<int, mixed>  $order
     * @param  array<int, string>  $columns
     * @return array<int, string>
     */
    protected function sanitizeColumnOrder(mixed $order, array $columns): array
    {
        $known = array_fill_keys($columns, true);
        $clean = [];

        foreach ((array) $order as $name) {
            $name = (string) $name;

            if ($name === '' || ! isset($known[$name]) || isset($clean[$name])) {
                continue;
            }

            $clean[$name] = true;
        }

        foreach ($columns as $name) {
            if (! isset($clean[$name])) {
                $clean[$name] = true;
            }
        }

        return array_keys($clean);
    }

    // ---------------------------------------------------------------------
    // Form field (one-to-many) mode
    // ---------------------------------------------------------------------

    /**
     * Validate a line edited inside a form and return its rendered row. Nothing is saved.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function validateRow(string $key, array $values): array
    {
        if (! $this->grid->isEditable()) {
            return $this->fail(__('filament-grid::grid.errors.forbidden'));
        }

        $record = $this->grid->resolveFieldRecord($key);
        $result = $this->validateAndFill($record, $values, isNew: true);

        if (! $result['ok']) {
            return ['ok' => false, 'errors' => $result['errors']];
        }

        $row = $this->grid->presenter()->present($record, $key);

        return ['ok' => true, 'row' => $this->grid->annotateFilterMatches([$row], [$record])[0] ?? $row];
    }

    /**
     * Render rows from raw field state (used when the form state changed server-side).
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function presentRows(array $rows): array
    {
        $presented = [];
        $records = [];

        foreach ($rows as $key => $values) {
            $record = $this->grid->resolveFieldRecord((string) $key);

            foreach ($this->grid->getColumns() as $name => $column) {
                if (array_key_exists($name, (array) $values) && ! $column->isReadOnly($record)) {
                    $column->fill($record, method_exists($column, 'prepareForValidation') ? $column->prepareForValidation($values[$name]) : $values[$name]);
                }
            }

            $presented[] = $this->grid->presenter()->present($record, (string) $key);
            $records[] = $record;
        }

        return $this->grid->annotateFilterMatches($presented, $records);
    }
}
