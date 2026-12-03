<?php

declare(strict_types=1);

use Coolsam\FilamentGrid\Actions\RecordAction;
use Coolsam\FilamentGrid\Grid;
use Coolsam\FilamentGrid\Tests\Fixtures\Customer;
use Coolsam\FilamentGrid\Tests\Fixtures\Order;
use Coolsam\FilamentGrid\Tests\Fixtures\OrdersGridPage;
use Coolsam\FilamentGrid\Tests\Fixtures\Tag;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/../Fixtures/OrdersGridPage.php';

function grid(): Grid
{
    return (new OrdersGridPage)->getGrid();
}

function params(array $overrides = []): array
{
    return [
        'offset' => 0,
        'limit' => 80,
        'sort' => ['column' => '__sequence', 'direction' => 'asc'],
        'search' => [],
        'filters' => [],
        'groupBy' => null,
        ...$overrides,
    ];
}

beforeEach(function (): void {
    OrdersGridPage::$configureUsing = null;

    $this->acme = Customer::create(['name' => 'Acme']);
    $this->globex = Customer::create(['name' => 'Globex']);

    Order::create(['number' => 'SO003', 'customer_id' => $this->acme->id, 'status' => 'draft', 'total' => 100, 'sort' => 3, 'ordered_on' => '2026-11-03']);
    Order::create(['number' => 'SO001', 'customer_id' => $this->globex->id, 'status' => 'paid', 'total' => 250.5, 'sort' => 1, 'urgent' => true, 'ordered_on' => '2026-12-01']);
    Order::create(['number' => 'SO002', 'customer_id' => $this->acme->id, 'status' => 'paid', 'total' => 49.5, 'sort' => 2, 'ordered_on' => '2026-12-15']);
});

it('fetches rows in sequence order with rendered cells and editor values', function (): void {
    $result = grid()->handle('fetch', ['params' => params()]);

    expect($result['mode'])->toBe('rows')
        ->and($result['total'])->toBe(3)
        ->and(array_column($result['rows'], 'values'))->sequence(
            fn ($values) => $values->number->toBe('SO001'),
            fn ($values) => $values->number->toBe('SO002'),
            fn ($values) => $values->number->toBe('SO003'),
        );

    $first = $result['rows'][0];

    expect($first['values']['customer'])->toBe((string) $this->globex->id)
        ->and((array) $first['labels'])->toMatchArray(['customer' => 'Globex'])
        ->and($first['values']['total'])->toBe('250.50')
        ->and($first['cells']['total'])->toContain('250.50')
        ->and($first['cells']['status'])->toContain('fg-badge')->toContain('Paid')
        ->and($first['cells']['urgent'])->toContain('data-fg-quick="toggle"')
        ->and($first['editable'])->toBeTrue();
});

it('sorts by a related title and paginates', function (): void {
    $result = grid()->handle('fetch', ['params' => params(['sort' => ['column' => 'customer', 'direction' => 'desc'], 'limit' => 2])]);

    expect($result['total'])->toBe(3)
        ->and($result['rows'])->toHaveCount(2)
        ->and($result['rows'][0]['labels']->customer)->toBe('Globex');
});

it('applies search facets and ORs filters within a group', function (): void {
    $search = grid()->handle('fetch', ['params' => params(['search' => [['column' => 'customer', 'terms' => ['acm']]]])]);
    expect($search['total'])->toBe(2);

    $or = grid()->handle('fetch', ['params' => params(['filters' => ['draft', 'paid']])]);
    expect($or['total'])->toBe(3);

    $and = grid()->handle('fetch', ['params' => params(['filters' => ['paid', 'urgent']])]);
    expect($and['total'])->toBe(1);
});

it('ignores search facets on columns that are not searchable', function (): void {
    $result = grid()->handle('fetch', ['params' => params(['search' => [['column' => 'secret', 'terms' => ['x']]]])]);

    expect($result['total'])->toBe(3);
});

