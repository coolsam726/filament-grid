<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Infolists;

use Closure;
use Coolsam\FilamentGrid\Columns\Column;
use Coolsam\FilamentGrid\Concerns\HasNotebook;
use Coolsam\FilamentGrid\Filters\Filter;
use Coolsam\FilamentGrid\Forms\GridField;
use Coolsam\FilamentGrid\Grid;
use Filament\Infolists\Components\Entry;
use Filament\Support\Components\Contracts\HasEmbeddedView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use LogicException;

/**
 * A read-only grid in an infolist: the records of a relationship (named like the entry, or set with
 * {@see relationship()}) rendered by the same engine and columns as a {@see GridField},
 * without editors, "Add a line" or delete.
 */
class GridEntry extends Entry implements HasEmbeddedView
{
    use HasNotebook;

    /** @var array<Column> | Closure */
    protected array | Closure $gridColumns = [];

    protected string | Closure | null $relationship = null;

    protected ?Closure $modifyRelationshipQueryUsing = null;

    /** @var array<Filter> | Closure */
    protected array | Closure $filters = [];

    protected bool | Closure $hasCards = false;

    protected string | Closure | null $cardTitle = null;

    protected ?Grid $cachedGrid = null;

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

    public function relationship(string | Closure | null $name = null, ?Closure $modifyQueryUsing = null): static
    {
        $this->relationship = $name;
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;

        return $this;
    }

    /**
     * Predefined filters, shown in the search panel. Each loaded row is tagged with the
     * filters it matches so the browser can apply them without a second fetch.
     *
     * @param  array<Filter> | Closure  $filters
     */
    public function filters(array | Closure $filters): static
    {
        $this->filters = $filters;
        $this->cachedGrid = null;

        return $this;
    }

    protected function getRelationshipName(): string
    {
        return (string) ($this->evaluate($this->relationship) ?? $this->getName());
    }

    protected function getRelation(): Relation
    {
        $name = $this->getRelationshipName();
        $record = $this->getRecord();

        if (! $record instanceof Model || ! $record->isRelation($name)) {
            throw new LogicException("The relationship [{$name}] does not exist on the model [" . (is_object($record) ? $record::class : 'null') . '].');
        }

        return $record->{$name}();
    }

    public function getGrid(): Grid
    {
        if ($this->cachedGrid) {
            return $this->cachedGrid;
        }

        $livewire = $this->getLivewire();
        $statePath = $this->getStatePath();

        $grid = Grid::make($livewire, 'entry:' . $statePath)
            ->model($this->getRelation()->getRelated()::class)
            ->columns(array_map(fn (Column $column): Column => clone $column, (array) $this->evaluate($this->gridColumns)))
            ->editable(false)
            ->creatable(false)
            ->selectable(false)
            ->cards($this->evaluate($this->hasCards))
            ->cardTitle($this->evaluate($this->cardTitle))
            ->forField($this->getKey(), $statePath)
            ->preferencesKey(Str::of($livewire::class)->replace('\\', '.')->lower()->append(':' . $statePath)->toString())
            ->query(function (): Builder {
                $query = $this->getRelation()->getQuery();

                if ($this->modifyRelationshipQueryUsing) {
                    $query = $this->evaluate($this->modifyRelationshipQueryUsing, ['query' => $query], [Builder::class => $query]) ?? $query;
                }

                return clone $query;
            });

        $filters = $this->evaluate($this->filters);

        if (is_array($filters) && $filters !== []) {
            $grid->filters($filters);
        }

        return $this->cachedGrid = $grid;
    }

    /**
     * @return Collection<int, Model>
     */
    public function getRecords(): Collection
    {
        $grid = $this->getGrid();
        $eagerLoads = array_unique(array_merge([], ...array_map(fn (Column $column): array => $column->getEagerLoads(), array_values($grid->getColumns()))));
        $record = $this->getRecord();
        $name = $this->getRelationshipName();

        if (! $this->modifyRelationshipQueryUsing && $record->relationLoaded($name)) {
            return $record->getRelation($name)->loadMissing($eagerLoads);
        }

        $query = $this->getRelation()->getQuery();

        if ($this->modifyRelationshipQueryUsing) {
            $query = $this->evaluate($this->modifyRelationshipQueryUsing, ['query' => $query], [$query::class => $query]) ?? $query;
        }

        return $query->with($eagerLoads)->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function getGridClientConfig(): array
    {
        $grid = $this->getGrid();
        $presenter = $grid->presenter();
        $records = $this->getRecords();
        $rows = $grid->annotateFilterMatches(
            $records->map(fn (Model $record): array => $presenter->present($record, 'record-' . $record->getKey()))->all(),
            $records,
        );

        return $grid->toClientConfig([
            'initial' => ['mode' => 'rows', 'rows' => $rows, 'total' => count($rows), 'offset' => 0, 'limit' => count($rows)],
            'minimumRows' => 0,
            'displayOnly' => true,
            'notebook' => $this->hasNotebook() || $this->insideNotebook(),
        ]);
    }

    public function toEmbeddedHtml(): string
    {
        return $this->wrapEmbeddedHtml(view('filament-grid::infolists.grid-entry', [
            'config' => $this->getGridClientConfig(),
            'label' => $this->getLabel(),
            'notebook' => $this->hasNotebook(),
        ])->render());
    }
}
