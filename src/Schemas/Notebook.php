<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Schemas;

use Closure;
use Coolsam\FilamentGrid\Forms\GridField;
use Coolsam\FilamentGrid\Infolists\GridEntry;
use Coolsam\FilamentGrid\Schemas\Notebook\Tab;
use Filament\Schemas\Components\Component;
use Filament\Support\Components\Contracts\HasEmbeddedView;

/**
 * Odoo-style notebook: an underline tab strip, one page visible at a time.
 *
 * Forms and infolists share Filament's schema components, so this is the only notebook.
 * A {@see GridField} or {@see GridEntry}
 * placed in a tab does not render its own one-tab notebook.
 */
class Notebook extends Component implements HasEmbeddedView
{
    /**
     * @param  array<Tab> | Closure  $tabs
     */
    public static function make(array | Closure $tabs = []): static
    {
        $static = app(static::class);
        $static->configure();

        if ($tabs !== []) {
            $static->tabs($tabs);
        }

        return $static;
    }

    /**
     * @param  array<Tab> | Closure  $tabs
     */
    public function tabs(array | Closure $tabs): static
    {
        $this->schema($tabs);

        return $this;
    }

    public function toEmbeddedHtml(): string
    {
        $tabs = array_values(array_filter(
            $this->getChildSchema()->getComponents(),
            fn (mixed $component): bool => $component instanceof Tab,
        ));

        return view('filament-grid::components.notebook-tabs', [
            'tabs' => $tabs,
            'notebookId' => $this->getKey() ?? $this->getId() ?? 'notebook',
        ])->render();
    }
}
