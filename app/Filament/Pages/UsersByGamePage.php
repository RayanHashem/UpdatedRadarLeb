<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminTime;
use App\Models\Game;
use App\Models\User;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Abstract base for the "Users who have played game X" admin pages.
 *
 * The five concrete pages (Mobile / Bike & Electronics / SUV / Muscle Car /
 * Super Car) used to be near-identical 60-line copy-pastes. Each one
 * only varies by:
 *   1. The game name to filter on.
 *   2. The navigation label / icon / sort order / title.
 *
 * Subclasses declare those via the `gameName()` method and the static
 * navigation properties. Everything else (column set, query builder, empty
 * state, table actions) is shared here.
 *
 * Each row is ONE PLAYER for the given prize: only non-admin users with at
 * least one scan in this prize are listed. "Scans", "Radar cash spent"
 * (sum of `scans.cost`) and "Last played" (latest scan `created_at`) are
 * aggregated over this prize's scans only, so spending in other prizes
 * never shows up here. "Radar cash balance" is the user's current wallet
 * and "Draw #" is the prize's current draw number. The per-scan history
 * (who played, when) lives on the Scans resource.
 */
abstract class UsersByGamePage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationGroup = 'Users';

    protected static string $view = 'filament.pages.users-by-game';

    /**
     * The exact `games.name` to filter by. Subclasses MUST override.
     *
     * Returning a name that doesn't match a games row makes the table
     * empty (graceful) but the navigation entry still appears — fail
     * loud during dev to catch typos.
     */
    abstract protected function gameName(): string;

    public function table(Table $table): Table
    {
        $game = Game::query()
            ->where('name', $this->gameName())
            ->first(['id', 'draw_number']);

        // Sentinel value (0) means "no game found by that name" — the query
        // returns zero rows rather than every player. Avoids accidentally
        // rendering everyone on a typo in gameName().
        $gameId = $game?->id ?? 0;
        $drawNumber = $game?->draw_number;

        // Every aggregate below is restricted to this prize's scans.
        $forThisGame = fn (Builder $q) => $q->where('scans.game_id', $gameId);

        $query = User::query()
            ->excludeAdmins()
            ->whereHas('scans', $forThisGame)
            ->withCount(['scans as game_scans_count' => $forThisGame])
            ->withSum(['scans as game_radar_cash_spent' => $forThisGame], 'cost')
            ->withMax(['scans as game_last_played_at' => $forThisGame], 'created_at');

        return $table
            ->query($query)
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->visibleFrom('md'),
                Tables\Columns\TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('phone_number')
                    ->label('Phone nb')
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('md'),
                Tables\Columns\TextColumn::make('game_scans_count')
                    ->label('Scans')
                    ->sortable(),
                Tables\Columns\TextColumn::make('game_radar_cash_spent')
                    ->label('Radar cash spent')
                    ->money('usd')
                    ->default(0)
                    ->sortable()
                    ->visibleFrom('lg'),
                Tables\Columns\TextColumn::make('wallet_balance')
                    ->label('Radar cash balance')
                    ->money('usd')
                    ->sortable(),
                Tables\Columns\TextColumn::make('draw_number')
                    ->label('Draw #')
                    ->state(fn () => $drawNumber ?? '')
                    ->visibleFrom('md'),
                Tables\Columns\TextColumn::make('game_last_played_at')
                    ->label('Last played')
                    ->dateTime()
                    ->timezone(AdminTime::zone())
                    ->sortable(),
            ])
            ->filters([])
            ->actions([])
            ->bulkActions([])
            ->defaultSort('game_last_played_at', 'desc')
            ->emptyState(view('filament.tables.empty-state-with-headers', [
                'headings' => ['ID', 'Name', 'Phone nb', 'Scans', 'Radar cash spent', 'Radar cash balance', 'Draw #', 'Last played'],
                'message' => 'No players for this prize yet',
            ]));
    }
}
