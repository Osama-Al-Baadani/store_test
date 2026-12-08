<?php

namespace App\Filament\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Spatie\Activitylog\Models\Activity;

// Shared across every resource that logs activity (Product, Order, Category,
// Brand, Tag, Banner, HomeSection) — the relationship name ('activities') and
// display shape are identical everywhere, so one class does for all of them
// rather than a near-duplicate per resource.
class ActivityLogRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'السجل';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-clock';

    // Rode along with whatever resource it's attached to (Order, Product,
    // etc.) with no authorization of its own — anyone who could view a
    // record could see its full change history too, found while testing
    // the new narrow driver/product-checker roles. Gated on the same
    // ViewAny:Activity permission the standalone Activity resource already
    // uses, so "can this role see change logs" is one answer everywhere
    // instead of accidentally riding along with View on any resource.
    public static function canViewForRecord(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('ViewAny:Activity') ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('description')
            ->columns([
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
                            $lines[] = self::fieldLabel($field) . ': '
                                . self::displayValue($oldValue) . ' ← ' . self::displayValue($newValue);
                        }

                        return implode("\n", $lines);
                    })
                    ->wrap()
                    ->html()
                    ->formatStateUsing(fn (string $state) => nl2br(e($state))),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('التاريخ')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }

    private static function fieldLabel(string $field): string
    {
        // Falls back to the raw column name for anything not in this map —
        // covers the fields customers/staff actually care to see named in
        // Arabic; the rest are self-explanatory enough as-is.
        return [
            'name' => 'الاسم',
            'name_en' => 'الاسم بالإنجليزية',
            'regular_price' => 'السعر الأساسي',
            'sale_price' => 'سعر العرض',
            'stock_status' => 'حالة المخزون',
            'stock_quantity' => 'الكمية',
            'is_active' => 'مفعّل',
            'is_featured' => 'مميز',
            'status' => 'الحالة',
            'delivery_status' => 'حالة التوصيل',
            'total' => 'الإجمالي',
            'sort_order' => 'الترتيب',
            'description' => 'الوصف',
            'short_description' => 'وصف مختصر',
        ][$field] ?? $field;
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

        return mb_strlen($str) > 60 ? mb_substr($str, 0, 60) . '…' : $str;
    }
}
