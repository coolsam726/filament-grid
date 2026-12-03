# filament-grid: handover

`coolsam/filament-grid` is a Filament plugin that gives you an Odoo 19-style list view. It has row-at-a-time inline editing, optional columns, drag reordering, grouping, multi-edit, and an editable one2many grid for has-many fields inside forms.

Status on 2 Dec 2026: every feature in the first-release scope is implemented and tested in a demo app. Nothing has been committed. The repository was set up with `git init` on `main`, and the user asked for implementation only, with no commits or pull requests. The package has no README yet.

## Decisions already made

| Topic | Decision |
|---|---|
| Integration | A separate grid component with its own columns. It doesn't replace or patch Filament tables. |
| First-release scope | Everything: read-only grid, inline editing, reordering, grouping, multi-edit, and one2many in forms |
| License | MIT |
| Preferences | Configurable: `local` (browser localStorage) or `database` |
| Package name and location | `coolsam/filament-grid` in `~/Projects/filament-grid`. These were defaults; the user never confirmed them. |
| Targets | Filament `^4\|^5` (developed on 5.12), Livewire 4, PHP 8.4, Laravel 13 |

## The target: "exactly like Odoo 19"

This is the acceptance spec from the original plan.

**Display.** Rows are dense and the header is sticky. Text that doesn't fit is cut off with an ellipsis, numbers are right-aligned, and rows tint on hover. Clicking a header sorts, and clicking again reverses. Columns can be resized by dragging their border. There's a checkbox column; when rows are selected you see "N selected", an Actions menu, and a "Select all N" banner. The pager reads `1-80 / 245`, and you can click the range to edit it. Groups are collapsible and show aggregates, and the footer shows totals.

**Optional columns.** A toggle at the right end of the header opens a checkbox list. Each column is either always shown, optional and shown by default, or optional and hidden by default. Visibility and widths are saved per user and per grid.

**Inline editing.** New lines go at the top or the bottom. Clicking a cell turns the whole row into editors and focuses the clicked cell.

- Tab and Shift+Tab move between cells, wrapping to the next or previous row and saving the current one.
- Enter saves and moves down. On the last row it creates a new line.
- Escape discards the changes, or removes the row if it was new.
- Clicking outside the row saves it. If a field is invalid, it's highlighted, the row stays in edit mode, and a notification appears.
- An "Add a line" link sits at the bottom.
- Relation fields have type-ahead search with "Search More…" and Create "…".
- Multi-edit: select rows, edit one cell, confirm, and the value is applied to all selected records.

**Reordering.** There's always a handle column, with no separate reorder mode. You press the handle, the row lifts, the other rows slide out of the way, and the list scrolls when you near an edge. Only the sequence values that changed are saved. Reordering works within a group and only when the grid is sorted by sequence.

## Architecture as built

**The browser owns the rows.** `grid.blade.php` renders a root element with `wire:ignore`. Alpine (`resources/js/filament-grid.js`, about 1,850 lines) renders and edits every row, so Livewire re-renders can never wipe an edit in progress. Every server call is renderless and returns JSON:

- On pages, the call is `$wire.callGrid(gridName, method, args)` (`Concerns/InteractsWithGrid`).
- In forms, the call is `$wire.callSchemaComponentMethod(componentKey, 'callGrid', {method, args})`, which reaches `GridField::callGrid`. That method is marked `#[Exposed]` and `#[Renderless]`.
- `Support/GridEndpoints::handle()` accepts only a fixed list of methods and throws `InvalidArgumentException` for anything else:
  - On pages: fetch, fetchGroup, saveRow, createRow, bulkUpdate, reorder, search, quickCreate, prepareBulkAction, runBulkAction, savePreferences.
  - In forms: validateRow, presentRows, search, quickCreate, savePreferences.

**Row editing is a state machine in the browser.** It tracks a draft against the original values. `commitEdit()` shares one promise, so a row is never saved twice at once, and it won't resend a draft that already failed validation. Tab, Enter, Escape, the arrow keys and clicking outside the row are all handled here. The server sends back either a presented row or errors per field, plus a Filament "Invalid fields" notification.

**What the server returns.** `Support/RowPresenter` returns `{key, values, labels, cells (escaped HTML), readonly[], editable, url}`. `GridEndpoints::validateAndFill()` only fills grid columns that aren't read-only, which protects against mass assignment. Saves run in a transaction and call each column's `afterSave`, which is how tags are synced.

**Search view.** Search facets are combined with AND. Filters are combined with OR inside their group and AND across groups. Group-by can be any `groupable()` column, and date columns can group by year, month or day. Grouping uses SQL `GROUP BY`, with date expressions per database driver (sqlite, mysql, pgsql, sqlsrv) and SUM or AVG aggregates. When ungrouped, the footer totals are computed in the browser, from the selected rows if any are selected. When grouped, they come from the server.

**Reordering.** Drag uses custom pointer events, not SortableJS. `Support/Resequencer` hands the dragged rows' existing sequence values back out in the new order.

