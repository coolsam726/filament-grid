# Filament Grid

An Odoo-style list grid for Filament v4 and v5. It is a separate grid, not a patch of Filament tables: a list page renders this grid instead of a table, and the same columns drive an editable `GridField` (has-many, has-one, or belongs-to-many) and a read-only `GridEntry`. Lists can be inline-editable or read-only, with grouping, filters, search, sort, optional columns, column resize, drag-to-reorder columns, drag-handle row reorder, pinned columns, and multi-edit. `GridField` edits related lines inside a form. `GridEntry` shows the same columns read-only. Mobile cards are opt-in. Column visibility, column order, column widths, and page size are remembered per user per grid.

[![Packagist Version](https://img.shields.io/packagist/v/coolsam/filament-grid?style=for-the-badge&logo=packagist&logoColor=white&labelColor=1e2340&color=5b5bf0)](https://packagist.org/packages/coolsam/filament-grid)
[![Packagist Downloads](https://img.shields.io/packagist/dt/coolsam/filament-grid?style=for-the-badge&logo=packagist&logoColor=white&labelColor=1e2340&color=4545d8)](https://packagist.org/packages/coolsam/filament-grid)
[![PHP Version](https://img.shields.io/badge/PHP-%5E8.2-777BB4?style=for-the-badge&logo=php&logoColor=white&labelColor=1e2340)](https://packagist.org/packages/coolsam/filament-grid)
[![Filament Version](https://img.shields.io/badge/Filament-%5E4.0%20%7C%20%5E5.0-5b5bf0?style=for-the-badge&labelColor=1e2340&logoColor=white)](https://packagist.org/packages/coolsam/filament-grid)
[![License: MIT](https://img.shields.io/badge/license-MIT-5b5bf0?style=for-the-badge&logo=opensourceinitiative&logoColor=white&labelColor=1e2340)](https://github.com/coolsam726/filament-grid)

![Orders list](docs/images/orders-grid.png)

_Orders list._

## Requirements

PHP `^8.2` and `filament/filament` `^4.0` or `^5.0`, from this package's `composer.json`.

This package does not constrain Laravel or Livewire. Install the Laravel and Livewire versions your Filament release requires. Current Filament 4.x (`filament/support` 4.x) requires `illuminate/contracts` `^11.28`, `^12.0`, or `^13.0`, and Livewire `^3.8.12`. Current Filament 5.x (`filament/support` 5.12) requires the same Laravel constraint and Livewire `^4.4.9`.

Composer discovers the service provider. There is no panel plugin to register.

## Installation

```bash
composer require coolsam/filament-grid
php artisan filament-grid:install
```

`filament-grid:install` is the install step. It runs `php artisan filament:assets`, publishes the config and the preferences migration, writes `FILAMENT_GRID_PREFERENCES` to `.env` when that key is absent (`local` by default), and runs migrations. `--force` overwrites published config and migration files. `--no-migrate` skips migrations. `--preferences=local` or `--preferences=database` sets the driver in `.env`. An existing `FILAMENT_GRID_PREFERENCES` line is left unchanged when `--preferences` is omitted.

`filament:assets` publishes the Alpine component and stylesheet registered by `FilamentGridServiceProvider` (`coolsam/filament-grid`). The grid loads that CSS when it renders. Run `php artisan filament-grid:install` again after you upgrade the package.

Column preferences default to the browser (`localStorage`). To store them in the database, install with the database driver:

```bash
php artisan filament-grid:install --preferences=database
```

That publishes the config and migration, migrates, and sets the env key. The same publish and migrate steps on their own are:

```bash
php artisan vendor:publish --tag=filament-grid-config
php artisan vendor:publish --tag=filament-grid-migrations
php artisan migrate
```

In `.env`:

```dotenv
FILAMENT_GRID_PREFERENCES=database
```

`local` is the default and matches the config file shipped with the package.

`database` writes one row per user per grid in `filament_grid_preferences` (or the table set as `preferences.table`). The signed-in user is the owner.

A grid can override the driver with `->preferencesDriver('local')` or `->preferencesDriver('database')`.

For local development of this repository, add a path repository in the app and require the dev version. That is not the normal install:

```json
"repositories": [
    { "type": "path", "url": "../filament-grid" }
]
```

```bash
composer require coolsam/filament-grid:@dev
```

## List page

Use `HasGridListing` on the resource's list page. It replaces the table in the page body with the grid and applies the resource query, create permission, create URL, edit and delete permissions, and record URL before your configuration runs.

Define the grid as `OrderResource::grid(Grid $grid): Grid`, or as `grid()` on the list page. A page method is used on its own. The resource method runs only when the page calls it.

```php
use Coolsam\FilamentGrid\Concerns\HasGridListing;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    use HasGridListing;
}
```

```php
use Coolsam\FilamentGrid\Actions\BulkAction;
use Coolsam\FilamentGrid\Actions\RecordAction;
use Coolsam\FilamentGrid\Columns\BadgeColumn;
use Coolsam\FilamentGrid\Columns\BelongsToColumn;
use Coolsam\FilamentGrid\Columns\BooleanColumn;
use Coolsam\FilamentGrid\Columns\DateColumn;
use Coolsam\FilamentGrid\Columns\MoneyColumn;
use Coolsam\FilamentGrid\Columns\PriorityColumn;
use Coolsam\FilamentGrid\Columns\TagsColumn;
use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Filters\Filter;
use Coolsam\FilamentGrid\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

public static function grid(Grid $grid): Grid
{
    return $grid
        ->editable()
        ->reorderable('sort')
        ->cards()
        ->columns([
            TextColumn::make('number')->required()->searchable()->sortable(),
            BelongsToColumn::make('customer')->searchable()->sortable()->groupable(),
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
        ])
        ->filters([
            Filter::make('draft')->group('state')->query(fn (Builder $query) => $query->where('status', 'draft')),
            Filter::make('paid')->group('state')->query(fn (Builder $query) => $query->where('status', 'paid')),
            Filter::make('urgent')->query(fn (Builder $query) => $query->where('urgent', true)),
        ])
        ->bulkActions([
            BulkAction::delete(),
        ])
        ->recordActions([
            RecordAction::make('view')
                ->icon('heroicon-o-eye')
                ->url(fn (Model $record): string => static::getUrl('view', ['record' => $record])),
            RecordAction::delete(),
        ]);
}
```

A page-level override starts from the resource method when you call it:

```php
use Coolsam\FilamentGrid\Grid;

public function grid(Grid $grid): Grid
{
    return OrderResource::grid($grid)->perPage(20);
}
```

`->editable()` turns on inline editing. New rows are added at the bottom. Pass `Coolsam\FilamentGrid\Enums\NewRowPosition::Top` to `editable()`, or call `newRowPosition()`, to add them at the top.

Leave the grid non-editable for a read-only list. Search, filters, grouping, and sort still run on the server.

`->reorderable('sort')` shows a drag handle and stores the order in that integer column. The column name defaults to `sort`. Dragging is available while the list is sorted by sequence. Sorting by another column disables the handle until the list is back on sequence order.

`->cards()` renders each record as a card at viewports up to 640px. Wider screens keep the table.

`->cardTitle('number')` picks the heading. Otherwise the first visible text, badge, or belongs-to column is used. `->cardHidden()` on a column leaves it out of the card body.

Search adds a facet for one searchable column at a time: type a term, then choose the column.

Filters in the same `group()` are OR. Filters in different groups are AND. `->default()` on a filter selects it initially.

`->groupable()` columns appear under Group By. Date columns that include a calendar date can group by year, month, or day. `->defaultGroup('status')` and `->defaultSort('number')` set the initial view.

The Actions menu runs `BulkAction`s against the selection. `BulkAction::delete()` deletes the selected records the user is allowed to delete. A custom action receives the selected `$records`.

`->multiEdit()` is on when the grid is editable and selectable. Editing a cell with several rows selected asks for confirmation, then writes that column on each selected record. `multiEdit(false)` turns it off.

If you omit `recordActions()`, the list page adds View and Edit when the resource has those pages and the policy allows them, and Delete when `canDeleteAny()` is true. Passing `recordActions()` replaces that list, including an empty array.

`url()` is a link. `action()` runs on the server for that record. `RecordAction::delete()` deletes one record when `canDeleteRecord()` allows it. The icons `heroicon-o-eye`, `heroicon-o-pencil-square`, and `heroicon-o-trash` are drawn in the menu.

A generated list page often still has `CreateAction::make()` in `getHeaderActions()`. That header button stays. The grid has its own New button. Remove the header action when you only want the one in the grid.

## Form

`GridField` edits a has-many, has-one, or belongs-to-many relationship inside a form. Lines stay in the form state and are written to the relationship when the form is saved. The field name is the relationship name when you call `relationship()` with no arguments. Any other relationship type throws.

A belongs-to-many loads the related records, including pivot attributes that match grid columns.

Saving creates new related records and attaches them, updates existing ones, and detaches lines that were removed. The related record stays in the database.

`reorderable()` writes the position onto the pivot. Other pivot columns that match a grid column (other than the foreign keys or the order column) are filled from the row.

```php
use Coolsam\FilamentGrid\Columns\MoneyColumn;
use Coolsam\FilamentGrid\Columns\NumberColumn;
use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Forms\GridField;

GridField::make('lines')
    ->label('Order lines')
    ->relationship()
    ->reorderable()
    ->gridColumns([
        TextColumn::make('description')->required(),
        NumberColumn::make('quantity')->integer(),
        MoneyColumn::make('price')->currency('USD'),
    ]);
```

`reorderable()` uses the `sort` column. Dragging updates the form state. The integer is stored when the form is saved: on the related model for a has-many, on the pivot for a belongs-to-many.

`filters()` takes the same `Filter::make()->query()` list as a page grid. The field has no fetch endpoint, so each loaded row is tagged with the filter names it matches and the browser applies them.

Toggling a filter commits the row that is mid-edit first. If that commit fails, the draft stays and the filter does not change. A new unsaved line stays visible.

`autosave()` is off by default. Turn it on with `->autosave()` (800ms), `->autosave(1500)`, or a closure that returns the delay in milliseconds.

After the user pauses, the line is validated and committed into the form state. The parent record stays unsaved until the form is submitted. `Ctrl+S` or `Cmd+S` saves the current row and submits the parent form, the same submit as the page's Save button.

On its own, the field is wrapped in an Odoo-style notebook: one underlined tab carrying the field label, with the grid flush in the panel. `->notebook(false)` renders the field without that tab. Inside a `Notebook` tab the inner strip is skipped automatically.

`addable(false)` and `deletable(false)` hide "Add a line" and the row delete button. `minimumRows()` pads the empty area (the default is 3).

An editable field leaves out the search toolbar unless it has `filters()`. A disabled field includes the toolbar, and search, group, and sort then run in the browser for columns that are searchable, groupable, or sortable.

## Infolist

`GridEntry` is read-only. It uses the same columns as `GridField`, loads the relationship named by the entry (or `relationship()`), and does not offer editors, "Add a line", or delete.

```php
use Coolsam\FilamentGrid\Columns\NumberColumn;
use Coolsam\FilamentGrid\Columns\TextColumn;
use Coolsam\FilamentGrid\Infolists\GridEntry;

GridEntry::make('lines')
    ->label('Order lines')
    ->gridColumns([
        TextColumn::make('description')->searchable()->sortable(),
        NumberColumn::make('quantity'),
    ]);
```

The same one-tab notebook wrapper is on by default. `->notebook(false)` removes it, and a `GridEntry` placed in a `Notebook` tab does not render a second strip.

`->cards()` is the same opt-in phone layout as on a list.

`filters()` is the same predefined-filter list as on a page grid and on `GridField`. Each loaded row is tagged with the filters it matches, and the browser applies them.

When a column is `searchable()` or `groupable()`, or the entry has filters, it shows the search toolbar. Search and group-by then run in the browser on the rows already loaded. Clicking a `sortable()` header sorts those rows the same way.

Every related record is loaded. The entry is not paged.

## Notebook

Forms and infolists share Filament's schema components, so one notebook covers both. `Notebook::make()` takes `Tab::make('Label')->schema([...])` pages. The strip uses the same underline tabs as the one-tab grid wrapper. The active tab has the primary underline. Arrow keys, Home, and End move between tabs while focus is on the strip. Tab and `Ctrl/Cmd+S` are left to the grid and the form.

```php
use Coolsam\FilamentGrid\Schemas\Notebook;
use Coolsam\FilamentGrid\Schemas\Notebook\Tab;
use Filament\Forms\Components\DateTimePicker;

Notebook::make([
    Tab::make('Order lines')->schema([
        GridField::make('lines')->relationship()->gridColumns([/* ... */]),
    ]),
    Tab::make('Schedule')->schema([
        DateTimePicker::make('ordered_at'),
    ]),
])
```

A `GridField` or `GridEntry` inside a tab does not render its own one-tab notebook. `->notebook(false)` is what that detection does.

## Columns

Every column supports `label()`, `optional()` (shown in the optional-columns menu; `optional(hidden: true)` starts hidden), `width()` in pixels, `alignment()` (`start`, `end`, `center`), `sortable()`, `searchable()`, `groupable()`, `readOnly()`, `required()`, `rules()`, `default()`, `placeholder()`, `tooltip()`, `formatStateUsing()`, `hidden()` / `visible()`, and `cardHidden()`. `sum()` and `avg()` add a footer aggregate. `getStateUsing()` is display-only.

`prefix()` and `suffix()` (string or closure) are shown in the cell and in the text editor.

`url()` makes the displayed text a link. A string is the href. `true` or a closure uses the state when it looks like `http://`, `https://`, `//`, or `mailto:`. Clicking the link follows it and does not start an edit.

`copyable()` adds a copy control that writes the state text to the clipboard and does not start an edit.

`pin()` (`true` or `'left'`) sticks the column to the left, after the handle and checkbox. `pin('right')` sticks it before the trailing actions. Several left pins stack in column order.

Pinned cells use an opaque background and a hairline so scrolled content does not show through. Cards (640px and below) ignore pins. If the pinned columns would leave less than 120px to scroll, the extra pins stay in normal flow.

**Text.** `TextColumn::make('number')`. `maxLength()`, `email()`, `mask()`. `mask()` is a pattern applied while typing: `9` is a digit, `a` is a letter, `*` is any character, and any other character is a literal (Alpine's mask). Example: `mask('999-999')`. Tab, Enter, and Escape still move through the grid.

**Number.** `NumberColumn::make('quantity')`. Right-aligned. `decimals()`, `integer()`, `minValue()`, `maxValue()`.

**Money.** `MoneyColumn::make('total')->currency('USD')`. A number column that formats a currency. `locale()` overrides the app locale. `decimals()` defaults to 2.

**Date.** `DateColumn::make('ordered_on')` is a date with no time. The picker is Filament's `DateTimePicker`, and the cell format follows Filament's text-column style:

- `date()` / `date('M j, Y')` — date cell. A string or closure is the display format. `date(false)` turns the date part off.
- `dateTime()` / `dateTime('M j, Y H:i')` — date and time.
- `time()` / `time('H:i')` — time. `time(false)` turns the time part off.
- `since()` — relative text (`diffForHumans()`).
- `timezone('America/New_York')` — picker timezone and display timezone.
- `native(true)` — the browser's date control. This is the default. `native(false)` uses the grid's calendar popup.
- `minDate()` / `maxDate()` — earliest and latest value. A date string, `Carbon`, or a closure.
- `displayFormat('d/m/Y')` — format used for the non-native field and as the cell format when you set it explicitly.

Also on the class: `seconds()`, `format()` (the stored format), `disabledDates()`, `locale()`, `firstDayOfWeek()`, `weekStartsOnMonday()`, `weekStartsOnSunday()`, `closeOnDateSelection()`, and `isoDate()` / `isoDateTime()` / `isoTime()`. `configurePicker()` receives the underlying `DateTimePicker` when you need a method this column does not mirror.

**Select.** `SelectColumn::make('status')->options([...])`. Options are an array of value => label, a backed enum class, or a closure. Search matches the labels.

**Badge.** `BadgeColumn::make('status')->options([...])->colors(['paid' => 'success'])`. A select that renders a badge. Colors are Filament color names (`primary`, `success`, `warning`, `danger`, `info`, `gray`). A backed enum used as `options()` can implement Filament's `HasColor`.

**Boolean.** `BooleanColumn::make('urgent')`. A checkbox while editing. `toggle()` is a switch that flips without opening the row, on an editable grid.

**Priority.** `PriorityColumn::make('priority')->stars(3)`. Stars, click to set, click the current star to clear. The default is 3.

**Progress.** `ProgressColumn::make('percent')->max(100)`. Read-only bar. `max` is the value that fills the bar, and the label is a percent of that.

**BelongsTo.** `BelongsToColumn::make('customer')`. The column name is the relationship. The cell shows `titleAttribute()` (default `name`) and edits it with an autocomplete. `searchColumns([...])`, `modifyRelatedQueryUsing()`, `quickCreate()`. `quickCreate()` offers `Create "term"` and saves a related record with the title attribute set, or pass a closure that receives `$search` and returns the new model. The autocomplete lists `relation_search_limit` options (default 8) before "Search more...".

**Tags.** `TagsColumn::make('tags')`. A many-to-many, shown as chips and edited with an autocomplete. Same title, search, and quick-create methods as belongs-to. Tags are never sortable or groupable. The related ids are synced in `afterSave()`. `json()` stores the tag strings on an array attribute instead of syncing a relationship. A column whose name is cast to `array`, `json`, or `collection`, and which is not a relationship, is stored that way without calling `json()`. `json()` forces the attribute even when a relationship of that name exists.

## Behavior

The page-size menu defaults to 10, 15, and 20 (`per_page` is 10). Change them in `config/filament-grid.php` or with `perPage()` and `perPageOptions()`. An empty `perPageOptions()` hides the menu.

The user's choice is stored with that grid's preferences, in `localStorage` or the database, and reused when it is still one of the offered sizes. Field grids and infolist entries do not page.

New on a list goes to the resource create page when the grid is not inline-editable, the resource has a create page, and `canCreate()` passes. On an editable grid, New inserts a row. `creatable(false)` hides the button in both cases.

Optional columns, column order, and resized widths are stored on the same payload (`visible`, `order`, and `widths`). Drag a column header to move it. The handle, the checkbox, and the trailing action column stay put.

A completed drag does not also toggle sort. A drag that starts on the resize handle resizes instead of reordering. Hidden optional columns keep their place in `order` and come back in that position.

The database driver keeps known column names only, drops unknown names, and appends any column missing from the saved order.

Drag the header edge to resize. When the columns are wider than the frame, the grid scrolls horizontally and keeps a thin bar under the rows. Pinned columns stay fixed during that scroll. The card layout does not offer resize, pinning, or that bar.

`->autosave()` on a list grid saves the record after the pause (800ms unless you pass a delay). It does not submit a surrounding form. It is off by default, and it runs only while the grid is editable.

After you change this package's JS or CSS in a path repository, run `php artisan filament:assets` in the app so Filament copies the built files again.

## Developing

`composer test` runs Pest, `composer analyse` runs PHPStan, and `composer format` runs Pint. `bin/dev-publish.sh` rebuilds `resources/dist` and runs `filament:assets` plus `view:clear` in `../filament-chrome-demo`, or in the path you pass as the first argument. Browser checks live in `tests/Browser` and need a Filament app to open.

## License

MIT.
