<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Schemas;

use Coolsam\FilamentGrid\Concerns\InteractsWithGrid;
use Filament\Schemas\Components\Component;
use Filament\Support\Components\Contracts\HasEmbeddedView;
use LogicException;

/**
 * Renders one of the Livewire component's grids inside a schema (page content, tabs, sections...).
 */
class EmbeddedGrid extends Component implements HasEmbeddedView
{
    protected string $gridName = 'default';

    public static function make(string $grid = 'default'): static
    {
        $static = app(static::class);
        $static->gridName = $grid;
        $static->configure();

        return $static;
    }

    public function toEmbeddedHtml(): string
    {
        $livewire = $this->getLivewire();

        if (! method_exists($livewire, 'getGrid')) {
            throw new LogicException('The [' . $livewire::class . '] component must use ' . InteractsWithGrid::class . '.');
        }

        return $livewire->getGrid($this->gridName)->toHtml();
    }
}
