<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Illuminate\Database\Eloquent\Model;

class PriorityColumn extends Column
{
    protected int $stars = 3;

    protected function setUp(): void
    {
        $this->width(90);
    }

    public function getType(): string
    {
        return 'priority';
    }

    public function getEditor(): ?string
    {
        return 'priority';
    }

    public function stars(int $stars): static
    {
        $this->stars = max(1, $stars);

        return $this;
    }

    public function isRequired(?Model $record = null): bool
    {
        return false;
    }

    protected function getTypeRules(): array
    {
        return ['integer', 'min:0', 'max:' . $this->stars];
    }

    public function toEditorValue(mixed $state): mixed
    {
        return (int) $state;
    }

    public function dehydrate(mixed $value): mixed
    {
        return (int) $value;
    }

    protected function renderState(mixed $state, Model $record): string
    {
        $value = (int) $state;
        $quick = $this->canQuickEdit($record);
        $html = '<span class="fg-stars" role="radiogroup" aria-label="' . e($this->getLabel()) . '">';

        for ($i = 1; $i <= $this->stars; $i++) {
            $attrs = $quick ? ' data-fg-quick="priority" data-fg-value="' . ($value === $i ? 0 : $i) . '"' : '';
            $html .= '<span role="radio" aria-checked="' . ($i <= $value ? 'true' : 'false') . '" class="fg-star' . ($i <= $value ? ' fg-on' : '') . '"' . $attrs . '></span>';
        }

        return $html . '</span>';
    }

    protected function getExtraClientConfig(): array
    {
        return ['stars' => $this->stars];
    }
}
