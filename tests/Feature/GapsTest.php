<?php

declare(strict_types=1);

use Coolsam\FilamentGrid\Columns\NumberColumn;
use Coolsam\FilamentGrid\Columns\TagsColumn;
use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Filters\Filter;
use Coolsam\FilamentGrid\Forms\GridField;
use Coolsam\FilamentGrid\Grid;
use Coolsam\FilamentGrid\Schemas\Notebook;
use Coolsam\FilamentGrid\Schemas\Notebook\Tab;
use Coolsam\FilamentGrid\Tests\Fixtures\Order;
use Coolsam\FilamentGrid\Tests\Fixtures\OrderLine;
use Coolsam\FilamentGrid\Tests\Fixtures\OrdersGridPage;
use Coolsam\FilamentGrid\Tests\Fixtures\Product;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;

require_once __DIR__ . '/../Fixtures/OrdersGridPage.php';

class LinesFilterPage extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public Order $record;

    public function form(Schema $schema): Schema
    {
        return $schema->record($this->record)->components([
            GridField::make('lines')
                ->relationship()
                ->filters([
                    Filter::make('qty_at_least_2')->query(fn (Builder $query) => $query->where('quantity', '>=', 2)),
                ])
                ->gridColumns([
                    TextColumn::make('description'),
                    NumberColumn::make('quantity'),
                ]),
        ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

class ProductsFieldPage extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public Order $record;

    public function form(Schema $schema): Schema
    {
        return $schema->record($this->record)->components([
            GridField::make('products')
                ->relationship()
                ->reorderable('sort')
                ->gridColumns([
                    TextColumn::make('name')->required(),
                    TextColumn::make('note'),
                ]),
        ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

class NotebookFieldPage extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public Order $record;

    public function form(Schema $schema): Schema
    {
        return $schema->record($this->record)->components([
            Notebook::make([
                Tab::make('Order lines')->schema([
                    GridField::make('lines')
                        ->relationship()
                        ->gridColumns([
                            TextColumn::make('description'),
                        ]),
                ]),
                Tab::make('Schedule')->schema([
                    TextInput::make('number'),
                ]),
            ]),
        ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

function fieldComponent(HasSchemas $livewire, string $name): GridField
{
    $field = $livewire->getSchema('form')->getComponent(
        fn (mixed $component): bool => $component instanceof GridField && $component->getName() === $name,
    );

    expect($field)->toBeInstanceOf(GridField::class);

    return $field;
}

afterEach(fn () => OrdersGridPage::$configureUsing = null);

it('keeps a saved column order to known names and appends columns that are missing', function (): void {
    SchemaFacade::create('filament_grid_preferences', function (Blueprint $table): void {
        $table->id();
        $table->string('user_type')->nullable();
        $table->string('user_id');
        $table->string('grid');
        $table->json('payload');
        $table->timestamps();
    });

    $user = new User;
    $user->forceFill(['id' => 11]);
    $this->actingAs($user);

    OrdersGridPage::$configureUsing = fn (Grid $grid) => $grid->preferencesDriver('database');

    grid()->handle('savePreferences', ['value' => [
        'visible' => ['ordered_on' => true],
        'widths' => ['number' => 160],
        'order' => ['ghost', 'customer', 'number', 'customer', 'total'],
    ]]);

    $columns = array_column(grid()->toClientConfig()['columns'], 'name');

    expect(grid()->toClientConfig()['preferences']['value']['order'])->toBe($columns)
        ->and($columns[0])->toBe('customer')
        ->and($columns[1])->toBe('number')
        ->and($columns[2])->toBe('total')
        ->and($columns)->not->toContain('ghost')
        ->and($columns)->toHaveCount(9);
});

it('tags field rows with the predefined filters they match', function (): void {
    $order = Order::create(['number' => 'SO-F']);
    OrderLine::create(['order_id' => $order->id, 'description' => 'one', 'quantity' => 1]);
    OrderLine::create(['order_id' => $order->id, 'description' => 'four', 'quantity' => 4]);

    $component = Livewire::test(LinesFilterPage::class, ['record' => $order]);
    $component->instance()->getSchema('form')->fill($order->attributesToArray());
    $field = fieldComponent($component->instance(), 'lines');
    $rows = $field->getInitialRows();
    $matched = collect($rows)->mapWithKeys(fn (array $row): array => [$row['values']['description'] => $row['matchedFilters']]);

    expect($matched['one'])->toBe([])
        ->and($matched['four'])->toBe(['qty_at_least_2']);
});

it('syncs a belongs-to-many grid: attach, update, detach, and pivot order', function (): void {
    SchemaFacade::create('products', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    SchemaFacade::create('order_product', function (Blueprint $table): void {
        $table->foreignId('order_id')->constrained()->cascadeOnDelete();
        $table->foreignId('product_id')->constrained()->cascadeOnDelete();
        $table->string('note')->nullable();
        $table->integer('sort')->default(0);
    });

    $order = Order::create(['number' => 'SO-P']);
    $first = Product::create(['name' => 'Alpha']);
    $second = Product::create(['name' => 'Beta']);
    $order->products()->attach($first->id, ['note' => 'first', 'sort' => 1]);
    $order->products()->attach($second->id, ['note' => 'second', 'sort' => 2]);

    $component = Livewire::test(ProductsFieldPage::class, ['record' => $order]);
    $component->instance()->getSchema('form')->fill($order->attributesToArray());
    $field = fieldComponent($component->instance(), 'products');
    $state = $field->getState();
    $keys = array_keys($state);

    expect($keys)->toHaveCount(2);

    $field->state([
        $keys[1] => array_merge($state[$keys[1]], ['note' => 'updated']),
        (string) Str::uuid() => ['name' => 'Fresh', 'note' => 'pivot-note'],
    ]);
    $field->saveRelationships();

    $attached = $order->products()->withPivot('note', 'sort')->orderBy('order_product.sort')->get();

    expect($attached)->toHaveCount(2)
        ->and($attached[0]->name)->toBe('Beta')
        ->and($attached[0]->pivot->note)->toBe('updated')
        ->and((int) $attached[0]->pivot->sort)->toBe(1)
        ->and($attached[1]->name)->toBe('Fresh')
        ->and($attached[1]->pivot->note)->toBe('pivot-note')
        ->and((int) $attached[1]->pivot->sort)->toBe(2)
        ->and($order->products()->whereKey($first->id)->exists())->toBeFalse()
        ->and(Product::whereKey($first->id)->exists())->toBeTrue();
});

it('stores tags on a json attribute and reads them back', function (): void {
    $order = Order::create(['number' => 'SO-J', 'labels' => ['old']]);
    $column = TagsColumn::make('labels')->json();

    expect($column->storesAsJson($order))->toBeTrue()
        ->and(TagsColumn::make('labels')->storesAsJson($order))->toBeTrue()
        ->and(TagsColumn::make('tags')->storesAsJson($order))->toBeFalse();

    $column->fill($order, ['beta', 'alpha', 'beta', '']);
    $order->save();

    expect($order->fresh()->labels)->toBe(['beta', 'alpha']);

    $column->afterSave($order->fresh(), ['ignored']);

    expect($order->fresh()->labels)->toBe(['beta', 'alpha'])
        ->and($column->getState($order->fresh()))->toBe(['beta', 'alpha']);
});

it('sends prefix, url, copyable, mask, and pin side on the column config', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->columns([
        TextColumn::make('number')->prefix('#')->suffix('!')->url(true)->copyable()->pin(),
        TextColumn::make('phone')->mask('999-999')->pin('right'),
    ]);

    $columns = collect(grid()->toClientConfig()['columns'])->keyBy('name');

    expect($columns['number'])->toMatchArray([
        'prefix' => '#',
        'suffix' => '!',
        'url' => true,
        'copyable' => true,
        'pin' => 'left',
    ])->and($columns['phone'])->toMatchArray([
        'mask' => '999-999',
        'pin' => 'right',
    ]);
});

it('skips the one-tab notebook when a grid field sits inside a notebook', function (): void {
    $order = Order::create(['number' => 'SO-N']);
    $component = Livewire::test(NotebookFieldPage::class, ['record' => $order]);
    $field = fieldComponent($component->instance(), 'lines');

    expect($field->insideNotebook())->toBeTrue()
        ->and($field->hasNotebook())->toBeFalse()
        ->and($field->getGridClientConfig()['notebook'])->toBeTrue()
        ->and(substr_count($component->html(), 'role="tablist"'))->toBe(1)
        ->and(substr_count($component->html(), 'class="fg-notebook-tab"'))->toBe(2);
});
