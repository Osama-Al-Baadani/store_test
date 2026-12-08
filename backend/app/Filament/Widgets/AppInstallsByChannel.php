<?php

namespace App\Filament\Widgets;

use App\Models\AppInstall;
use Filament\Widgets\TableWidget as BaseWidget;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;

class AppInstallsByChannel extends BaseWidget
{
    protected static ?int $sort = 2;
    protected int|string|array $columnSpan = 'full';

    // See StatsOverview — same unguarded-by-default dashboard widget gap.
    public static function canView(): bool
    {
        return auth()->user()?->can('View:Dashboard') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('التثبيتات حسب المنصة والمصدر الإعلاني')
            ->query(
                AppInstall::query()
                    ->selectRaw("
                        ROW_NUMBER() OVER (ORDER BY COUNT(*) DESC) as id,
                        COALESCE(platform, 'غير معروف') as platform,
                        COALESCE(NULLIF(media_source, ''), 'عضوي (Organic)') as media_source,
                        COUNT(*) as total
                    ")
                    ->groupBy('platform', 'media_source')
                    ->orderByDesc('total')
            )
            // Filament appends an implicit `order by app_installs.id` tiebreaker
            // for stable sorting — but this query's `id` is a synthetic
            // ROW_NUMBER() alias, not a real selected/grouped column, so under
            // MySQL's only_full_group_by mode that tiebreaker fails outright
            // (every load of this widget threw ER_WRONG_FIELD_WITH_GROUP, i.e.
            // every dashboard view). Explicit sort above is already stable
            // (platform+media_source pairs are unique per group) — no
            // tiebreaker needed.
            ->defaultKeySort(false)
            ->columns([
                TextColumn::make('platform')
                    ->label('المنصة')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'ios'     => 'iOS',
                        'android' => 'Android',
                        default   => $state,
                    })
                    ->color(fn (?string $state) => match ($state) {
                        'ios'     => 'gray',
                        'android' => 'success',
                        default   => 'gray',
                    }),
                TextColumn::make('media_source')->label('المصدر الإعلاني'),
                TextColumn::make('total')->label('عدد التثبيتات')->sortable(),
            ])
            ->paginated(false);
    }
}
