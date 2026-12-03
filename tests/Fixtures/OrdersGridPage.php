<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Tests\Fixtures;

use Closure;
use Coolsam\FilamentGrid\Actions\BulkAction;
use Coolsam\FilamentGrid\Columns\BadgeColumn;
use Coolsam\FilamentGrid\Columns\BelongsToColumn;
use Coolsam\FilamentGrid\Columns\BooleanColumn;
use Coolsam\FilamentGrid\Columns\DateColumn;
use Coolsam\FilamentGrid\Columns\MoneyColumn;
use Coolsam\FilamentGrid\Columns\PriorityColumn;
use Coolsam\FilamentGrid\Columns\TagsColumn;
use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Concerns\InteractsWithGrid;
use Coolsam\FilamentGrid\Filters\Filter;
use Coolsam\FilamentGrid\Grid;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

require_once __DIR__ . '/Models.php';

class OrdersGridPage extends Component
{
    use InteractsWithGrid;

    public static ?Closure $configureUsing = null;

    public function grid(Grid $grid): Grid
    {
        $grid = $grid
            ->query(Order::query())
            ->editable()
            ->reorderable('sort')
            ->columns([
                TextColumn::make('number')->required()->searchable()->sortable(),
                BelongsToColumn::make('customer')->searchable()->sortable()->groupable()->quickCreate(),
                BadgeColumn::make('status')
                    ->options(['draft' => 'Draft', 'sent' => 'Sent', 'paid' => 'Paid'])
                    ->colors(['paid' => 'success'])
                    ->groupable()
                    ->searchable(),
                MoneyColumn::make('total')->currency('USD')->sum(),
                BooleanColumn::make('urgent')->toggle(),
                PriorityColumn::make('priority'),
                DateColumn::make('ordered_on')->optional(hidden: true)->groupable(),
                TagsColumn::make('tags'),
                TextColumn::make('created_at')->readOnly(),
            ])
            ->filters([
                Filter::make('draft')->group('state')->query(fn (Builder $query) => $query->where('status', 'draft')),
                Filter::make('paid')->group('state')->query(fn (Builder $query) => $query->where('status', 'paid')),
                Filter::make('urgent')->query(fn (Builder $query) => $query->where('urgent', true)),
            ])
            ->bulkActions([BulkAction::delete()]);

        return static::$configureUsing ? (static::$configureUsing)($grid) : $grid;
    }

    public function render(): string
    {
        return '<div>{{ $this->getGrid() }}</div>';
    }
}
