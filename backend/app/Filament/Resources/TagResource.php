<?php

namespace App\Filament\Resources;

use App\Filament\RelationManagers\ActivityLogRelationManager;
use App\Filament\Resources\TagResource\Pages;
use App\Models\Tag;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class TagResource extends Resource
{
    protected static ?string $model = Tag::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-hashtag';
    protected static \UnitEnum|string|null $navigationGroup = 'المنتجات';
    protected static ?string $navigationLabel = 'الوسوم';
    protected static ?string $modelLabel = 'وسم';
    protected static ?string $pluralModelLabel = 'الوسوم';
    protected static ?int $navigationSort = 5;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            TextInput::make('name')
                ->label('اسم الوسم')
                ->required()
                ->maxLength(100),

            TextInput::make('name_en')
                ->label('الاسم بالإنجليزية (اختياري)')
                ->maxLength(100)
                ->helperText('يظهر لعملاء الموقع/التطبيق عند اختيار الإنجليزية — يبقى الاسم العربي إذا تُرك فارغاً'),

            TextInput::make('slug')
                ->label('الرابط (Slug)')
                ->maxLength(100)
                ->unique(ignoreRecord: true)
                ->helperText('اتركه فارغاً ليُنشأ تلقائياً من الاسم'),

            TextInput::make('woo_tag_id')
                ->label('معرّف WooCommerce (اختياري)')
                ->numeric()
                ->helperText('اربطه فقط لو نفس الوسم موجود بووكومرس — تحتاجه صفحات العروض حالياً'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('الاسم')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('slug')->label('Slug')->color('gray'),
                Tables\Columns\TextColumn::make('woo_tag_id')->label('معرّف WooCommerce')->default('—'),
                Tables\Columns\TextColumn::make('products_count')->label('عدد المنتجات')->counts('products'),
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
            ActivityLogRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTags::route('/'),
            'create' => Pages\CreateTag::route('/create'),
            'edit' => Pages\EditTag::route('/{record}/edit'),
        ];
    }
}
