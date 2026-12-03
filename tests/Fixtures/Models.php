<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $guarded = [];
}

class Tag extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}

class Order extends Model
{
    protected $guarded = [];

    protected $casts = [
        'urgent' => 'boolean',
        'ordered_on' => 'date',
        'labels' => 'array',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }
}

class Product extends Model
{
    protected $guarded = [];
}

class OrderLine extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}