it('groups with counts, labels and aggregates, then loads a group', function (): void {
    $result = grid()->handle('fetch', ['params' => params(['groupBy' => ['column' => 'status']])]);

    expect($result['mode'])->toBe('groups')
        ->and($result['groups'])->toHaveCount(2)
        ->and($result['groups'][0])->toMatchArray(['key' => 'draft', 'label' => 'Draft', 'count' => 1])
        ->and($result['groups'][1]['aggregates']['total'])->toBe(300.0)
        ->and($result['totals']['total'])->toBe(400.0);

    $rows = grid()->handle('fetchGroup', ['params' => params(['groupBy' => ['column' => 'status']]), 'group' => 'paid', 'offset' => 0]);

    expect($rows['total'])->toBe(2)
        ->and(array_map(fn ($row) => $row['values']['number'], $rows['rows']))->toBe(['SO001', 'SO002']);
});

it('groups dates by month', function (): void {
    $result = grid()->handle('fetch', ['params' => params(['groupBy' => ['column' => 'ordered_on', 'interval' => 'month']])]);

    expect(array_column($result['groups'], 'key'))->toBe(['2026-11', '2026-12'])
        ->and($result['groups'][1]['label'])->toBe('December 2026')
        ->and($result['groups'][1]['count'])->toBe(2);
});

it('saves a row, ignoring read-only and unknown attributes', function (): void {
    $order = Order::where('number', 'SO001')->first();

    $result = grid()->handle('saveRow', ['key' => (string) $order->id, 'values' => [
        'number' => 'SO001-B',
        'total' => '1,200.75',
        'customer' => (string) $this->acme->id,
        'created_at' => '2000-01-01',
        'secret' => 'hacked',
    ]]);

    $order->refresh();

    expect($result['ok'])->toBeTrue()
        ->and($order->number)->toBe('SO001-B')
        ->and((float) $order->total)->toBe(1200.75)
        ->and($order->customer_id)->toBe($this->acme->id)
        ->and($order->secret)->toBeNull()
        ->and($order->created_at->year)->not->toBe(2000)
        ->and($result['row']['labels']->customer)->toBe('Acme');
});

it('returns field errors and keeps the record unchanged when validation fails', function (): void {
    $order = Order::where('number', 'SO001')->first();

    $result = grid()->handle('saveRow', ['key' => (string) $order->id, 'values' => ['number' => '', 'status' => 'bogus', 'total' => 'abc']]);

    expect($result['ok'])->toBeFalse()
        ->and(array_keys($result['errors']))->toEqualCanonicalizing(['number', 'status', 'total'])
        ->and($order->fresh()->number)->toBe('SO001');
});

it('rejects a customer that does not exist', function (): void {
    $order = Order::first();

    $result = grid()->handle('saveRow', ['key' => (string) $order->id, 'values' => ['customer' => '999']]);

    expect($result['ok'])->toBeFalse()->and($result['errors'])->toHaveKey('customer');
});

it('refuses to save rows the user cannot edit', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid) => $grid->canEditRecordUsing(fn (Order $record): bool => $record->status !== 'paid');

    $paid = Order::where('status', 'paid')->first();
    $result = grid()->handle('saveRow', ['key' => (string) $paid->id, 'values' => ['number' => 'X']]);

    expect($result['ok'])->toBeFalse()->and($paid->fresh()->number)->not->toBe('X');

    $rows = grid()->handle('fetch', ['params' => params()])['rows'];
    expect(collect($rows)->firstWhere('values.number', 'SO001')['editable'])->toBeFalse();
});

it('creates rows at the bottom of the sequence and inherits the group value', function (): void {
    $result = grid()->handle('createRow', [
        'values' => ['number' => 'SO004', 'total' => '10'],
        'context' => ['group' => 'sent', 'params' => params(['groupBy' => ['column' => 'status']])],
    ]);

    $order = Order::where('number', 'SO004')->first();

    expect($result['ok'])->toBeTrue()
        ->and($order->status)->toBe('sent')
        ->and($order->sort)->toBe(4)
        ->and($result['row']['key'])->toBe((string) $order->id);
});

