<?php

declare(strict_types=1);

use Coolsam\FilamentGrid\Columns\DateColumn;
use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Grid;
use Coolsam\FilamentGrid\Infolists\GridEntry;
use Coolsam\FilamentGrid\Tests\Fixtures\Order;
use Coolsam\FilamentGrid\Tests\Fixtures\OrderLine;
use Coolsam\FilamentGrid\Tests\Fixtures\OrdersGridPage;
use Filament\Forms\Components\DateTimePicker;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Livewire\Livewire;

require_once __DIR__ . '/../Fixtures/OrdersGridPage.php';

class DateInfolistPage extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public Order $record;

    public static ?Closure $columnsUsing = null;

    public function infolist(Schema $schema): Schema
    {
        $columns = static::$columnsUsing ? (static::$columnsUsing)() : [
            TextColumn::make('description'),
            DateColumn::make('ordered_on')->date('d/m/Y'),
        ];

        return $schema->record($this->record)->components([
            GridEntry::make('lines')
                ->label('Order lines')
                ->gridColumns($columns),
        ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->infolist }}</div>';
    }
}

afterEach(function (): void {
    OrdersGridPage::$configureUsing = null;
    DateInfolistPage::$columnsUsing = null;
    FilamentTimezone::set(null);
    Carbon::setTestNow();
});

it('delegates picker configuration to a real Filament DateTimePicker and exports client config', function (): void {
    $column = DateColumn::make('ordered_on')
        ->native(false)
        ->displayFormat('d/m/Y')
        ->format('Y-m-d')
        ->minDate('2026-01-05')
        ->maxDate('2026-12-20')
        ->disabledDates(['2026-06-15', Carbon::parse('2026-07-04')])
        ->weekStartsOnSunday()
        ->closeOnDateSelection()
        ->defaultFocusedDate('2026-06-01')
        ->locale('en');

    expect($column->getPicker())->toBeInstanceOf(DateTimePicker::class)
        ->and($column->isNative())->toBeFalse()
        ->and($column->getDisplayFormat())->toBe('d/m/Y')
        ->and($column->getFormat())->toBe('Y-m-d')
        ->and($column->getFirstDayOfWeek())->toBe(7)
        ->and($column->shouldCloseOnDateSelection())->toBeTrue();

    $client = $column->toClientConfig()['date'];

    expect($client)->toMatchArray([
        'native' => false,
        'hasDate' => true,
        'hasTime' => false,
        'hasSeconds' => false,
        'displayFormat' => 'd/m/Y',
        'minDate' => '2026-01-05',
        'maxDate' => '2026-12-20',
        'disabledDates' => ['2026-06-15', '2026-07-04'],
        'firstDayOfWeek' => 7,
        'closeOnDateSelection' => true,
        'defaultFocusedDate' => '2026-06-01',
        'locale' => 'en',
    ]);

    // Cloning isolates the underlying Filament DateTimePicker instance.
    $cloned = clone $column;
    $cloned->native(true);

    expect($column->isNative())->toBeFalse()
        ->and($cloned->isNative())->toBeTrue();
});

it('formats dates with Filament TextColumn semantics: date, dateTime, time, since, iso, timezone and formatStateUsing', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-03 15:00:00', 'UTC'));

    $record = new Order;
    $record->forceFill([
        'ordered_on' => '2026-12-03',
        'created_at' => Carbon::parse('2026-12-03 13:00:00', 'UTC'),
    ]);

    expect(DateColumn::make('ordered_on')->renderCell($record))->toBe('Dec 3, 2026')
        ->and(DateColumn::make('ordered_on')->date('d/m/Y')->renderCell($record))->toBe('03/12/2026')
        ->and(DateColumn::make('created_at')->dateTime('M j, Y H:i', 'America/New_York')->renderCell($record))->toBe('Dec 3, 2026 08:00')
        ->and(DateColumn::make('created_at')->time()->timezone('Asia/Tokyo')->renderCell($record))->toBe('Dec 3, 2026 22:00')
        ->and(DateColumn::make('created_at')->time()->seconds()->timezone('UTC')->renderCell($record))->toBe('Dec 3, 2026 13:00:00')
        ->and(DateColumn::make('created_at')->time('H:i', 'UTC')->renderCell($record))->toBe('13:00')
        ->and(DateColumn::make('created_at')->since()->renderCell($record))->toBe('2 hours ago')
        ->and(DateColumn::make('ordered_on')->isoDate('YYYY-MM-DD')->renderCell($record))->toBe('2026-12-03')
        ->and(DateColumn::make('created_at')->isoDateTime('YYYY-MM-DD HH:mm', 'UTC')->renderCell($record))->toBe('2026-12-03 13:00')
        ->and(DateColumn::make('created_at')->isoTime('HH:mm', 'UTC')->renderCell($record))->toBe('13:00')
        ->and(DateColumn::make('ordered_on')->date('d/m/Y')->formatStateUsing(fn ($state): string => 'CUSTOM')->renderCell($record))->toBe('CUSTOM');
});

