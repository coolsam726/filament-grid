<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Coolsam\FilamentGrid\Columns\Concerns\SearchesRelatedRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Many-to-many: tag chips, edited with an autocomplete that adds and removes tags.
 */
class TagsColumn extends Column
{
    use SearchesRelatedRecords {
        searchOptions as searchRelatedOptions;
    }

    /** Store the tags on an array/JSON attribute instead of syncing a relationship. */
    protected bool $asJson = false;

    protected function setUp(): void
    {
        $this->width(200);
    }

    /**
     * Store tags as an array on the model attribute (a JSON column).
     *
     * Without this, a column whose name is cast to `array` or `json` and is not a
     * relationship is stored the same way. A relationship column keeps syncing that
     * relationship unless `json()` is set.
     */
    public function json(bool $condition = true): static
    {
        $this->asJson = $condition;

        return $this;
    }

    public function storesAsJson(?Model $record = null): bool
    {
        if ($this->asJson) {
            return true;
        }

        $model = $record;

        if (! $model) {
            try {
                $model = $this->getParentModel();
            } catch (LogicException) {
                return false;
            }
        }

        if ($this->hasRelationship($model)) {
            return false;
        }

        $cast = $model->getCasts()[$this->getAttribute()] ?? null;

        return in_array($cast, ['array', 'json', 'collection'], true);
    }

    protected function hasRelationship(Model $model): bool
    {
        return method_exists($model, $this->getRelationshipName())
            && $model->isRelation($this->getRelationshipName());
    }

    public function getType(): string
    {
        return 'tags';
    }

    public function getEditor(): ?string
    {
        return 'tags';
    }

    public function isSortable(): bool
    {
        return false;
    }

    public function isGroupable(): bool
    {
        return false;
    }

    /**
     * @return Collection<int, Model>
     */
    protected function getRelatedRecords(Model $record): Collection
    {
        if ($this->storesAsJson($record)) {
            return new Collection;
        }

        return $record->getRelationValue($this->getRelationshipName()) ?? new Collection;
    }

    public function getState(Model $record): mixed
    {
        if ($this->storesAsJson($record)) {
            return $this->normalizeTags($record->getAttribute($this->getAttribute()));
        }

        return $this->getRelatedRecords($record)->map(fn (Model $related): string => (string) $related->getKey())->values()->all();
    }

    public function getEditorLabel(Model $record, mixed $state): mixed
    {
        if ($this->storesAsJson($record)) {
            return collect($this->normalizeTags($state))->map(fn (string $tag): array => [
                'value' => $tag,
                'label' => $tag,
            ])->all();
        }

        return $this->toOptions($this->getRelatedRecords($record));
    }

    protected function renderState(mixed $state, Model $record): string
    {
        $html = '';

        if ($this->storesAsJson($record)) {
            foreach ($this->normalizeTags($state) as $tag) {
                $html .= '<span class="fg-tag" data-fg-tag-color="' . (abs(crc32($tag)) % 8) . '">' . e($tag) . '</span>';
            }
        } else {
            foreach ($this->getRelatedRecords($record) as $related) {
                $html .= '<span class="fg-tag" data-fg-tag-color="' . ((int) $related->getKey() % 8) . '">' . e((string) $related->getAttribute($this->titleAttribute)) . '</span>';
            }
        }

        return $html === '' ? '' : '<span class="fg-tags">' . $html . '</span>';
    }

    protected function getTypeRules(): array
    {
        return ['array'];
    }

    public function getValidationRules(?Model $record = null): array
    {
        return [
            $this->isRequired($record) ? 'required' : 'nullable',
            'array',
            ...(array) $this->evaluate($this->rules, ['record' => $record]),
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function normalizeTags(mixed $value): array
    {
        return collect(is_array($value) ? $value : [])
            ->map(fn ($item): string => trim((string) (is_array($item) ? ($item['value'] ?? $item['label'] ?? '') : $item)))
            ->filter(fn (string $tag): bool => $tag !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected function normalizeIds(mixed $value): array
    {
        return $this->normalizeTags($value);
    }

    public function dehydrate(mixed $value): mixed
    {
        return $this->normalizeTags($value);
    }

    public function fill(Model $record, mixed $value): void
    {
        $tags = $this->normalizeTags($value);

        if ($this->storesAsJson($record)) {
            $record->setAttribute($this->getAttribute(), $tags);

            return;
        }

        $related = $this->getRelatedModel();

        $records = $related->newQuery()->whereKey($tags)->get()->sortBy(
            fn (Model $model): int | false => array_search((string) $model->getKey(), $tags, true),
        )->values();

        $record->setRelation($this->getRelationshipName(), $records);
    }

    public function afterSave(Model $record, mixed $value): void
    {
        if ($this->storesAsJson($record)) {
            return;
        }

        /** @var BelongsToMany $relation */
        $relation = $record->{$this->getRelationshipName()}();
        $relation->sync($this->normalizeTags($value));
        $record->unsetRelation($this->getRelationshipName());
    }

    public function getEagerLoads(): array
    {
        if ($this->storesAsJson()) {
            return [];
        }

        return [$this->getRelationshipName()];
    }

    public function applySort(Builder $query, string $direction): void {}

    public function applySearch(Builder $query, string $term, string $operator): void
    {
        if ($this->storesAsJson()) {
            $query->orWhere($this->qualifiedColumn($query), $operator, '%' . $term . '%');

            return;
        }

        $query->orWhereHas($this->getRelationshipName(), function (Builder $query) use ($term, $operator): void {
            $query->where($query->getModel()->qualifyColumn($this->titleAttribute), $operator, '%' . $term . '%');
        });
    }

    /**
     * @param  array<int | string>  $exclude
     * @return array{options: array<int, array{value: string, label: string}>, hasMore: bool}
     */
    public function searchOptions(string $search, int $offset = 0, int $limit = 8, array $exclude = []): array
    {
        if ($this->storesAsJson()) {
            return ['options' => [], 'hasMore' => false];
        }

        return $this->searchRelatedOptions($search, $offset, $limit, $exclude);
    }

    protected function getExtraClientConfig(): array
    {
        return [
            ...$this->getRelationExtraClientConfig(),
            'json' => $this->storesAsJson(),
        ];
    }
}
