<?php

declare(strict_types=1);

use Coolsam\FilamentGrid\Actions\BulkAction;
use Coolsam\FilamentGrid\Actions\RecordAction;
use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Filters\Filter;
use Coolsam\FilamentGrid\Grid;
use Coolsam\FilamentGrid\Tests\Fixtures\OrdersGridPage;
use Illuminate\Support\Arr;

function gridLangPath(string $locale = ''): string
{
    return dirname(__DIR__, 2) . '/resources/lang' . ($locale === '' ? '' : '/' . $locale);
}

/**
 * @return array<string, string>
 */
function gridLines(string $locale): array
{
    return Arr::dot(require gridLangPath($locale) . '/grid.php');
}

/**
 * @return list<string>
 */
function gridPlaceholders(string $line): array
{
    preg_match_all('/:[a-z_]+/i', $line, $matches);
    $placeholders = array_unique($matches[0]);
    sort($placeholders);

    return $placeholders;
}

it('defines every key the views and the Alpine component read', function (): void {
    $sources = [dirname(__DIR__, 2) . '/resources/js/filament-grid.js', ...glob(dirname(__DIR__, 2) . '/resources/views/{,*/}*.blade.php', GLOB_BRACE)];
    $english = require gridLangPath('en') . '/grid.php';
    $keys = [];

    foreach ($sources as $source) {
        preg_match_all('/\bt\.([a-z_]+(?:\.[a-z_]+)*)/', (string) file_get_contents($source), $matches);
        $keys = [...$keys, ...$matches[1]];
    }

    $keys = array_unique(array_map(fn (string $key): string => preg_replace('/\.replace$/', '', $key), $keys));

    expect($keys)->not->toBeEmpty();

    foreach ($keys as $key) {
        expect(Arr::has($english, $key))->toBeTrue("Missing translation key [{$key}]");
    }
});

it('keeps hardcoded text out of the views', function (): void {
    foreach (glob(dirname(__DIR__, 2) . '/resources/views/{,*/}*.blade.php', GLOB_BRACE) as $view) {
        expect((string) file_get_contents($view))
            ->not->toMatch('/\s(aria-label|title|placeholder)="[A-Za-z]/')
            ->not->toMatch("/x-text=\"'[^']*[A-Za-z]/");
    }
});

it('keeps every locale in step with English', function (): void {
    $english = gridLines('en');

    foreach (glob(gridLangPath() . '/*', GLOB_ONLYDIR) as $directory) {
        $locale = basename($directory);
        $lines = gridLines($locale);

        expect(array_diff_key($lines, $english))->toBe([], "[{$locale}] has keys English lacks")
            ->and(array_keys(array_diff_key($english, $lines)))->toBe([], "[{$locale}] leaves keys untranslated");

        foreach ($lines as $key => $line) {
            $pluralised = str_contains($english[$key], '|');

            expect(gridPlaceholders($line))->toBe(gridPlaceholders($english[$key]), "[{$locale}] {$key} changes its placeholders")
                ->and(str_contains($line, '|'))->toBe($pluralised, "[{$locale}] {$key} changes whether it is pluralised");

            if (! $pluralised) {
                preg_match_all('/:[a-z_]+/i', $line, $matches);

                expect(count($matches[0]))->toBe(count(array_unique($matches[0])), "[{$locale}] {$key} repeats a placeholder the browser replaces once");
            }
        }
    }
});

it('picks a plural form in every locale', function (): void {
    foreach (glob(gridLangPath() . '/*', GLOB_ONLYDIR) as $directory) {
        $locale = basename($directory);

        foreach (array_keys(array_filter(gridLines($locale), fn (string $line): bool => str_contains($line, '|'))) as $key) {
            foreach (str_contains(gridLines('en')[$key], '{0}') ? [0, 1, 2, 5, 21] : [1, 2, 5, 21] as $count) {
                $line = trans_choice("filament-grid::grid.{$key}", $count, ['count' => $count], $locale);

                expect($line)->not->toContain('|')->not->toContain('{')->not->toContain(':count')
                    ->and($count < 2 || str_contains($line, (string) $count))->toBeTrue("[{$locale}] {$key} drops the count for {$count}");
            }
        }
    }
});

it('renders a grid in the app locale', function (): void {
    require_once __DIR__ . '/../Fixtures/OrdersGridPage.php';

    app()->setLocale('de');

    $config = (new OrdersGridPage)->getGrid()->toClientConfig();
    $html = (new OrdersGridPage)->getGrid()->toHtml();

    expect($config['translations']['optional_columns'])->toBe('Optionale Spalten')
        ->and($config['emptyState']['heading'])->toBe('Noch keine Datensätze')
        ->and($html)->toContain('Optionale Spalten');
});

it('falls back to English for keys a locale has not translated', function (): void {
    app('translator')->addLines(['grid.new' => 'Neu', 'grid.date_picker.today' => 'Heute'], 'de_AT', 'filament-grid');
    app()->setLocale('de_AT');

    $translations = Grid::getClientTranslations();

    expect($translations['new'])->toBe('Neu')
        ->and($translations['save'])->toBe('Save')
        ->and($translations['date_picker']['today'])->toBe('Heute')
        ->and($translations['date_picker']['now'])->toBe('Now')
        ->and($translations['actions']['delete'])->toBe('Delete');
});

it('lets an app override a single string', function (): void {
    app('translator')->load('filament-grid', 'grid', 'en');
    app('translator')->addLines(['grid.new' => 'Create'], 'en', 'filament-grid');

    expect(Grid::getClientTranslations())
        ->new->toBe('Create')
        ->save->toBe('Save');
});

it('translates labels on request, like Filament', function (): void {
    app('translator')->addLines(['*.Unit price' => 'Prix unitaire', '*.Archived' => 'Archivé', '*.Duplicate' => 'Dupliquer', '*.Archive' => 'Archiver'], 'fr');
    app()->setLocale('fr');

    expect(TextColumn::make('unit_price')->getLabel())->toBe('Unit price')
        ->and(TextColumn::make('unit_price')->translateLabel()->getLabel())->toBe('Prix unitaire')
        ->and(Filter::make('archived')->translateLabel()->getLabel())->toBe('Archivé')
        ->and(RecordAction::make('duplicate')->translateLabel()->getLabel())->toBe('Dupliquer')
        ->and(BulkAction::make('archive')->translateLabel()->getLabel())->toBe('Archiver')
        ->and(BulkAction::make('archive')->translateLabel(false)->getLabel())->toBe('Archive');
});

it('translates the built-in labels', function (): void {
    app('translator')->addLines(['grid.actions.delete' => 'Supprimer'], 'fr', 'filament-grid');
    app()->setLocale('fr');

    expect(RecordAction::delete()->getLabel())->toBe('Supprimer')
        ->and(BulkAction::delete()->getLabel())->toBe('Supprimer');
});
