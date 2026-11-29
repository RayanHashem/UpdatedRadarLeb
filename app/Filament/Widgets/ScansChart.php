<?php

namespace App\Filament\Widgets;

use App\Filament\Support\AdminTime;
use App\Models\Scan;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Cache;

class ScansChart extends ChartWidget
{
    protected static ?string $heading = 'Scans per Day (Last 7 Days)';

    protected static ?int $sort = 3;

    protected int | string | array $columnSpan = 'full';

    protected function getData(): array
    {
        // Last 7 Lebanon days, today included. Scans are fetched by their UTC
        // range and bucketed in PHP by local date, so this works the same on
        // SQLite and Postgres (weekly volumes are small).
        $today = AdminTime::today();
        $firstDay = $today->subDays(6);

        $counts = Cache::remember('admin_scans_chart_'.$today->toDateString(), 120, function () use ($firstDay, $today) {
            return Scan::query()
                ->where('created_at', '>=', AdminTime::startOfDayUtc($firstDay))
                ->where('created_at', '<', AdminTime::endOfDayUtc($today))
                ->toBase()
                ->pluck('created_at')
                ->countBy(fn ($createdAt) => AdminTime::localDate((string) $createdAt))
                ->all();
        });

        $labels = [];
        $values = [];

        for ($day = $firstDay; $day->lte($today); $day = $day->addDay()) {
            $labels[] = $day->format('M d');
            $values[] = $counts[$day->toDateString()] ?? 0;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Scans',
                    'data' => $values,
                    'backgroundColor' => 'rgba(99, 102, 241, 0.5)',
                    'borderColor' => 'rgb(99, 102, 241)',
                    'borderWidth' => 2,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
