<?php

namespace Tests\Feature;

use App\Models\Draw;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Every game must have a Draw row for its current draw_number: created
 * with the game (GameObserver::created) and backfilled for existing games
 * by the 2026_11_28 migration.
 */
class DrawCreationTest extends TestCase
{
    use RefreshDatabase;

    private function runBackfill(): void
    {
        $migration = require database_path('migrations/2026_11_28_000001_backfill_missing_current_draws.php');
        $migration->up();
    }

    public function test_creating_a_game_creates_its_open_draw(): void
    {
        $game = Game::factory()->create(['draw_number' => '3']);

        $draw = Draw::where('game_id', $game->id)->sole();
        $this->assertSame(3, (int) $draw->draw_number);
        $this->assertSame('open', $draw->status);
        $this->assertNotNull($draw->opened_at);
        $this->assertNull($draw->winner_user_id);
    }

    public function test_backfill_creates_missing_draws_once_and_leaves_existing_ones(): void
    {
        // Simulate live: games inserted without the observer, so no Draw rows.
        $mobile = Game::withoutEvents(fn () => Game::factory()->create(['name' => 'Mobile', 'draw_number' => '1']));
        $bike = Game::withoutEvents(fn () => Game::factory()->create(['name' => 'Bike & Electronics', 'draw_number' => '2']));
        // This one already has its current draw.
        $suv = Game::factory()->create(['name' => 'SUV']);
        $suvDraw = Draw::where('game_id', $suv->id)->sole();

        $this->assertSame(0, Draw::whereIn('game_id', [$mobile->id, $bike->id])->count());

        $this->runBackfill();
        $this->runBackfill(); // idempotent

        $mobileDraw = Draw::where('game_id', $mobile->id)->sole();
        $this->assertSame(1, (int) $mobileDraw->draw_number);
        $this->assertSame('open', $mobileDraw->status);
        $this->assertNotNull($mobileDraw->opened_at);

        $this->assertSame(2, (int) Draw::where('game_id', $bike->id)->sole()->draw_number);

        $this->assertSame([$suvDraw->id], Draw::where('game_id', $suv->id)->pluck('id')->all());
        $this->assertSame(3, DB::table('draws')->count());
    }
}
