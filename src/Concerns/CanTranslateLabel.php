<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Concerns;

/**
 * Filament's `translateLabel()`: the label, given or generated from the name, is passed through `__()`.
 */
trait CanTranslateLabel
{
    protected bool $shouldTranslateLabel = false;

    public function translateLabel(bool $shouldTranslateLabel = true): static
    {
        $this->shouldTranslateLabel = $shouldTranslateLabel;

        return $this;
    }

    protected function translateLabelIfNeeded(string $label): string
    {
        if (! $this->shouldTranslateLabel) {
            return $label;
        }

        $translated = __($label);

        return is_string($translated) ? $translated : $label;
    }
}
