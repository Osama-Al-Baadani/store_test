<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ApiKeyResource\Pages;
use App\Models\ApiKey;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class ApiKeyResource extends Resource
{
    protected static ?string $model = ApiKey::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';
    protected static \UnitEnum|string|null $navigationGroup = 'الإعدادات';
    protected static ?string $navigationLabel = 'مفاتيح الربط (API)';
    protected static ?string $modelLabel = 'مفتاح ربط';
    protected static ?string $pluralModelLabel = 'مفاتيح الربط';
    protected static ?int $navigationSort = 2;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make('بيانات المفتاح')->schema([
                TextInput::make('label')
                    ->label('التسمية')
                    ->placeholder('مثال: تطبيق الجوال - Production')
                    ->required()
                    ->maxLength(150),

                Toggle::make('is_active')
                    ->label('مفعّل')
                    ->default(true)
                    ->helperText('تعطيله يمنع أي طلب API يستخدم هذا المفتاح فوراً'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('label')->label('التسمية')->searchable(),
                Tables\Columns\TextColumn::make('key')
                    ->label('المفتاح (Key)')
                    ->copyable()
                    ->copyMessage('تم نسخ المفتاح')
                    ->fontFamily('mono'),
                Tables\Columns\TextColumn::make('last_used_at')
                    ->label('آخر استخدام')
                    ->formatStateUsing(fn ($state) => $state ? $state->format('d/m/Y H:i') : 'لم يُستخدم بعد'),
                Tables\Columns\IconColumn::make('is_active')->label('مفعّل')->boolean(),
                Tables\Columns\TextColumn::make('created_at')->label('تاريخ الإنشاء')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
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
            'index' => Pages\ListApiKeys::route('/'),
            'create' => Pages\CreateApiKey::route('/create'),
            'edit' => Pages\EditApiKey::route('/{record}/edit'),
        ];
    }
}
