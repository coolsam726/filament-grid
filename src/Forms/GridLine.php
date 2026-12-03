<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Forms;

use Illuminate\Database\Eloquent\Model;

/**
 * Attribute bag used to render and validate {@see GridField} lines stored as plain array state.
 *
 * @internal
 */
class GridLine extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}
