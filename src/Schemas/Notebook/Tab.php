<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Schemas\Notebook;

use Closure;
use Coolsam\FilamentGrid\Schemas\Notebook;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Concerns\HasLabel;
use Filament\Support\Components\Contracts\HasEmbeddedView;
use Illuminate\Contracts\Support\Htmlable;

/**
 * One page of a {@see Notebook}.
 * The label is the tab; `schema()` is the page.
 */
class Tab extends Component implements HasEmbeddedView
{
    use HasLabel;

    public function __construct(string | Htmlable | Closure | null $label = null)
    {
        $this->label($label);
    }

    public static function make(string | Htmlable | Closure | null $label = null): static
    {
        $static = app(static::class, ['label' => $label]);
        $static->configure();

        return $static;
    }

    /**
     * The parent notebook renders the page. This stays empty so the tab is not printed twice.
     */
    public function toEmbeddedHtml(): string
    {
        return '';
    }
}
