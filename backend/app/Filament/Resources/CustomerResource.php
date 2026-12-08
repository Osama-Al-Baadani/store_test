<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use App\Models\Customer;
use App\Models\Order;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|\BackedEnum|null $navigationIcon   = 'heroicon-o-user-group';
    protected static \UnitEnum|string|null $navigationGroup  = 'الحسابات والصلاحيات';
    protected static ?string                 $navigationLabel  = 'العملاء';
    protected static ?string                 $modelLabel       = 'عميل';
    protected static ?string                 $pluralModelLabel = 'العملاء';
    protected static ?int                    $navigationSort   = 9;

    // Accounts are created only through phone-OTP verification — nothing
    // to create/edit by hand here.
    public static function form(Schema $form): Schema
    {
        return $form->components([]);
    }

    public static function infolist(Schema $infolist): Schema
    {
        return $infolist->schema([
            Section::make('بيانات العميل')->schema([
                TextEntry::make('first_name')->label('الاسم الأول')->default('—'),
                TextEntry::make('last_name')->label('اسم العائلة')->default('—'),
                TextEntry::make('phone')->label('الجوال'),
                TextEntry::make('email')->label('الإيميل')->default('—'),
                TextEntry::make('wallet_balance')->label('رصيد المحفظة')->money('SAR'),
                TextEntry::make('has_previous_orders')->label('طلب سابقاً؟')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'نعم' : 'لا')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
                TextEntry::make('created_at')->label('تاريخ التسجيل')->dateTime('d/m/Y H:i'),
            ])->columns(2),

            Section::make('العناوين المحفوظة')->schema([
                RepeatableEntry::make('addresses')->label('')->schema([
                    TextEntry::make('label')->label('النوع')
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'home' => 'المنزل', 'work' => 'العمل', 'friend' => 'صديق', default => 'أخرى',
                        }),
                    TextEntry::make('address_text')->label('العنوان'),
                    TextEntry::make('city')->label('المدينة')->default('—'),
                ])->columns(3),
            ])->visible(fn (Customer $record) => $record->addresses->isNotEmpty()),

            Section::make('الطلبات')->schema([
                RepeatableEntry::make('orders')->label('')->schema([
                    TextEntry::make('id')->label('رقم الطلب'),
                    TextEntry::make('total')->label('الإجمالي')->money('SAR'),
                    // Was showing the raw payment status (e.g. "cod" for
                    // every COD order regardless of what actually happened
                    // to it) instead of the real fulfillment progress.
                    TextEntry::make('delivery_status')->label('حالة الطلب')->badge()
                        ->formatStateUsing(fn ($state) => $state ? (Order::deliveryStatusOptions()[$state] ?? $state) : '—')
                        ->color(fn ($state) => match ($state) {
                            'delivered' => 'success', 'cancelled' => 'danger',
                            'shipped', 'preparing', 'confirmed' => 'info',
                            default => 'gray',
                        }),
                    TextEntry::make('created_at')->label('التاريخ')->dateTime('d/m/Y H:i'),
                ])->columns(4),
            ])->visible(fn (Customer $record) => $record->orders->isNotEmpty()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('first_name')
                    ->label('الاسم')
                    ->formatStateUsing(fn ($state, Customer $record) => trim("{$record->first_name} {$record->last_name}") ?: 'بدون اسم')
                    ->searchable(['first_name', 'last_name']),
                Tables\Columns\TextColumn::make('phone')->label('الجوال')->searchable(),
                Tables\Columns\TextColumn::make('email')->label('الإيميل')->default('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('wallet_balance')->label('رصيد المحفظة')->money('SAR')->sortable(),
                Tables\Columns\TextColumn::make('orders_count')->label('عدد الطلبات')->counts('orders'),
                Tables\Columns\IconColumn::make('has_previous_orders')->label('طلب سابقاً؟')->boolean(),
                Tables\Columns\TextColumn::make('created_at')->label('تاريخ التسجيل')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([ViewAction::make()->label('عرض')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'view'  => Pages\ViewCustomer::route('/{record}'),
        ];
    }
}
