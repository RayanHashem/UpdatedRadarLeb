<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\BikeElectronicsUsers;
use App\Filament\Pages\MobileUsers;
use App\Models\AdminUser;
use App\Models\Game;
use App\Models\Scan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Per-prize user pages list ONE row per player, with scans and spend
 * counted for that prize only.
 */
class UsersByGamePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_player_appears_once_on_the_prize_they_played_and_not_on_others(): void
    {
        $mobile = Game::factory()->pricedAt(1)->create(['name' => 'Mobile']);
        $bike = Game::factory()->pricedAt(4)->create(['name' => 'Bike & Electronics']);

        $player = User::factory()->withBalance(50)->create();
        Scan::factory()->count(3)->pricedAt(1)->create(['user_id' => $player->id, 'game_id' => $mobile->id]);

        // Someone else's Bike scan must not leak onto the Mobile page.
        $bikePlayer = User::factory()->withBalance(50)->create();
        Scan::factory()->pricedAt(4)->create(['user_id' => $bikePlayer->id, 'game_id' => $bike->id]);

        // Admins are never listed, even if they scanned.
        $adminPlayer = User::factory()->admin()->create();
        Scan::factory()->create(['user_id' => $adminPlayer->id, 'game_id' => $mobile->id]);

        $admin = User::factory()->admin()->create();
        $this->actingAs(AdminUser::findOrFail($admin->id), 'admin');

        Livewire::test(MobileUsers::class)
            ->assertCanSeeTableRecords([$player])
            ->assertCanNotSeeTableRecords([$bikePlayer, $adminPlayer])
            ->assertCountTableRecords(1)
            ->assertTableColumnStateSet('game_scans_count', 3, $player->getKey())
            ->assertTableColumnStateSet('game_radar_cash_spent', 3, $player->getKey());

        Livewire::test(BikeElectronicsUsers::class)
            ->assertCanSeeTableRecords([$bikePlayer])
            ->assertCanNotSeeTableRecords([$player])
            ->assertCountTableRecords(1);
    }
}
