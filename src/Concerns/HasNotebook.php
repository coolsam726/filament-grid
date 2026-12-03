<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Concerns;

use Closure;
use Coolsam\FilamentGrid\Schemas\Notebook;
use Coolsam\FilamentGrid\Schemas\Notebook\Tab;
use Filament\Schemas\Components\Component;

/**
 * Renders a grid field / entry inside an Odoo-style notebook: an underlined tab strip carrying the
 * component's label, with the grid sitting flush in the panel (no second card around it).
 *
 * A grid placed inside {@see Notebook} does not render a second, nested one-tab notebook.
 * `notebook(false)` does the same when you build the strip yourself.
 */
trait HasNotebook
{
    protected bool | Closure $hasNotebook = true;

    public function notebook(bool | Closure $condition = true): static
    {
        $this->hasNotebook = $condition;

        return $this;
    }

    public function hasNotebook(): bool
    {
        if ($this->insideNotebook()) {
            return false;
        }

        return (bool) $this->evaluate($this->hasNotebook);
    }

    /**
     * True when a parent {@see Notebook} (or one of its tabs) already supplies the tab strip.
     */
    public function insideNotebook(): bool
    {
        if (! $this instanceof Component || ! $this->hasContainer()) {
            return false;
        }

        $container = $this->getContainer();
        $guard = 0;

        while ($guard++ < 20) {
            $parent = $container->getParentComponent();

            if ($parent instanceof Notebook || $parent instanceof Tab) {
                return true;
            }

            if (! $parent instanceof Component || ! $parent->hasContainer()) {
                return false;
            }

            $container = $parent->getContainer();
        }

        return false;
    }

    /**
     * The tab carries the label, so the wrapper's own label would be a duplicate heading
     * (it stays in the DOM, visually hidden, for assistive tech).
     */
    public function isLabelHidden(): bool
    {
        return $this->hasNotebook() || $this->insideNotebook() || parent::isLabelHidden();
    }
}
