<?php

declare(strict_types=1);

use Coolsam\FilamentGrid\Columns\NumberColumn;
use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Grid;
use Coolsam\FilamentGrid\Infolists\GridEntry;
use Coolsam\FilamentGrid\Tests\Fixtures\Order;
use Coolsam\FilamentGrid\Tests\Fixtures\OrderLine;
use Coolsam\FilamentGrid\Tests\Fixtures\OrdersGridPage;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Livewire\Livewire;

require_once __DIR__ . '/../Fixtures/OrdersGridPage.php';

class InfolistPage extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public Order $record;

    public function infolist(Schema $schema): Schema
    {
        return $schema->record($this->record)->components([
            GridEntry::make('lines')
                ->label('Order lines')
                ->gridColumns([
                    TextColumn::make('description'),
                    NumberColumn::make('quantity'),
                ]),
        ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->infolist }}</div>';
    }
}

function clientFeatures(?Closure $configure = null): array
{
    OrdersGridPage::$configureUsing = $configure;

    return (new OrdersGridPage)->getGrid()->toClientConfig()['features'];
}

afterEach(fn () => OrdersGridPage::$configureUsing = null);

it('leaves autosave off by default', function (): void {
    expect(clientFeatures()['autosave'])->toBeNull()
        ->and(clientFeatures(fn (Grid $grid) => $grid->autosave(false))['autosave'])->toBeNull();
});

it('turns autosave on with a default or custom debounce', function (): void {
    expect(clientFeatures(fn (Grid $grid) => $grid->autosave())['autosave'])->toBe(Grid::DEFAULT_AUTOSAVE_DEBOUNCE)
        ->and(clientFeatures(fn (Grid $grid) => $grid->autosave(true))['autosave'])->toBe(800)
        ->and(clientFeatures(fn (Grid $grid) => $grid->autosave(1500))['autosave'])->toBe(1500)
        ->and(clientFeatures(fn (Grid $grid) => $grid->autosave(fn (): int => 300))['autosave'])->toBe(300)
        ->and(clientFeatures(fn (Grid $grid) => $grid->autosave(0))['autosave'])->toBeNull();
});

it('does not autosave a grid that is not editable', function (): void {
    expect(clientFeatures(fn (Grid $grid) => $grid->editable(false)->autosave())['autosave'])->toBeNull();
});

it('renders a relationship read-only in an infolist entry', function (): void {
    $order = Order::create(['number' => 'SO1']);
    OrderLine::create(['order_id' => $order->id, 'description' => 'Widget', 'quantity' => 3]);
    OrderLine::create(['order_id' => $order->id, 'description' => 'Gadget', 'quantity' => 1]);

    $component = Livewire::test(InfolistPage::class, ['record' => $order]);
    $entry = $component->instance()->getSchema('infolist')->getComponent('lines');
    $config = $entry->getGridClientConfig();

    expect($config['features'])->toMatchArray(['editable' => false, 'creatable' => false, 'deletable' => false, 'autosave' => null, 'reorderable' => false])
        ->and($config['displayOnly'])->toBeTrue()
        ->and($config['initial']['rows'])->toHaveCount(2)
        ->and(array_column($config['initial']['rows'], 'key'))->toBe(['record-1', 'record-2'])
        ->and($config['initial']['rows'][0]['cells']['description'])->toContain('Widget');

    $component->assertSee('Order lines')->assertSeeHtml('data-fg-grid="entry:lines"');
});

it('renders an empty infolist entry without failing', function (): void {
    $order = Order::create(['number' => 'SO2']);

    $component = Livewire::test(InfolistPage::class, ['record' => $order]);
    $config = $component->instance()->getSchema('infolist')->getComponent('lines')->getGridClientConfig();

    expect($config['initial'])->toMatchArray(['rows' => [], 'total' => 0])
        ->and($config['emptyState']['heading'])->not->toBeEmpty();

    $component->assertSeeHtml('data-fg-grid="entry:lines"');
});
