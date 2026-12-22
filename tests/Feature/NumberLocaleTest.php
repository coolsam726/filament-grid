<?php

declare(strict_types=1);

use Coolsam\FilamentGrid\Columns\MoneyColumn;
use Coolsam\FilamentGrid\Columns\NumberColumn;
use Coolsam\FilamentGrid\Grid;
use Coolsam\FilamentGrid\Tests\Fixtures\Order;
use Livewire\Component;

require_once __DIR__ . '/../Fixtures/Models.php';

function numberLocaleGrid(): Grid
{
    return Grid::make(new class extends Component
    {
        public function render(): string
        {
            return '<div></div>';
        }
    });
}

it('formats numbers in the app locale', function (): void {
    $order = new Order(['total' => 1234.5]);
    $column = NumberColumn::make('total')->decimals(2);

    expect($column->renderCell($order))->toBe('1,234.50');

    app()->setLocale('de');

    expect($column->renderCell($order))->toBe('1.234,50')
        ->and($column->toClientConfig()['format']['locale'])->toBe('de');
});

it('takes the number locale from the column, then the grid, then the app', function (): void {
    app()->setLocale('fr');

    $grid = numberLocaleGrid()->defaultNumberLocale('de_CH');

    expect(NumberColumn::make('total')->getLocale())->toBe('fr')
        ->and(NumberColumn::make('total')->grid($grid)->getLocale())->toBe('de-CH')
        ->and(NumberColumn::make('total')->grid($grid)->locale('pt_BR')->getLocale())->toBe('pt-BR')
        ->and(MoneyColumn::make('total')->grid($grid)->getLocale())->toBe('de-CH');
});

it('reads typed numbers in the locale', function (string $locale, string $typed, string $expected): void {
    app()->setLocale($locale);

    expect(NumberColumn::make('total')->decimals(2)->prepareForValidation($typed))->toBe($expected);
})->with([
    'English thousands' => ['en', '1,234.5', '1234.5'],
    'German editor value' => ['de', '1234.5', '1234.5'],
    'German three decimals' => ['de', '1234.500', '1234.500'],
    'German comma' => ['de', '1234,5', '1234.5'],
    'German thousands' => ['de', '1.234,5', '1234.5'],
    'French spaces' => ['fr', "1\u{202F}234,5", '1234.5'],
    'Swiss apostrophe' => ['de_CH', '1’234.5', '1234.5'],
    'Arabic digits' => ['ar', '١٬٢٣٤٫٥', '1234.5'],
    'Persian digits' => ['fa', '۱۲۳۴', '1234'],
]);

it('saves a German decimal comma as a decimal', function (): void {
    app()->setLocale('de');

    $column = NumberColumn::make('total')->decimals(2);

    expect($column->dehydrate($column->prepareForValidation('1234,5')))->toBe(1234.5)
        ->and($column->dehydrate('1234.5'))->toBe(1234.5);
});

it('formats money in the column locale', function (): void {
    $order = new Order(['total' => 1234.5]);

    expect(MoneyColumn::make('total')->currency('EUR')->locale('de')->renderCell($order))
        ->toBe(e((new NumberFormatter('de', NumberFormatter::CURRENCY))->formatCurrency(1234.5, 'EUR')));
});
