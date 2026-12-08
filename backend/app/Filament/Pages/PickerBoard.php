<?php

namespace App\Filament\Pages;

use App\Models\Order;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class PickerBoard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static \UnitEnum|string|null $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel = 'لوحة التجهيز';
    protected static ?string $title = 'لوحة التجهيز';
    protected static ?int $navigationSort = 2;
    protected string $view = 'filament.pages.picker-board';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:PickerBoard') ?? false;
    }

    /** Orders ready to be picked — either unclaimed or already claimed by me. */
    public function getOrders(): Collection
    {
        return Order::where('delivery_status', 'picking')
            ->where(fn ($q) => $q->whereNull('picker_user_id')->orWhere('picker_user_id', auth()->id()))
            ->orderBy('created_at')
            ->get();
    }

    public function claim(int $orderId): void
    {
        $order = Order::where('id', $orderId)->where('delivery_status', 'picking')->first();

        if (! $order) {
            Notification::make()->title('هذا الطلب غير متاح للتجهيز حالياً')->warning()->send();
            return;
        }

        if ($order->picker_user_id && $order->picker_user_id !== auth()->id()) {
            Notification::make()->title('هذا الطلب مُسند لموظف آخر')->warning()->send();
            return;
        }

        $order->update(['picker_user_id' => auth()->id()]);
        $this->redirect(PickOrderItems::getUrl(['record' => $order->id]));
    }
}
