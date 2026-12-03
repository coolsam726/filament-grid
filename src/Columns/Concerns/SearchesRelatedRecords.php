<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use LogicException;

trait SearchesRelatedRecords
{
    protected string $titleAttribute = 'name';

    /** @var array<string> | null */
    protected ?array $searchColumns = null;

    protected ?Closure $modifyRelatedQueryUsing = null;

    protected bool | Closure $canQuickCreate = false;

    public function titleAttribute(string $attribute): static
    {
        $this->titleAttribute = $attribute;

        return $this;
    }

    public function getTitleAttribute(): string
    {
        return $this->titleAttribute;
    }

    /**
     * @param  array<string>  $columns
     */
    public function searchColumns(array $columns): static
    {
        $this->searchColumns = $columns;

        return $this;
    }

    /**
     * @return array<string>
     */
    public function getSearchColumns(): array
    {
        return $this->searchColumns ?? [$this->titleAttribute];
    }

    /**
     * @param  Closure(Builder $query): mixed  $callback
     */
    public function modifyRelatedQueryUsing(?Closure $callback): static
    {
        $this->modifyRelatedQueryUsing = $callback;

        return $this;
    }

    /**
     * Offer `Create "term"` in the autocomplete. Pass a closure receiving `$search`
     * to create the record yourself; it must return the new model.
     */
    public function quickCreate(bool | Closure $condition = true): static
    {
        $this->canQuickCreate = $condition;

        return $this;
    }

    public function canQuickCreate(): bool
    {
        return $this->canQuickCreate instanceof Closure || (bool) $this->canQuickCreate;
    }

    public function getRelationshipName(): string
    {
        return $this->name;
    }

    protected function getParentModel(): Model
    {
        $model = $this->grid?->getModelInstance();

        if (! $model) {
            throw new LogicException('Column [' . $this->name . '] needs a grid with a model to resolve its relationship.');
        }

        return $model;
    }

    protected function getRelation(?Model $record = null): Relation
    {
        $record ??= $this->getParentModel();

        return $record->{$this->getRelationshipName()}();
    }

    public function getRelatedModel(): Model
    {
        return $this->getRelation()->getRelated();
    }

    public function getRelatedQuery(): Builder
    {
        $query = $this->getRelatedModel()->newQuery();

        if ($this->modifyRelatedQueryUsing) {
            $query = $this->evaluate($this->modifyRelatedQueryUsing, ['query' => $query], [Builder::class => $query]) ?? $query;
        }

        return $query;
    }

    protected function likeOperator(Builder $query): string
    {
        return $query->getModel()->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    /**
     * @param  array<int | string>  $exclude
     * @return array{options: array<int, array{value: string, label: string}>, hasMore: bool}
     */
    public function searchOptions(string $search, int $offset = 0, int $limit = 8, array $exclude = []): array
    {
        $query = $this->getRelatedQuery();
        $related = $query->getModel();
        $operator = $this->likeOperator($query);

        if (filled($search)) {
            $query->where(function (Builder $query) use ($search, $operator): void {
                foreach ($this->getSearchColumns() as $column) {
                    $query->orWhere($query->getModel()->qualifyColumn($column), $operator, '%' . $search . '%');
                }
            });
        }

        if ($exclude !== []) {
            $query->whereKeyNot($exclude);
        }

        $records = $query
            ->orderBy($related->qualifyColumn($this->titleAttribute))
            ->offset($offset)
            ->limit($limit + 1)
            ->get();

        return [
            'options' => $this->toOptions($records->take($limit)),
            'hasMore' => $records->count() > $limit,
        ];
    }

    /**
     * @return array{value: string, label: string}
     */
    public function quickCreateOption(string $search): array
    {
        if (! $this->canQuickCreate()) {
            throw new LogicException('Quick create is disabled for column [' . $this->name . '].');
        }

        if ($this->canQuickCreate instanceof Closure) {
            $record = $this->evaluate($this->canQuickCreate, ['search' => $search]);
        } else {
            $record = $this->getRelatedModel()->newInstance();
            $record->setAttribute($this->titleAttribute, $search);
            $record->save();
        }

        return $this->toOption($record);
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return array<int, array{value: string, label: string}>
     */
    protected function toOptions(Collection $records): array
    {
        return $records->map(fn (Model $record): array => $this->toOption($record))->values()->all();
    }

    /**
     * @return array{value: string, label: string}
     */
    protected function toOption(Model $record): array
    {
        return [
            'value' => (string) $record->getKey(),
            'label' => (string) $record->getAttribute($this->titleAttribute),
        ];
    }

    protected function getRelationExtraClientConfig(): array
    {
        return [
            'quickCreate' => $this->canQuickCreate(),
        ];
    }
}
