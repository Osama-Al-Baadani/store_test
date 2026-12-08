<?php

namespace App\Filament\Pages;

use App\Models\Order;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class QcBoard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass-circle';
    protected static \UnitEnum|string|null $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel = 'لوحة مراجعة الجودة';
    protected static ?string $title = 'لوحة مراجعة الجودة';
    protected static ?int $navigationSort = 3;
    protected string $view = 'filament.pages.qc-board';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:QcBoard') ?? false;
    }

    /** Orders ready for QC — either unclaimed or already claimed by me. */
    public function getOrders(): Collection
    {
        return Order::where('delivery_status', 'qc_review')
            ->where(fn ($q) => $q->whereNull('qc_user_id')->orWhere('qc_user_id', auth()->id()))
            ->orderBy('created_at')
            ->get();
    }

    public function claim(int $orderId): void
    {
        $order = Order::where('id', $orderId)->where('delivery_status', 'qc_review')->first();

        if (! $order) {
            Notification::make()->title('هذا الطلب غير متاح للمراجعة حالياً')->warning()->send();
            return;
        }

        if ($order->qc_user_id && $order->qc_user_id !== auth()->id()) {
            Notification::make()->title('هذا الطلب مُسند لموظف آخر')->warning()->send();
            return;
        }

        $order->update(['qc_user_id' => auth()->id()]);
        $this->redirect(QcOrderReview::getUrl(['record' => $order->id]));
    }
}
