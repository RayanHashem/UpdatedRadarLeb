<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\MobileUsers;
use App\Filament\Resources\DrawResource\Pages\ListDraws;
use App\Filament\Resources\ScanResource\Pages\ListScans;
use App\Filament\Resources\WalletTransactionResource\Pages\ListWalletTransactions;
use App\Filament\Widgets\ScansChart;
use App\Filament\Widgets\StatsOverview;
use App\Models\AdminUser;
use App\Models\Draw;
use App\Models\Game;
use App\Models\Scan;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Times are stored in UTC but the admin shows them, and counts days, in
 * Lebanon time (config app.display_timezone = Asia/Beirut): UTC+2 in
 * winter, UTC+3 in summer.
 */
class AdminTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private Game $mobile;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Asia/Beirut']);

        $this->mobile = Game::factory()->pricedAt(1)->create(['name' => 'Mobile']);
        $this->player = User::factory()->withBalance(50)->create();

        $admin = User::factory()->admin()->create();
        $this->actingAs(AdminUser::findOrFail($admin->id), 'admin');
    }

    private function scanAt(string $utc): Scan
    {
        return Scan::factory()->create([
            'user_id' => $this->player->id,
            'game_id' => $this->mobile->id,
            'created_at' => $utc,
            'updated_at' => $utc,
        ]);
    }

    private function topupAt(string $utc): WalletTransaction
    {
        return WalletTransaction::factory()->topup()->create([
            'user_id' => $this->player->id,
            'created_at' => $utc,
            'updated_at' => $utc,
        ]);
    }

    /** Calls a widget's protected data method. */
    private function widgetData(object $widget, string $method): mixed
    {
        return (fn () => $this->{$method}())->call($widget);
    }

    public function test_winter_times_show_in_lebanon_time_plus_two(): void
    {
        $scan = $this->scanAt('2026-11-29 08:00:00');
        $tx = $this->topupAt('2026-11-29 08:00:00');

        Livewire::test(MobileUsers::class)
            ->assertTableColumnFormattedStateSet('game_last_played_at', 'Nov 29, 2026 10:00:00', $this->player->getKey());

        Livewire::test(ListScans::class)
            ->assertTableColumnFormattedStateSet('created_at', 'Nov 29, 2026 10:00:00', $scan);

        Livewire::test(ListWalletTransactions::class)
            ->assertTableColumnFormattedStateSet('created_at', 'Nov 29, 2026 10:00:00', $tx);
    }

    public function test_summer_times_show_in_lebanon_time_plus_three(): void
    {
        $scan = $this->scanAt('2026-07-15 08:00:00');
        $draw = Draw::where('game_id', $this->mobile->id)->sole();
        $draw->update(['opened_at' => '2026-07-15 08:00:00', 'closed_at' => '2026-07-20 18:30:00']);

        Livewire::test(MobileUsers::class)
            ->assertTableColumnFormattedStateSet('game_last_played_at', 'Jul 15, 2026 11:00:00', $this->player->getKey());

        Livewire::test(ListScans::class)
            ->assertTableColumnFormattedStateSet('created_at', 'Jul 15, 2026 11:00:00', $scan);

        Livewire::test(ListDraws::class)
            ->assertTableColumnFormattedStateSet('opened_at', 'Jul 15, 2026 11:00 AM', $draw)
            ->assertTableColumnFormattedStateSet('closed_at', 'Jul 20, 2026 9:30 PM', $draw);
    }

    public function test_late_utc_evening_counts_as_the_next_lebanon_day_in_widgets(): void
    {
        $this->scanAt('2026-11-29 21:59:59'); // 23:59:59 on 29 Nov in Beirut
        $this->scanAt('2026-11-29 23:30:00'); // 01:30 on 30 Nov in Beirut
        $this->travelTo(now()->parse('2026-11-30 08:00:00')); // 10:00 on 30 Nov in Beirut

        $stats = collect($this->widgetData(new StatsOverview, 'getStats'))
            ->mapWithKeys(fn ($stat) => [$stat->getLabel() => $stat->getValue()]);
        $this->assertSame('1', $stats['Scans Today']);

        $chart = $this->widgetData(new ScansChart, 'getData');
        $this->assertSame(['Nov 24', 'Nov 25', 'Nov 26', 'Nov 27', 'Nov 28', 'Nov 29', 'Nov 30'], $chart['labels']);
        $this->assertSame([0, 0, 0, 0, 0, 1, 1], $chart['datasets'][0]['data']);
    }

    public function test_late_utc_evening_counts_as_the_next_lebanon_day_in_filters(): void
    {
        $on29 = $this->scanAt('2026-11-29 21:59:59');
        $on30 = $this->scanAt('2026-11-29 23:30:00');
        $txOn29 = $this->topupAt('2026-11-29 21:59:59');
        $txOn30 = $this->topupAt('2026-11-29 23:30:00');

        $day30 = ['from' => '2026-11-30', 'until' => '2026-11-30'];
        $day29 = ['from' => '2026-11-29', 'until' => '2026-11-29'];

        Livewire::test(ListScans::class)
            ->filterTable('created_at', $day30)
            ->assertCanSeeTableRecords([$on30])
            ->assertCanNotSeeTableRecords([$on29])
            ->filterTable('created_at', $day29)
            ->assertCanSeeTableRecords([$on29])
            ->assertCanNotSeeTableRecords([$on30]);

        Livewire::test(ListWalletTransactions::class)
            ->filterTable('created_at', $day30)
            ->assertCanSeeTableRecords([$txOn30])
            ->assertCanNotSeeTableRecords([$txOn29]);
    }

    public function test_summer_lebanon_day_starts_at_21_utc(): void
    {
        $on15 = $this->scanAt('2026-07-15 20:59:59'); // 23:59:59 on 15 Jul in Beirut
        $on16 = $this->scanAt('2026-07-15 21:00:00'); // 00:00 on 16 Jul in Beirut

        Livewire::test(ListScans::class)
            ->filterTable('created_at', ['from' => '2026-07-16', 'until' => '2026-07-16'])
            ->assertCanSeeTableRecords([$on16])
            ->assertCanNotSeeTableRecords([$on15]);
    }
}