it('saves tags through the many-to-many relationship', function (): void {
    $vip = Tag::create(['name' => 'VIP']);
    $rush = Tag::create(['name' => 'Rush']);
    $order = Order::first();

    $result = grid()->handle('saveRow', ['key' => (string) $order->id, 'values' => ['tags' => [(string) $rush->id, (string) $vip->id]]]);

    expect($result['ok'])->toBeTrue()
        ->and($order->tags()->pluck('name')->sort()->values()->all())->toBe(['Rush', 'VIP'])
        ->and($result['row']['cells']['tags'])->toContain('VIP')
        ->and($result['row']['labels']->tags)->toHaveCount(2);
});

it('resequences only the dragged rows using their existing sequence values', function (): void {
    $ids = Order::orderBy('sort')->pluck('id')->map(fn ($id) => (string) $id)->all();

    $result = grid()->handle('reorder', ['keys' => [$ids[2], $ids[0], $ids[1]]]);

    expect($result['ok'])->toBeTrue()
        ->and(Order::orderBy('sort')->pluck('number')->all())->toBe(['SO003', 'SO001', 'SO002'])
        ->and(Order::orderBy('sort')->pluck('sort')->all())->toBe([1, 2, 3]);
});

it('resequences rows that share the same sequence value', function (): void {
    Order::query()->update(['sort' => 0]);
    $ids = Order::orderByDesc('id')->pluck('id')->map(fn ($id) => (string) $id)->all();

    grid()->handle('reorder', ['keys' => $ids]);

    expect(Order::orderBy('sort')->pluck('id')->map(fn ($id) => (string) $id)->all())->toBe($ids);
});

it('updates the selected records in one go (multi-edit)', function (): void {
    $ids = Order::pluck('id')->map(fn ($id) => (string) $id)->all();

    $result = grid()->handle('bulkUpdate', ['keys' => $ids, 'column' => 'status', 'value' => 'sent']);

    expect($result['ok'])->toBeTrue()
        ->and($result['rows'])->toHaveCount(3)
        ->and(Order::where('status', 'sent')->count())->toBe(3);
});

it('searches and quick-creates related records', function (): void {
    $search = grid()->handle('search', ['column' => 'customer', 'search' => 'glo']);

    expect($search['options'])->toBe([['value' => (string) $this->globex->id, 'label' => 'Globex']])
        ->and($search['hasMore'])->toBeFalse();

    $created = grid()->handle('quickCreate', ['column' => 'customer', 'search' => 'Initech']);

    expect($created['ok'])->toBeTrue()
        ->and($created['option']['label'])->toBe('Initech')
        ->and(Customer::where('name', 'Initech')->exists())->toBeTrue();
});

it('reports a failed quick-create instead of throwing', function (): void {
    Schema::drop('customers');

    expect(grid()->handle('quickCreate', ['column' => 'customer', 'search' => 'Initech']))->toMatchArray(['ok' => false]);
});

it('does not search columns that are not relations', function (): void {
    expect(grid()->handle('search', ['column' => 'number', 'search' => 'x']))->toBe(['options' => [], 'hasMore' => false]);
});

it('runs the delete bulk action on the selection or on every matching record', function (): void {
    $draft = Order::where('status', 'draft')->first();

    $prepared = grid()->handle('prepareBulkAction', ['action' => 'delete', 'selection' => ['keys' => [(string) $draft->id]]]);
    expect($prepared['description'])->toContain('this record');

    grid()->handle('runBulkAction', ['action' => 'delete', 'selection' => ['keys' => [(string) $draft->id]]]);
    expect(Order::count())->toBe(2);

    grid()->handle('runBulkAction', ['action' => 'delete', 'selection' => ['all' => true, 'params' => params(['filters' => ['paid']])]]);
    expect(Order::count())->toBe(0);
});

it('rejects unknown endpoint methods', function (): void {
    grid()->handle('dropTables');
})->throws(InvalidArgumentException::class);

