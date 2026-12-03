<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Support;

/**
 * Helpers for the grid's "boot" state: the server-rendered markup stays hidden (and its space reserved)
 * until the lazily loaded stylesheet AND the Alpine component are both ready. See partials/boot.blade.php.
 */
class Boot
{
    /**
     * Approximate pixel height of the fully rendered grid, so the reserved space matches what is
     * revealed. Mirrors the default row metrics in filament-grid.css (header, 35px rows, footers).
     *
     * @param  array<string, mixed>  $config  The client config (see Grid::toClientConfig()).
     */
    public static function height(array $config): int
    {
        $rows = count($config['initial']['rows'] ?? []);
        $features = $config['features'] ?? [];
        $hasAggregates = collect($config['columns'] ?? [])->contains(fn ($column): bool => ! empty($column['aggregate']));

        if (($config['mode'] ?? 'page') === 'page') {
            // Toolbar (34) + gap (12), card border (2), header (38), rows, pager/footer (34).
            return 46 + 2 + 38 + 35 * max(1, $rows) + 34;
        }

        $rows = max($rows, (int) ($config['minimumRows'] ?? 0));
        $height = 34 + 35 * max(1, $rows);

        if (! empty($features['editable']) && ! empty($features['creatable'])) {
            $height += 34; // "Add a line"
        }

        $hasTools = collect($config['columns'] ?? [])->contains(fn ($column): bool => ! empty($column['searchable']))
            || ! empty($config['filters'])
            || ! empty($config['groupables']);

        if (empty($features['editable']) && $hasTools) {
            $height += 46; // search / filter / group toolbar
        }

        if ($hasAggregates) {
            $height += 34;
        }

        // The card border is dropped inside a notebook.
        return $height + (empty($config['notebook']) ? 2 : 0);
    }
}
