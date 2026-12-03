<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Column preference storage
    |--------------------------------------------------------------------------
    |
    | Where each user's visible columns and column widths are remembered.
    |
    | "database" stores them per user in the `filament_grid_preferences` table
    | (publish and run the migration), so they follow the user across devices.
    | "local" keeps them in the browser's localStorage, which is what Odoo does.
    |
    | A single grid can override this with `->preferencesDriver()`.
    |
    */

    'preferences' => [
        'driver' => env('FILAMENT_GRID_PREFERENCES', 'local'),
        'table' => 'filament_grid_preferences',
    ],

    /*
    |--------------------------------------------------------------------------
    | Records per page
    |--------------------------------------------------------------------------
    */

    'per_page' => 10,

    /*
    | Page sizes offered in the pager. The user's choice is remembered with the
    | column preferences. A single grid can override this with `->perPageOptions()`.
    */

    'per_page_options' => [10, 15, 20],

    /*
    |--------------------------------------------------------------------------
    | Relation search
    |--------------------------------------------------------------------------
    |
    | How many options the many-to-one / many-to-many autocomplete shows before
    | offering "Search more...".
    |
    */

    'relation_search_limit' => 8,

];
