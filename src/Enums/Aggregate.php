<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Enums;

enum Aggregate: string
{
    case Sum = 'sum';
    case Avg = 'avg';
    case Min = 'min';
    case Max = 'max';

    public function sqlFunction(): string
    {
        return strtoupper($this->value);
    }
}
