<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Same action as the list page's row action (OrderResource::
            // applyStatusChange handles both) — staff shouldn't have to go
            // back to the list just to change the status of the order
            // they're already looking at.
            Action::make('changeStatus')
                ->label('تغيير الحالة')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->authorize('Update:Order')
                ->schema([
                    Select::make('delivery_status')
                        ->label('حالة التسليم')
                        ->options(Order::deliveryStatusOptions())
                        ->required(),
                    Textarea::make('note')->label('ملاحظة (اختياري)')->rows(2),
                ])
                ->fillForm(fn (Order $record) => ['delivery_status' => $record->delivery_status])
                ->action(fn (Order $record, array $data) => OrderResource::applyStatusChange($record, $data['delivery_status'], $data['note'] ?? null)),
            Action::make('assignDriver')
                ->label('إسناد مندوب')
                ->icon('heroicon-o-truck')
                ->color('info')
                ->authorize('Update:Order')
                ->schema([
                    Select::make('driver_user_id')
                        ->label('المندوب')
                        ->options(fn () => User::role('الموصل')->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->placeholder('بدون إسناد'),
                ])
                ->fillForm(fn (Order $record) => ['driver_user_id' => $record->driver_user_id])
                ->action(fn (Order $record, array $data) => OrderResource::assignDriver($record, $data['driver_user_id'] ?? null)),
            Action::make('print')
                ->label('طباعة / PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn () => route('orders.print', $this->record->id))
                ->openUrlInNewTab(),
            // تقرير داخلي منفصل عن فاتورة العميل أعلاه — فيه صور المندوب
            // والملاحظات الداخلية وتوقيت التوصيل، ما يصلح يروح للعميل.
            Action::make('deliveryReport')
                ->label('تصدير تقرير التوصيل')
                ->icon('heroicon-o-document-arrow-down')
                ->color('info')
                ->url(fn () => route('orders.delivery-report', $this->record->id))
                ->openUrlInNewTab(),
            // Order::isEditableByStaff() — WhatsApp-sourced orders only,
            // and only before they ship. Uses the real 'update' policy
            // ability (OrderPolicy::update()), not the 'Update:Order'
            // permission string the other actions here check directly.
            Action::make('editOrder')
                ->label('تعديل الطلب')
                ->icon('heroicon-o-pencil-square')
                ->color('primary')
                ->visible(fn (Order $record) => $record->isEditableByStaff() && (auth()->user()?->can('update', $record) ?? false))
                ->url(fn (Order $record) => OrderResource::getUrl('edit', ['record' => $record])),
        ];
    }
}