it('respects Grid default date formatting settings and FilamentTimezone', function (): void {
    FilamentTimezone::set('Africa/Nairobi');

    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid
        ->defaultDateDisplayFormat('Y/m/d')
        ->columns([
            TextColumn::make('number')->required(),
            DateColumn::make('ordered_on')->date(),
            DateColumn::make('created_at')->dateTime('Y-m-d H:i')->readOnly(),
        ]);

    $order = Order::create([
        'number' => 'TZ-1',
        'ordered_on' => '2026-12-03',
        'created_at' => Carbon::parse('2026-12-03 10:00:00', 'UTC'),
    ]);

    $presented = (new OrdersGridPage)->getGrid()->presenter()->present($order);

    expect($presented['cells']['ordered_on'])->toBe('2026/12/03')
        ->and($presented['cells']['created_at'])->toBe('2026-12-03 13:00');
});

it('converts datetime editor values and dehydrates across timezones without double-shifting', function (): void {
    $column = DateColumn::make('created_at')
        ->dateTime()
        ->seconds(false)
        ->timezone('America/New_York');

    $utc = Carbon::parse('2026-12-03 15:30:00', 'UTC');

    expect($column->toEditorValue($utc))->toBe('2026-12-03T10:30');

    $prepared = $column->prepareForValidation('2026-12-03T10:30');
    $dehydrated = $column->dehydrate($prepared);

    expect($dehydrated)->toBeInstanceOf(Carbon::class)
        ->and($dehydrated->timezoneName)->toBe('UTC')
        ->and($dehydrated->format('Y-m-d H:i:s'))->toBe('2026-12-03 15:30:00');

    // Direct dehydration (without prepareForValidation) yields the same UTC instant.
    $direct = $column->dehydrate('2026-12-03T10:30');

    expect($direct->format('Y-m-d H:i:s'))->toBe('2026-12-03 15:30:00');
});

it('enforces minDate, maxDate and disabledDates server-side on saveRow', function (): void {
    OrdersGridPage::$configureUsing = fn (Grid $grid): Grid => $grid->columns([
        TextColumn::make('number')->required(),
        DateColumn::make('ordered_on')
            ->native(false)
            ->minDate('2026-12-01')
            ->maxDate('2026-12-20')
            ->disabledDates(['2026-12-10']),
    ]);

    $order = Order::create(['number' => 'D-1', 'ordered_on' => '2026-12-05']);
    $grid = (new OrdersGridPage)->getGrid();

    $tooEarly = $grid->handle('saveRow', ['key' => (string) $order->id, 'values' => ['ordered_on' => '2026-11-30']]);
    $tooLate = $grid->handle('saveRow', ['key' => (string) $order->id, 'values' => ['ordered_on' => '2026-12-25']]);
    $disabled = $grid->handle('saveRow', ['key' => (string) $order->id, 'values' => ['ordered_on' => '2026-12-10']]);
    $valid = $grid->handle('saveRow', ['key' => (string) $order->id, 'values' => ['ordered_on' => '2026-12-12']]);

    expect($tooEarly['ok'])->toBeFalse()->and($tooEarly['errors'])->toHaveKey('ordered_on')
        ->and($tooLate['ok'])->toBeFalse()->and($tooLate['errors'])->toHaveKey('ordered_on')
        ->and($disabled['ok'])->toBeFalse()->and($disabled['errors'])->toHaveKey('ordered_on')
        ->and($valid['ok'])->toBeTrue()
        ->and($order->fresh()->ordered_on->toDateString())->toBe('2026-12-12');
});

it('renders DateColumn with the same formatting inside a read-only GridEntry infolist', function (): void {
    $order = Order::create(['number' => 'INF-1']);
    OrderLine::create(['order_id' => $order->id, 'description' => 'Widget', 'quantity' => 1]);

    DateInfolistPage::$columnsUsing = fn (): array => [
        TextColumn::make('description'),
        DateColumn::make('due_on')
            ->getStateUsing(fn (): string => '2026-12-15')
            ->date('d M Y'),
    ];

    $component = Livewire::test(DateInfolistPage::class, ['record' => $order]);
    $config = $component->instance()->getSchema('infolist')->getComponent('lines')->getGridClientConfig();

    expect($config['initial']['rows'][0]['cells']['due_on'])->toBe('15 Dec 2026');
});
