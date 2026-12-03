<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Illuminate\Database\Eloquent\Model;

class ProgressColumn extends Column
{
    protected float $max = 100;

    protected function setUp(): void
    {
        $this->width(140);
    }

    public function getType(): string
    {
        return 'progress';
    }

    public function max(float $max): static
    {
        $this->max = $max;

        return $this;
    }

    protected function renderState(mixed $state, Model $record): string
    {
        $value = is_numeric($state) ? (float) $state : 0;
        $percent = $this->max > 0 ? max(0, min(100, $value / $this->max * 100)) : 0;

        return '<span class="fg-progress" role="progressbar" aria-valuenow="' . e((string) $value) . '" aria-valuemin="0" aria-valuemax="' . e((string) $this->max) . '"><span class="fg-progress-track"><span class="fg-progress-bar" style="width:' . round($percent, 1) . '%"></span></span><span class="fg-progress-label">' . round($percent) . '%</span></span>';
    }
}
