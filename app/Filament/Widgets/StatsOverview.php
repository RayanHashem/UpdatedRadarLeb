<?php

namespace App\Filament\Widgets;

use App\Filament\Support\AdminTime;
use App\Models\User;
use App\Models\Scan;
use App\Models\Game;
use App\Models\WalletTransaction;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatsOverview extends BaseWidget
{
    protected static ?int $sort = 1;

    protected static ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        // "Today" is the Lebanon day, queried as its UTC [start, end) range.
        $today = AdminTime::today();
        $dayStart = AdminTime::startOfDayUtc($today);
        $dayEnd = AdminTime::endOfDayUtc($today);

        $stats = Cache::remember('admin_stats_'.$today->toDateString(), 120, function () use ($dayStart, $dayEnd) {
            $totalUsers = User::query()->excludeAdmins()->count();

            $scansToday = Scan::query()
                ->where('created_at', '>=', $dayStart)
                ->where('created_at', '<', $dayEnd)
                ->count();

            /*
             * Single pass over debit rows for revenue (two separate sums scanned the table twice).
             */
            $revenue = WalletTransaction::query()
                ->where('type', 'debit')
                ->selectRaw('COALESCE(SUM(amount), 0) as total_revenue')
                ->selectRaw(
                    'COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN amount ELSE 0 END), 0) as today_revenue',
                    [$dayStart->format('Y-m-d H:i:s'), $dayEnd->format('Y-m-d H:i:s')]
                )
                ->first();
            $totalRevenue = (float) ($revenue->total_revenue ?? 0);
            $todayRevenue = (float) ($revenue->today_revenue ?? 0);

            $popularGameToday = Scan::query()
                ->where('created_at', '>=', $dayStart)
                ->where('created_at', '<', $dayEnd)
                ->select('game_id', DB::raw('count(*) as scan_count'))
                ->groupBy('game_id')
                ->orderByDesc('scan_count')
                ->first();

            $popularGameName = $popularGameToday
                ? (Game::find($popularGameToday->game_id)?->name ?? 'N/A')
                : 'No scans today';

            return compact('totalUsers', 'scansToday', 'todayRevenue', 'totalRevenue', 'popularGameName');
        });

        return [
            Stat::make('Total Users', number_format($stats['totalUsers']))
                ->description('Registered users')
                ->descriptionIcon('heroicon-m-users')
                ->color('primary'),

            Stat::make('Scans Today', number_format($stats['scansToday']))
                ->description('Scans performed today')
                ->descriptionIcon('heroicon-m-signal')
                ->color('info'),

            Stat::make('Today Revenue', '$' . number_format($stats['todayRevenue'], 2))
                ->description('Revenue from scans today')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),

            Stat::make('Total Revenue', '$' . number_format($stats['totalRevenue'], 2))
                ->description('All-time scan revenue')
                ->descriptionIcon('heroicon-m-chart-bar')
                ->color('warning'),

            Stat::make('Popular Game Today', $stats['popularGameName'])
                ->description('Most played game today')
                ->descriptionIcon('heroicon-m-fire')
                ->color('danger'),
        ];
    }
}
