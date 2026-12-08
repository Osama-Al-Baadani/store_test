<?php

namespace App\Filament\Resources\AttributeResource\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class ValuesRelationManager extends RelationManager
{
    protected static string $relationship = 'values';

    protected static ?string $title = 'القيم';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('value')
                ->label('القيمة')
                ->placeholder('مثال: أحمر، L')
                ->required()
                ->maxLength(100),

            TextInput::make('slug')
                ->label('الرابط (Slug)')
                ->maxLength(100)
                ->helperText('اتركه فارغاً ليُنشأ تلقائياً'),

            ColorPicker::make('color_hex')
                ->label('اللون')
                ->visible(fn () => $this->getOwnerRecord()->type === 'color'),

            TextInput::make('sort_order')
                ->label('الترتيب')
                ->numeric()
                ->default(0),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('value')
            ->columns([
                Tables\Columns\TextColumn::make('value')->label('القيمة'),
                Tables\Columns\ColorColumn::make('color_hex')->label('اللون'),
                Tables\Columns\TextColumn::make('sort_order')->label('الترتيب')->sortable(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->headerActions([
                CreateAction::make()->label('إضافة قيمة'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('حذف المحدد'),
                ]),
            ]);
    }
}