it('stores column preferences per user with the database driver', function (): void {
    Schema::create('filament_grid_preferences', function ($table): void {
        $table->id();
        $table->string('user_type')->nullable();
        $table->string('user_id');
        $table->string('grid');
        $table->json('payload');
        $table->timestamps();
    });

    $user = new User;
    $user->forceFill(['id' => 7]);
    $this->actingAs($user);

    OrdersGridPage::$configureUsing = fn (Grid $grid) => $grid->preferencesDriver('database');

    grid()->handle('savePreferences', ['value' => [
        'visible' => ['ordered_on' => true, 'nope' => true],
        'widths' => ['number' => 10, 'total' => 180],
    ]]);

    expect(grid()->toClientConfig()['preferences']['value'])->toBe([
        'visible' => ['ordered_on' => true],
        'widths' => ['number' => 40, 'total' => 180],
    ]);
});

it('offers 10, 15 and 20 per page by default and only accepts a saved size that is offered', function (): void {
    $grid = grid();

    expect($grid->getPerPage())->toBe(10)
        ->and($grid->getPerPageOptions())->toBe([10, 15, 20])
        ->and($grid->toClientConfig()['perPageOptions'])->toBe([10, 15, 20])
        ->and($grid->resolvePerPage(null))->toBe(10)
        ->and($grid->resolvePerPage(['perPage' => 15]))->toBe(15)
        ->and($grid->resolvePerPage(['perPage' => 7]))->toBe(10)
        ->and($grid->resolvePerPage(['perPage' => 200]))->toBe(10);
});

it('stores the chosen page size with the database driver only when it is offered', function (): void {
    Schema::create('filament_grid_preferences', function ($table): void {
        $table->id();
        $table->string('user_type')->nullable();
        $table->string('user_id');
        $table->string('grid');
        $table->json('payload');
        $table->timestamps();
    });

    $user = new User;
    $user->forceFill(['id' => 8]);
    $this->actingAs($user);

    OrdersGridPage::$configureUsing = fn (Grid $grid) => $grid->preferencesDriver('database');

    grid()->handle('savePreferences', ['value' => ['perPage' => 15]]);

    expect(grid()->toClientConfig()['preferences']['value']['perPage'])->toBe(15)
        ->and(grid()->endpoints()->defaultParams()['limit'])->toBe(15);

    grid()->handle('savePreferences', ['value' => ['perPage' => 7]]);

    expect(grid()->toClientConfig()['preferences']['value'])->not->toHaveKey('perPage');
});

it('renders the grid shell with its client config and first page', function (): void {
    $html = grid()->toHtml();

    expect($html)
        ->toContain('x-data="filamentGrid(')
        ->toContain('wire:ignore')
        ->toContain('SO001')
        ->toContain('fg-root');
});

it('keeps New available as a create-page link when the grid is not inline-editable', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->editable(false)->createUrl('/admin/orders/create');

    $features = grid()->toClientConfig()['features'];

    expect($features['creatable'])->toBeFalse()
        ->and($features['createUrl'])->toBe('/admin/orders/create');
});

it('adds lines inline, not via the create page, while editable', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->editable()->createUrl('/admin/orders/create');

    expect(grid()->toClientConfig()['features']['creatable'])->toBeTrue()
        ->and(grid()->isCreatable())->toBeTrue();
});

it('hides New entirely with creatable(false) or when the user cannot create', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->editable(false)->creatable(false)->createUrl('/admin/orders/create');

    expect(grid()->toClientConfig()['features'])->toMatchArray(['creatable' => false, 'createUrl' => null]);

    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->editable(false)->canCreateUsing(fn (): bool => false)->createUrl('/admin/orders/create');

    expect(grid()->toClientConfig()['features'])->toMatchArray(['creatable' => false, 'createUrl' => null]);
});

