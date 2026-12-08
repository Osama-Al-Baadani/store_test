<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityResource\Pages;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Spatie\Activitylog\Models\Activity;

// Read-only by design — a log a staff member could edit isn't a log. This is
// the "who changed what, and when, across the whole system" view; each
// resource's own record also has its own scoped "السجل" tab (see
// ActivityLogRelationManager) for just that one record's history.
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';
    protected static \UnitEnum|string|null $navigationGroup = 'الإعدادات';
    protected static ?string $navigationLabel = 'سجل التغييرات';
    protected static ?string $modelLabel = 'تغيير';
    protected static ?string $pluralModelLabel = 'سجل التغييرات';
    protected static ?int $navigationSort = 99;

    private const LOG_NAME_LABELS = [
        'product' => 'منتج',
        'category' => 'تصنيف',
        'brand' => 'براند',
        'tag' => 'وسم',
        'order' => 'طلب',
        'banner' => 'بنر',
        'home_section' => 'قسم بالرئيسية',
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('log_name')
                    ->label('النوع')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => self::LOG_NAME_LABELS[$state] ?? $state ?? '—'),

                Tables\Columns\TextColumn::make('event')
                    ->label('الإجراء')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'created' => 'إنشاء',
                        'updated' => 'تعديل',
                        'deleted' => 'حذف',
                        default => $state ?? '—',
                    })
                    ->color(fn (?string $state) => match ($state) {
                        'created' => 'success',
                        'deleted' => 'danger',
                        default => 'warning',
                    }),

                Tables\Columns\TextColumn::make('subject')
                    ->label('العنصر')
                    ->state(fn (Activity $record) => self::subjectLabel($record)),

                Tables\Columns\TextColumn::make('causer.name')
                    ->label('بواسطة')
                    ->default('مزامنة ووكومرس تلقائية')
                    ->badge()
                    ->color(fn (?string $state) => $state === null ? 'gray' : 'primary'),

                Tables\Columns\TextColumn::make('changes')
                    ->label('التغييرات')
                    ->state(function (Activity $record): string {
                        $old = Arr::get($record->properties, 'old', []);
                        $new = Arr::get($record->properties, 'attributes', []);

                        if (empty($new)) {
                            return $record->description;
                        }

                        $lines = [];
                        foreach ($new as $field => $newValue) {
                            $oldValue = $old[$field] ?? null;
                            $lines[] = self::displayValue($oldValue) . ' ← ' . self::displayValue($newValue) . " ({$field})";
                        }

                        return implode(' | ', $lines);
                    })
                    ->wrap()
                    ->limit(150),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('التاريخ')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('log_name')
                    ->label('النوع')
                    ->options(self::LOG_NAME_LABELS),

                SelectFilter::make('causer_id')
                    ->label('بواسطة')
                    ->options(fn () => User::pluck('name', 'id')),

                Tables\Filters\Filter::make('created_at')
                    ->schema([
                        \Filament\Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        \Filament\Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    /** Each logged model names itself differently (Order has no `name`,
     * HomeSection uses `title` not `name`, Banner has neither) — this maps
     * each one to something readable instead of guessing per-row. */
    private static function subjectLabel(Activity $record): string
    {
        $subject = $record->subject;
        if ($subject === null) {
            return '(محذوف) #' . $record->subject_id;
        }

        return match ($record->log_name) {
            'order' => 'طلب #' . $subject->id . ' - ' . $subject->customer_name,
            'home_section' => $subject->title ?? '#' . $subject->id,
            'banner' => $subject->title_ar ?? ('بنر #' . $subject->id),
            default => $subject->name ?? '#' . $subject->id,
        };
    }

    private static function displayValue(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'نعم' : 'لا';
        }
        if (is_array($value)) {
            return '(بيانات مركّبة)';
        }
        $str = (string) $value;

        return mb_strlen($str) > 40 ? mb_substr($str, 0, 40) . '…' : $str;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivities::route('/'),
        ];
    }
}
