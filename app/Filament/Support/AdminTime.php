<?php

namespace App\Filament\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Admin-panel time helpers. Timestamps are stored in UTC; the admin shows
 * them, and counts "days", in config('app.display_timezone') (Lebanon).
 *
 * Day bounds come back as UTC instants (a [start, end) range), so queries
 * compare plain `created_at` values and work the same on SQLite and Postgres.
 */
class AdminTime
{
    public static function zone(): string
    {
        return config('app.display_timezone') ?: config('app.timezone');
    }

    /** Current local date in the display timezone (a Lebanon day). */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone())->startOfDay();
    }

    /** UTC instant of local midnight at the start of $date. */
    public static function startOfDayUtc(CarbonInterface|string $date): CarbonImmutable
    {
        return self::localDay($date)->utc();
    }

    /** UTC instant of local midnight at the end of $date (exclusive bound). */
    public static function endOfDayUtc(CarbonInterface|string $date): CarbonImmutable
    {
        return self::localDay($date)->addDay()->utc();
    }

    /** Local calendar date (Y-m-d) of a stored UTC timestamp. */
    public static function localDate(CarbonInterface|string $utc): string
    {
        $instant = $utc instanceof CarbonInterface
            ? CarbonImmutable::instance($utc)
            : CarbonImmutable::parse($utc, 'UTC');

        return $instant->setTimezone(self::zone())->toDateString();
    }

    private static function localDay(CarbonInterface|string $date): CarbonImmutable
    {
        $ymd = $date instanceof CarbonInterface ? $date->format('Y-m-d') : substr((string) $date, 0, 10);

        return CarbonImmutable::createFromFormat('!Y-m-d', $ymd, self::zone());
    }
}