it('does not insert inline rows when creatable(true) but the grid is not editable', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->editable(false)->creatable(true)->createUrl('/admin/orders/create');

    expect(grid()->isCreatable())->toBeFalse()
        ->and(grid()->toClientConfig()['features']['createUrl'])->toBe('/admin/orders/create')
        ->and(grid()->endpoints()->createRow(['number' => 'X'], [])['ok'])->toBeFalse();
});

it('rejects a record action that is unknown, a link, or not authorized', function (): void {
    $ran = false;

    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->recordActions([
        RecordAction::make('view')->url(fn (Order $record): string => '/orders/' . $record->getKey()),
        RecordAction::make('archive')
            ->authorize(false)
            ->action(function () use (&$ran): void {
                $ran = true;
            }),
    ]);

    $order = Order::query()->first();
    $key = (string) $order->id;
    $row = collect(grid()->handle('fetch', ['params' => params()])['rows'])->firstWhere('key', $key);

    expect(collect($row['actions'])->pluck('name')->all())->toBe(['view'])
        ->and($row['actions'][0]['url'])->toBe('/orders/' . $key)
        ->and(grid()->handle('recordAction', ['action' => 'view', 'key' => $key])['ok'])->toBeFalse()
        ->and(grid()->handle('recordAction', ['action' => 'archive', 'key' => $key])['ok'])->toBeFalse()
        ->and(grid()->handle('recordAction', ['action' => 'missing', 'key' => $key])['ok'])->toBeFalse()
        ->and($ran)->toBeFalse();
});

it('deletes through a record action only when the record is allowed to be deleted', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid
        ->canDeleteRecordUsing(fn (Order $record): bool => $record->status !== 'paid')
        ->recordActions([
            RecordAction::make('touch')->action(function (Order $record): void {
                $record->forceFill(['number' => $record->number . '-T'])->save();
            }),
            RecordAction::delete(),
        ]);

    $paid = Order::query()->where('status', 'paid')->first();
    $draft = Order::query()->where('number', 'SO003')->first();
    $rows = collect(grid()->handle('fetch', ['params' => params()])['rows']);

    expect(collect($rows->firstWhere('values.number', 'SO001')['actions'])->pluck('name')->all())->toBe(['touch'])
        ->and(collect($rows->firstWhere('values.number', 'SO003')['actions'])->pluck('name')->all())->toBe(['touch', 'delete'])
        ->and(grid()->handle('recordAction', ['action' => 'delete', 'key' => (string) $paid->id])['ok'])->toBeFalse()
        ->and($paid->fresh())->not->toBeNull()
        ->and(grid()->handle('recordAction', ['action' => 'touch', 'key' => (string) $draft->id])['ok'])->toBeTrue()
        ->and($draft->fresh()->number)->toBe('SO003-T')
        ->and(grid()->handle('recordAction', ['action' => 'delete', 'key' => (string) $draft->id])['ok'])->toBeTrue()
        ->and(Order::query()->whereKey($draft->id)->exists())->toBeFalse();
});

it('keeps filters, groupables and searchable columns when the grid is read-only', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->editable(false);

    $config = grid()->toClientConfig();

    expect($config['features']['editable'])->toBeFalse()
        ->and(collect($config['filters'])->pluck('name')->all())->toContain('urgent')
        ->and(collect($config['groupables'])->pluck('column')->all())->toContain('status')
        ->and(collect($config['columns'])->firstWhere('name', 'number')['searchable'])->toBeTrue();

    expect(grid()->handle('fetch', ['params' => params(['search' => [['column' => 'number', 'terms' => ['SO001']]]])])['total'])->toBe(1)
        ->and(grid()->handle('fetch', ['params' => params(['sort' => ['column' => 'number', 'direction' => 'desc']])])['rows'][0]['values']['number'])->toBe('SO003')
        ->and(grid()->handle('fetch', ['params' => params(['filters' => ['urgent']])])['total'])->toBe(1)
        ->and(grid()->handle('fetch', ['params' => params(['groupBy' => ['column' => 'status']])])['mode'])->toBe('groups');
});