**One2many fields.** `Forms/GridField` keys its state by uuid for new lines and `record-{id}` for saved ones, and syncs it with `$wire.$entangle`. It saves through Repeater-style hooks: `loadStateFromRelationshipsUsing` and `saveRelationshipsUsing`, with `dehydrated(false)`. When saving, it deletes missing lines, sets the order column, saves, calls `afterSave`, and fills the state again. Lines are validated by a field rule that produces messages like "Line 1: The Description field is required." `Forms/GridLine` is a model with no table, used when the state is a plain array rather than a relationship.

**Assets.** The JavaScript is registered as an `AlpineComponent` and loaded with `x-load`. The CSS is registered with `loadedOnRequest()` and loaded with `x-load-css`. `php artisan filament:assets` copies these files into the app, so you must run it again after every build; `bin/dev-publish.sh` does this for you. Styling uses `--fg-*` tokens built from Filament's CSS variables (`--primary-600`, `--gray-*`, `--danger-*`) and supports dark mode through the `.dark` class. The button reset uses `:where()` so its specificity stays at zero.

## Where things live

```
src/
  Grid.php                     builder: query/model, columns, filters, bulkActions, editable(NewRowPosition),
                               creatable, reorderable(column), selectable, multiEdit, perPage, defaultSort,
                               defaultGroup, recordUrl, can*Using, createRecordUsing/saveRecordUsing,
                               preferencesDriver/Key, emptyState, forField (form mode), toClientConfig, toHtml
  Columns/                     Column (base) + Text, Number, Money, Date, Select, Badge, Boolean (toggle),
                               Priority (stars), Progress, BelongsTo, Tags; Concerns/SearchesRelatedRecords
                               (titleAttribute, searchColumns, quickCreate(bool|Closure))
  Filters/Filter.php           make, label, group, query(Closure), default
  Actions/BulkAction.php       make, delete() preset, requiresConfirmation, action, authorize
  Concerns/InteractsWithGrid   getGrid(name) (cached; calls grid() / {name}Grid()), callGrid endpoint
  Concerns/HasGridListing      drop-in for ListRecords: content() = EmbeddedGrid; wires resource query,
                               canCreate/canEdit/canDelete and record URLs
  Schemas/EmbeddedGrid.php     schema component that renders a page grid
  Forms/GridField.php          one2many field; Forms/GridLine.php attribute-bag model
  Support/                     GridEndpoints, RowPresenter, Resequencer, PreferenceStore
  Enums/                       NewRowPosition, Aggregate, DateInterval
resources/js/filament-grid.js  the client engine (source); built to resources/dist/
resources/css/filament-grid.css
resources/views/               grid, forms/grid-field, partials/{toolbar,table,editors,overlays}
                               overlays are x-teleport'ed to <body> (popovers, autocomplete, confirm dialog)
resources/lang/en/grid.php     all UI strings
config/filament-grid.php       preferences.driver (env FILAMENT_GRID_PREFERENCES, default local),
                               preferences.table, per_page (80), relation_search_limit (8)
database/migrations/create_filament_grid_preferences_table.php.stub
bin/build.mjs                  copy/minify js + css into resources/dist
bin/dev-publish.sh [app]       build + filament:assets + view:clear in the demo app
tests/Feature/GridEndpointsTest.php   22 Pest tests against an in-memory SQLite schema
tests/Browser/                 Playwright scripts against the demo app (see below)
```

## Using it (as in the demo)

On a list page:

```php
class ListOrders extends ListRecords
{
    use HasGridListing;

    public function grid(Grid $grid): Grid
    {
        return $grid
            ->editable(NewRowPosition::Bottom)
            ->reorderable('sort')
            ->multiEdit()
            ->columns([
                TextColumn::make('number')->required()->searchable()->sortable(),
                BelongsToColumn::make('customer')->searchable()->sortable()->groupable()->quickCreate(),
                BadgeColumn::make('status')->options([...])->colors([...])->groupable(),
                BooleanColumn::make('is_urgent')->toggle()->optional(),
                MoneyColumn::make('total')->currency('USD')->sum(),
                DateColumn::make('created_at')->optional(hidden: true)->readOnly(),
            ])
            ->filters([Filter::make('urgent')->query(fn ($q) => $q->where('is_urgent', true))])
            ->bulkActions([BulkAction::delete()]);
    }
}
```

In a form, for a one2many field:

```php
GridField::make('lines')
    ->relationship()
    ->reorderable('sort')
    ->gridColumns([
        BelongsToColumn::make('product')->required()->quickCreate(fn (string $search) => Product::create([...])),
        TextColumn::make('description')->required(),
        NumberColumn::make('quantity')->decimals(2)->default(1),
        MoneyColumn::make('unit_price')->currency('USD'),
        MoneyColumn::make('subtotal')->getStateUsing(fn ($record) => $record->quantity * $record->unit_price)->sum(),
    ]);
```

## Dev workflow

```bash
cd ~/Projects/filament-grid
composer test          # Pest (22 passing)
composer analyse       # PHPStan (clean; trait.unused ignored in phpstan.neon.dist)
composer format        # Pint
bin/dev-publish.sh     # after ANY js/css change, or the demo keeps serving the old asset
```

