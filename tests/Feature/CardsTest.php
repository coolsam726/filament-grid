<?php

declare(strict_types=1);

use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Grid;
use Coolsam\FilamentGrid\Tests\Fixtures\OrdersGridPage;

require_once __DIR__ . '/../Fixtures/OrdersGridPage.php';

function cardsConfig(?Closure $configure = null): array
{
    OrdersGridPage::$configureUsing = $configure;

    return (new OrdersGridPage)->getGrid()->toClientConfig();
}

afterEach(fn () => OrdersGridPage::$configureUsing = null);

it('keeps the mobile card layout off unless a grid opts in', function (): void {
    $config = cardsConfig();

    expect($config['features']['cards'])->toBeFalse()
        ->and($config['features']['cardTitle'])->toBeNull()
        ->and(cardsConfig(fn (Grid $grid) => $grid->cards(false))['features']['cards'])->toBeFalse();
});

it('sends cards() and cardTitle() to the client', function (): void {
    $features = cardsConfig(fn (Grid $grid) => $grid->cards()->cardTitle('number'))['features'];

    expect($features['cards'])->toBeTrue()
        ->and($features['cardTitle'])->toBe('number');

    $features = cardsConfig(fn (Grid $grid) => $grid->cards(fn (): bool => true)->cardTitle(fn (): string => 'status'))['features'];

    expect($features['cards'])->toBeTrue()
        ->and($features['cardTitle'])->toBe('status');
});

it('flags columns left out of the card body', function (): void {
    $columns = collect(cardsConfig(fn (Grid $grid) => $grid->cards())['columns'])->keyBy('name');

    expect($columns['number']['cardHidden'])->toBeFalse();

    $hidden = TextColumn::make('notes')->cardHidden();
    $alias = TextColumn::make('memo')->hideOnCards();

    expect($hidden->toClientConfig()['cardHidden'])->toBeTrue()
        ->and($alias->toClientConfig()['cardHidden'])->toBeTrue()
        ->and($hidden->cardHidden(fn (): bool => false)->toClientConfig()['cardHidden'])->toBeFalse();
});

it('puts the cards class on the server-rendered root only when opted in', function (): void {
    OrdersGridPage::$configureUsing = null;
    $plain = (new OrdersGridPage)->getGrid()->toHtml();

    OrdersGridPage::$configureUsing = fn (Grid $grid) => $grid->cards();
    $cards = (new OrdersGridPage)->getGrid()->toHtml();

    expect($plain)->not->toContain('fg-cards')
        ->and($cards)->toContain('fg-root fg-page fg-cards')
        ->and($cards)->toContain('fg-cardbar');
});
