<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Persists a drag-and-drop order by redistributing the sequence values the
 * moved rows already had, so records on other pages keep their place.
 */
class Resequencer
{
    /**
     * @param  Builder<Model>  $query
     * @param  array<int | string>  $orderedKeys
     * @return int Number of records whose sequence changed.
     */
    public static function apply(Builder $query, string $column, array $orderedKeys): int
    {
        $orderedKeys = array_values(array_unique(array_map('strval', $orderedKeys)));

        if ($orderedKeys === []) {
            return 0;
        }

        $model = $query->getModel();

        $records = (clone $query)
            ->whereKey($orderedKeys)
            ->get()
            ->keyBy(fn (Model $record): string => (string) $record->getKey());

        $orderedKeys = array_values(array_filter($orderedKeys, fn (string $key): bool => $records->has($key)));

        $current = array_map(fn (string $key) => $records[$key]->getAttribute($column), $orderedKeys);
        $numeric = array_values(array_filter($current, fn ($value): bool => is_numeric($value)));

        if (count($numeric) === count($current) && count(array_unique($numeric)) === count($numeric)) {
            $sequence = array_map('intval', $numeric);
            sort($sequence);
        } else {
            $start = $numeric === [] ? 1 : (int) min($numeric);
            $sequence = range($start, $start + count($orderedKeys) - 1);
        }

        $changed = 0;

        $model->getConnection()->transaction(function () use ($orderedKeys, $records, $sequence, $column, &$changed): void {
            foreach ($orderedKeys as $index => $key) {
                $record = $records[$key];

                if ((string) $record->getAttribute($column) === (string) $sequence[$index]) {
                    continue;
                }

                $record->setAttribute($column, $sequence[$index]);
                $record->save();
                $changed++;
            }
        });

        return $changed;
    }
}
