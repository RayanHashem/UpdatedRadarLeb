<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Only games that were toggled off→on ever got a Draw row (see
     * GameObserver), so some prizes (Mobile, Bike & Electronics on live)
     * have none. For every game with no Draw row for its current
     * draw_number, create one, mirroring GamesSeeder: status "open",
     * opened_at = now.
     *
     * Idempotent (skips games that already have the row) and query-builder
     * only, so it runs on SQLite and Postgres.
     */
    public function up(): void
    {
        $now = now();

        DB::table('games')->orderBy('id')->get(['id', 'draw_number'])
            ->each(function ($game) use ($now) {
                $drawNumber = (int) ($game->draw_number ?? 1);

                $exists = DB::table('draws')
                    ->where('game_id', $game->id)
                    ->where('draw_number', $drawNumber)
                    ->exists();

                if ($exists) {
                    return;
                }

                DB::table('draws')->insert([
                    'game_id' => $game->id,
                    'draw_number' => $drawNumber,
                    'status' => 'open',
                    'opened_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    /**
     * Intentionally a no-op: the rows may have been used (winners, closed
     * draws) by the time anyone rolls back, so they are never deleted.
     */
    public function down(): void
    {
        //
    }
};
