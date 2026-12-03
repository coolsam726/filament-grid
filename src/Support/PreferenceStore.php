<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Per-user column visibility and widths for the `database` preferences driver.
 */
class PreferenceStore
{
    protected function table(): string
    {
        return (string) config('filament-grid.preferences.table', 'filament_grid_preferences');
    }

    /**
     * @return array{user_type: string, user_id: string} | null
     */
    protected function owner(): ?array
    {
        $user = Auth::guard()->user();

        if (! $user) {
            return null;
        }

        return [
            'user_type' => $user::class,
            'user_id' => (string) $user->getAuthIdentifier(),
        ];
    }

    /**
     * @return array<string, mixed> | null
     */
    public function get(string $grid): ?array
    {
        $owner = $this->owner();

        if (! $owner) {
            return null;
        }

        try {
            $payload = DB::table($this->table())->where($owner)->where('grid', $grid)->value('payload');
        } catch (QueryException) {
            return null;
        }

        return $payload ? json_decode($payload, true) : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(string $grid, array $payload): bool
    {
        $owner = $this->owner();

        if (! $owner) {
            return false;
        }

        try {
            DB::table($this->table())->updateOrInsert(
                [...$owner, 'grid' => $grid],
                ['payload' => json_encode($payload), 'updated_at' => now(), 'created_at' => now()],
            );
        } catch (QueryException) {
            return false;
        }

        return true;
    }
}
