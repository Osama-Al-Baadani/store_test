<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BranchResource\Pages;
use App\Models\Branch;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static string|\BackedEnum|null $navigationIcon   = 'heroicon-o-building-storefront';
    protected static \UnitEnum|string|null $navigationGroup  = 'الإعدادات';
    protected static ?string                 $navigationLabel  = 'الفروع';
    protected static ?string                 $modelLabel       = 'فرع';
    protected static ?string                 $pluralModelLabel = 'الفروع';
    protected static ?int                    $navigationSort   = 3;

    public static function form(Schema $form): Schema
    {
        return $form->components([

            Section::make('🏬 بيانات الفرع')->schema([
                Grid::make(2)->schema([
                    TextInput::make('name')
                        ->label('اسم الفرع')
                        ->required()
                        ->maxLength(100)
                        ->placeholder('مثال: فرع اشبيليا'),

                    TextInput::make('city')
                        ->label('المدينة')
                        ->required()
                        ->maxLength(100)
                        ->default('الرياض'),
                ]),

                TextInput::make('address')
                    ->label('العنوان (اختياري)')
                    ->maxLength(255)
                    ->columnSpanFull(),

                Grid::make(2)->schema([
                    TextInput::make('lat')
                        ->label('خط العرض (Latitude)')
                        ->numeric()
                        ->required()
                        ->helperText('احصل عليه من خرائط جوجل بالضغط المطول على موقع الفرع'),

                    TextInput::make('lng')
                        ->label('خط الطول (Longitude)')
                        ->numeric()
                        ->required(),
                ]),

                Toggle::make('is_active')
                    ->label('الفرع مفعّل')
                    ->default(true),
            ]),

            Section::make('🚴 التوصيل القريب من الفرع')->schema([
                Grid::make(3)->schema([
                    TextInput::make('radius_km')
                        ->label('نطاق التوصيل (كم)')
                        ->numeric()
                        ->minValue(0)
                        ->required()
                        ->default(5),

                    TextInput::make('delivery_fee')
                        ->label('رسوم التوصيل (ر.س)')
                        ->numeric()
                        ->minValue(0)
                        ->required()
                        ->default(0),

                    TextInput::make('free_threshold')
                        ->label('حد التوصيل المجاني (ر.س)')
                        ->numeric()
                        ->minValue(0)
                        ->helperText('اتركه فارغاً لتعطيل التوصيل المجاني'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('الفرع')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('city')
                    ->label('المدينة'),
                Tables\Columns\TextColumn::make('radius_km')
                    ->label('نطاق التوصيل')
                    ->suffix(' كم'),
                Tables\Columns\TextColumn::make('delivery_fee')
                    ->label('رسوم التوصيل')
                    ->suffix(' ر.س'),
                Tables\Columns\TextColumn::make('orders_count')
                    ->label('الطلبات')
                    ->counts('orders'),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('مفعّل')
                    ->boolean(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->actions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListBranches::route('/'),
            'create' => Pages\CreateBranch::route('/create'),
            'edit'   => Pages\EditBranch::route('/{record}/edit'),
        ];
    }
}
