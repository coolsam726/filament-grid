<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Concerns;

use Coolsam\FilamentGrid\Actions\RecordAction;
use Coolsam\FilamentGrid\Grid;
use Coolsam\FilamentGrid\Schemas\EmbeddedGrid;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Replace a resource's list table with an Odoo-style grid.
 *
 * Use on a {@see ListRecords} page and define `grid(Grid $grid): Grid` on the page or as a static on the resource (the page wins). The
 * resource's query, policies and record URLs (edit/view and create) are applied before your config.
 *
 * @mixin ListRecords
 */
trait HasGridListing
{
    use InteractsWithGrid;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedGrid::make(),
        ]);
    }

    /**
     * A page-level `grid()` / `{name}Grid()` wins; otherwise fall back to the resource's static method of the same name.
     *
     * @return (callable(Grid): Grid)|null
     */
    protected function resolveGridConfigurator(string $method): ?callable
    {
        if (method_exists($this, $method)) {
            return fn (Grid $grid): Grid => $this->{$method}($grid);
        }

        $resource = static::getResource();

        if (method_exists($resource, $method)) {
            return fn (Grid $grid): Grid => $resource::{$method}($grid);
        }

        return null;
    }

    protected function configureDefaultGrid(Grid $grid): Grid
    {
        $resource = static::getResource();

        return $grid
            ->query(fn () => $resource::getEloquentQuery())
            ->canCreateUsing(fn (): bool => $resource::canCreate())
            ->createUrl(fn (): ?string => $resource::hasPage('create') && $resource::canCreate() ? $resource::getUrl('create') : null)
            ->canEditRecordUsing(fn (Model $record): bool => $resource::canEdit($record))
            ->canDeleteRecordUsing(fn (Model $record): bool => $resource::canDelete($record))
            ->recordUrl(function (Model $record) use ($resource): ?string {
                if ($resource::hasPage('edit') && $resource::canEdit($record)) {
                    return $resource::getUrl('edit', ['record' => $record]);
                }

                if ($resource::hasPage('view') && $resource::canView($record)) {
                    return $resource::getUrl('view', ['record' => $record]);
                }

                return null;
            });
    }

    /**
     * View and Edit when the resource has those pages. Delete is included only when the
     * policy allows it, and only inside the row menu. Actions passed to the grid replace these.
     */
    protected function applyDefaultRecordActions(Grid $grid): Grid
    {
        if ($grid->hasRecordActionsConfigured()) {
            return $grid;
        }

        $resource = static::getResource();
        $actions = [];

        if ($resource::hasPage('view')) {
            $actions[] = RecordAction::make('view')
                ->label(__('filament-grid::grid.actions.view'))
                ->icon('heroicon-o-eye')
                ->url(fn (Model $record): ?string => $resource::canView($record) ? $resource::getUrl('view', ['record' => $record]) : null)
                ->authorize(fn (Model $record): bool => $resource::canView($record));
        }

        if ($resource::hasPage('edit')) {
            $actions[] = RecordAction::make('edit')
                ->label(__('filament-grid::grid.actions.edit'))
                ->icon('heroicon-o-pencil-square')
                ->url(fn (Model $record): ?string => $resource::canEdit($record) ? $resource::getUrl('edit', ['record' => $record]) : null)
                ->authorize(fn (Model $record): bool => $resource::canEdit($record));
        }

        if ($resource::canDeleteAny()) {
            $actions[] = RecordAction::delete();
        }

        return $actions === [] ? $grid : $grid->recordActions($actions);
    }
}
