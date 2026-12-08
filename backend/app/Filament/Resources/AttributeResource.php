<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AttributeResource\Pages;
use App\Filament\Resources\AttributeResource\RelationManagers\ValuesRelationManager;
use App\Models\Attribute;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class AttributeResource extends Resource
{
    protected static ?string $model = Attribute::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-swatch';
    protected static \UnitEnum|string|null $navigationGroup = 'المنتجات';
    protected static ?string $navigationLabel = 'السمات';
    protected static ?string $modelLabel = 'سمة';
    protected static ?string $pluralModelLabel = 'السمات';
    protected static ?int $navigationSort = 3;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make('بيانات السمة')->schema([
                TextInput::make('name')
                    ->label('الاسم')
                    ->placeholder('مثال: اللون، المقاس')
                    ->required()
                    ->maxLength(100),

                TextInput::make('slug')
                    ->label('الرابط (Slug)')
                    ->maxLength(100)
                    ->unique(ignoreRecord: true)
                    ->helperText('اتركه فارغاً ليُنشأ تلقائياً من الاسم'),

                Select::make('type')
                    ->label('نوع القيم')
                    ->options([
                        'text' => 'نصي (مثال: مقاس M/L/XL)',
                        'color' => 'ألوان (يعرض دائرة لون لكل قيمة)',
                    ])
                    ->default('text')
                    ->required(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('الاسم')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('slug')->label('Slug')->color('gray'),
                Tables\Columns\TextColumn::make('type')
                    ->label('النوع')
                    ->formatStateUsing(fn ($state) => $state === 'color' ? 'ألوان' : 'نصي')
                    ->badge()
                    ->color(fn ($state) => $state === 'color' ? 'warning' : 'info'),
                Tables\Columns\TextColumn::make('values_count')
                    ->label('عدد القيم')
                    ->counts('values'),
                Tables\Columns\TextColumn::make('updated_at')->label('آخر تعديل')->dateTime('d/m/Y H:i')->sortable(),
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

    public static function getRelations(): array
    {
        return [
            ValuesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAttributes::route('/'),
            'create' => Pages\CreateAttribute::route('/create'),
            'edit' => Pages\EditAttribute::route('/{record}/edit'),
        ];
    }
}
