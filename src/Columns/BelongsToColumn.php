<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Closure;
use Coolsam\FilamentGrid\Columns\Concerns\SearchesRelatedRecords;
use Coolsam\FilamentGrid\Enums\DateInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Many-to-one: shows the related record's title and edits it with an autocomplete.
 */
class BelongsToColumn extends Column
{
    use SearchesRelatedRecords;

    public function getType(): string
    {
        return 'belongs_to';
    }

    public function getEditor(): ?string
    {
        return 'belongs_to';
    }

    protected function getBelongsTo(?Model $record = null): BelongsTo
    {
        /** @var BelongsTo $relation */
        $relation = $this->getRelation($record);

        return $relation;
    }

    public function getAttribute(): string
    {
        return $this->getBelongsTo()->getForeignKeyName();
    }

    public function getState(Model $record): mixed
    {
        $value = $record->getAttribute($this->getAttribute());

        return $value === null ? null : (string) $value;
    }

    public function getEditorLabel(Model $record, mixed $state): mixed
    {
        if ($state === null) {
            return null;
        }

        return (string) $record->getRelationValue($this->getRelationshipName())?->getAttribute($this->titleAttribute);
    }

    protected function renderState(mixed $state, Model $record): string
    {
        return e((string) $this->getEditorLabel($record, $state));
    }

    protected function getTypeRules(): array
    {
        return [
            function (string $attribute, mixed $value, Closure $fail): void {
                if (blank($value)) {
                    return;
                }

                if (! $this->getRelatedQuery()->whereKey($value)->exists()) {
                    $fail(__('validation.exists', ['attribute' => $this->getLabel()]));
                }
            },
        ];
    }

    public function fill(Model $record, mixed $value): void
    {
        $record->setAttribute($this->getAttribute(), blank($value) ? null : $value);
        $record->unsetRelation($this->getRelationshipName());
    }

    public function getEagerLoads(): array
    {
        return [$this->getRelationshipName()];
    }

    public function applySort(Builder $query, string $direction): void
    {
        $relation = $this->getBelongsTo($query->getModel());
        $related = $relation->getRelated();

        $query->orderBy(
            $related->newQuery()
                ->select($related->qualifyColumn($this->titleAttribute))
                ->whereColumn($related->qualifyColumn($relation->getOwnerKeyName()), $query->getModel()->qualifyColumn($relation->getForeignKeyName()))
                ->limit(1),
            $direction,
        );
    }

    public function applySearch(Builder $query, string $term, string $operator): void
    {
        $query->orWhereHas($this->getRelationshipName(), function (Builder $query) use ($term, $operator): void {
            $query->where(function (Builder $query) use ($term, $operator): void {
                foreach ($this->getSearchColumns() as $column) {
                    $query->orWhere($query->getModel()->qualifyColumn($column), $operator, '%' . $term . '%');
                }
            });
        });
    }

    public function qualifiedColumn(Builder $query): string
    {
        return $query->getModel()->qualifyColumn($this->getBelongsTo($query->getModel())->getForeignKeyName());
    }

    public function groupLabels(array $keys, ?DateInterval $interval = null): array
    {
        $related = $this->getRelatedModel();
        $titles = $related->newQuery()
            ->whereKey(array_filter($keys, fn ($key): bool => filled($key)))
            ->pluck($this->titleAttribute, $related->getKeyName());

        $labels = [];

        foreach ($keys as $key) {
            $labels[(string) $key] = blank($key) ? __('filament-grid::grid.none') : (string) ($titles[$key] ?? $key);
        }

        return $labels;
    }

    protected function getExtraClientConfig(): array
    {
        return $this->getRelationExtraClientConfig();
    }
}
