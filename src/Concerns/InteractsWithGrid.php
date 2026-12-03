<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Concerns;

use Coolsam\FilamentGrid\Grid;
use Illuminate\Support\Str;
use Livewire\Attributes\Renderless;
use LogicException;

/**
 * Adds Odoo-style grids to a Livewire component.
 *
 * Define `grid(Grid $grid): Grid` for the default grid, or `{name}Grid(Grid $grid): Grid`
 * for named ones, then render with `{{ $this->getGrid() }}` or `EmbeddedGrid::make()`.
 */
trait InteractsWithGrid
{
    /** @var array<string, Grid> */
    protected array $cachedGrids = [];

    public function getGrid(string $name = 'default'): Grid
    {
        return $this->cachedGrids[$name] ??= $this->makeGrid($name);
    }

    protected function makeGrid(string $name): Grid
    {
        $method = $name === 'default' ? 'grid' : Str::camel($name) . 'Grid';

        $configure = $this->resolveGridConfigurator($method);

        if ($configure === null) {
            throw new LogicException('Define ' . static::class . '::' . $method . '(Grid $grid): Grid.');
        }

        $grid = $this->configureDefaultGrid(Grid::make($this, $name));

        return $this->applyDefaultRecordActions($configure($grid));
    }

    /**
     * @return (callable(Grid): Grid)|null
     */
    protected function resolveGridConfigurator(string $method): ?callable
    {
        if (! method_exists($this, $method)) {
            return null;
        }

        return fn (Grid $grid): Grid => $this->{$method}($grid);
    }

    protected function configureDefaultGrid(Grid $grid): Grid
    {
        return $grid;
    }

    /**
     * Listing pages fill in View / Edit / Delete when the grid did not set its own record actions.
     */
    protected function applyDefaultRecordActions(Grid $grid): Grid
    {
        return $grid;
    }

    /**
     * Browser entry point. Renderless: the grid owns its DOM, so the component must not re-render.
     *
     * @param  array<string, mixed>  $args
     */
    #[Renderless]
    public function callGrid(string $grid, string $method, array $args = []): mixed
    {
        return $this->getGrid($grid)->handle($method, $args);
    }
}
