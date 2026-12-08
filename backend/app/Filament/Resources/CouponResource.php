<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CouponResource\Pages;
use App\Models\Category;
use App\Models\Coupon;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-ticket';
    protected static \UnitEnum|string|null $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel  = 'كوبونات الخصم';
    protected static ?string $modelLabel       = 'كوبون';
    protected static ?string $pluralModelLabel = 'كوبونات الخصم';
    protected static ?int    $navigationSort   = 3;

    public static function form(Schema $form): Schema
    {
        return $form->components([

            Section::make('بيانات الكوبون')->schema([
                TextInput::make('code')
                    ->label('كود الكوبون')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(50)
                    ->placeholder('مثال: SUMMER25')
                    ->helperText('يُحفظ دائماً بأحرف كبيرة')
                    ->dehydrateStateUsing(fn ($state) => Str::upper(trim($state))),

                Textarea::make('description')
                    ->label('وصف داخلي (اختياري)')
                    ->rows(2)
                    ->columnSpanFull(),
            ])->columns(2),

            Section::make('قيمة الخصم')->schema([
                Select::make('type')
                    ->label('نوع الخصم')
                    ->options([
                        'percent' => 'نسبة مئوية %',
                        'fixed'   => 'مبلغ ثابت (ر.س)',
                    ])
                    ->default('percent')
                    ->required()
                    ->live(),

                TextInput::make('amount')
                    ->label(fn ($get) => $get('type') === 'percent' ? 'نسبة الخصم %' : 'مبلغ الخصم (ر.س)')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->maxValue(fn ($get) => $get('type') === 'percent' ? 100 : null),

                Toggle::make('free_shipping')
                    ->label('توصيل مجاني مع هذا الكوبون')
                    ->default(false),
            ])->columns(3),

            Section::make('شروط الطلب')->schema([
                TextInput::make('min_order_value')
                    ->label('الحد الأدنى لقيمة الطلب (ر.س)')
                    ->numeric()
                    ->minValue(0)
                    ->placeholder('بدون حد أدنى'),

                TextInput::make('max_order_value')
                    ->label('الحد الأقصى لقيمة الطلب (ر.س)')
                    ->numeric()
                    ->minValue(0)
                    ->placeholder('بدون حد أقصى'),

                Toggle::make('exclude_sale_items')
                    ->label('استبعاد المنتجات المخفضة أصلاً')
                    ->default(false)
                    ->helperText('لا يُطبَّق الكوبون على منتجات عليها تخفيض بالفعل'),
            ])->columns(3),

            Section::make('حدود الاستخدام')->schema([
                TextInput::make('usage_limit')
                    ->label('الحد الأقصى للاستخدام (لكل العملاء)')
                    ->numeric()
                    ->minValue(1)
                    ->placeholder('بدون حد'),

                TextInput::make('usage_limit_per_customer')
                    ->label('الحد الأقصى لكل عميل')
                    ->numeric()
                    ->minValue(1)
                    ->placeholder('بدون حد'),

                TextInput::make('times_used')
                    ->label('عدد مرات الاستخدام حتى الآن')
                    ->numeric()
                    ->default(0)
                    ->disabled()
                    ->dehydrated()
                    ->visibleOn('edit'),
            ])->columns(3),

            Section::make('تقييد المنتجات/التصنيفات (اختياري)')->schema([
                Select::make('categories')
                    ->relationship('categories', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Category $record) => $record->pathLabel())
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->label('تصنيفات محددة')
                    ->helperText('اتركه فارغاً ليشمل كل التصنيفات — إذا حددت تصنيفات، يشترط وجود منتج من أحدها بالسلة'),

                Select::make('products')
                    ->relationship('products', 'name')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->label('منتجات محددة')
                    ->helperText('اتركه فارغاً ليشمل كل المنتجات — إذا حددت منتجات، يشترط وجود أحدها بالسلة'),
            ])->columns(2),

            Section::make('الجدولة والحالة')->schema([
                DatePicker::make('expires_at')
                    ->label('تاريخ انتهاء الصلاحية')
                    ->native(false)
                    ->placeholder('بدون تاريخ انتهاء'),

                Toggle::make('is_active')
                    ->label('مفعّل')
                    ->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label('الكود')
                    ->searchable()
                    ->weight('bold')
                    ->copyable(),

                Tables\Columns\TextColumn::make('amount')
                    ->label('الخصم')
                    ->formatStateUsing(fn ($record) => $record->type === 'percent'
                        ? "{$record->amount}%"
                        : number_format($record->amount, 2) . ' ر.س')
                    ->badge()
                    ->color('success'),

                Tables\Columns\IconColumn::make('free_shipping')
                    ->label('شحن مجاني')
                    ->boolean(),

                Tables\Columns\TextColumn::make('min_order_value')
                    ->label('الحد الأدنى')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state, 2) . ' ر.س' : '—'),

                Tables\Columns\TextColumn::make('usage')
                    ->label('الاستخدام')
                    ->state(fn ($record) => $record->usage_limit
                        ? "{$record->times_used} / {$record->usage_limit}"
                        : (string) $record->times_used),

                Tables\Columns\TextColumn::make('expires_at')
                    ->label('ينتهي في')
                    ->date('d/m/Y')
                    ->placeholder('بدون انتهاء')
                    ->color(fn ($record) => $record->isExpired() ? 'danger' : null),

                Tables\Columns\IconColumn::make('is_active')->label('مفعّل')->boolean(),
                Tables\Columns\TextColumn::make('updated_at')->label('آخر تعديل')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label('الحالة')->trueLabel('مفعّل')->falseLabel('معطّل'),
            ])
            ->actions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('حذف المحدد'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListCoupons::route('/'),
            'create' => Pages\CreateCoupon::route('/create'),
            'edit'   => Pages\EditCoupon::route('/{record}/edit'),
        ];
    }
}