**Demo app.** It's at `~/Projects/filament-chrome-demo` and pulls in the package through a Composer path repository (`coolsam/filament-grid:@dev`). Start it with `php artisan serve` on http://localhost:8000 and log in as `admin@example.com` / `password`.

- Orders list page: `app/Filament/Resources/Orders/Pages/ListOrders.php`.
- Order form with the order-lines grid: `.../Orders/Schemas/OrderForm.php`.
- Demo additions:
  - migration `2026_12_02_120000_add_grid_demo_columns.php` (adds `sort`, `priority` and `is_urgent` to orders, and creates `order_lines`)
  - `app/Models/OrderLine.php`
  - `Order::lines()`
- A stray `s` that caused a syntax error in `AdminPanelProvider.php` (line 46) was removed.

**Browser tests** are in `tests/Browser`. They need the demo server running. They use the Chromium that Playwright already has in `~/.cache/ms-playwright/chromium-1255`.

```bash
cd tests/Browser && npm i
node shot.mjs        # screenshot the orders list
node interact.mjs    # list page: edit, Tab, autocomplete, Enter/Esc, validation, toggle, drag, multi-edit, group-by, optional columns
node field.mjs       # order-lines grid in Edit Order: edit, add line, autocomplete, drag, delete, save, line validation
node create.mjs      # Create Order with a quick-created product (rename "Zeta widget" / "ORD-GRID-3" each run)
# these scripts change demo data; reset it afterwards:
(cd ~/Projects/filament-chrome-demo && php artisan tinker ~/Projects/filament-grid/tests/Browser/restore.php)
```

Screenshots are written to `tests/Browser/screenshots/`. Each script prints one line per step and ends with `no console errors` when everything passed.

## Progress against the plan

| Phase | Status |
|---|---|
| 0. Spike | Skipped. Built straight against the spec above. No Odoo recordings were made. |
| 1. Read-only grid | Done: sorting, pager, search facets, filters, selection and select-all, bulk actions, optional columns, resizing, preferences with both drivers |
| 2. Inline editing | Done: state machine, keyboard map, validation display, Add a line, discard, click outside to save, per-row authorization (`canEditRecordUsing`) |
| 3. Field editors | Done: text, number, money, date and datetime, select, badge, toggle, belongs-to type-ahead with quick create, tags, priority stars, progress (read-only) |
| 4. Reordering | Done: handle, lift and shift animation, auto-scroll, partial resequencing, disabled unless sorted by sequence |
| 5. Grouping | Done, one level only: lazy group loading, a pager per group, aggregates, Add a line inside a group (takes the group's value) |
| 6. Multi-edit | Done, with a confirmation dialog and select-all beyond the current page |
| 7. Integration | `HasGridListing` for list pages and the `GridField` one2many field are done. Relation managers are not done. |
| 8. Hardening | Partly done: 22 Pest tests and Playwright scripts. Missing: screen-reader support (`role="grid"`, `aria-rowindex`), tuning for 500+ rows, a docs site. |

Bugs found and fixed in the last session:

- "Add a line" didn't focus the new row. The cause was a nested `$nextTick` that ran before the editors rendered.
- Tab on an autocomplete item went back to the product input instead of moving on.
- Clicking an item in the teleported autocomplete list crashed, because `$root` is undefined there. The grid now uses `gridEl`, the root element captured in `init()`.
- A failed quick-create threw a server error. It now shows a notification.

## Known gaps and next steps

1. Write a README with installation (`filament:assets`, publishing the migration, `FILAMENT_GRID_PREFERENCES`), the column API and the `GridField` API.
2. Add Pest coverage for `GridField`: loading and saving the relationship, line validation, `presentRows`. At the moment it's only tested in the browser.
3. Add Odoo's "Create and edit…" to relation autocomplete, which opens a form modal.
4. Make "Search More…" open a search dialog. Today it loads more results inline in the dropdown.
5. Support grouping on more than one level.
6. Support relation managers. Possibly let page grids use Filament's own Actions and Filters through a thin adapter; today the grid has its own `Filter` and `BulkAction`.
7. Accessibility: grid roles, `aria-rowindex`, announcing edit mode.
8. Test performance with 500+ rows, and consider virtualizing the list.
9. Confirm the package name and vendor with the user, then make the first commit.

## Gotchas

- After changing JS or CSS, always run `bin/dev-publish.sh`. Otherwise the browser keeps loading the old copy from the app's `public/`.
- Don't use Alpine `$root` or `$refs` in the JS engine for anything that might run from the teleported overlays. Use `this.gridEl`.
- Don't call `startEdit()` from inside a `$nextTick` callback. Alpine runs nested ticks before the reactive render, so focusing the editor fails.
- Livewire must never re-render the grid body. Keep `wire:ignore` on the root and send changes as JSON.
- An outside click doesn't save the row when it lands in `[data-fg-popover]`, in `[data-fg-keep-edit]`, inside the row being edited, or on a data cell of another row (that row starts editing instead).
