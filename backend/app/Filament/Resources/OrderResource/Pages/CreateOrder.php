<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\OrderResource;
use App\Models\AbandonedCart;
use App\Models\Order;
use App\Models\Product;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    // The repeater's product-search column needs real room — default
    // content width left it squeezed. $maxWidth (HasMaxWidth) only applies
    // to SimplePage (login/auth-style pages); resource pages render via
    // BasePage's $maxContentWidth instead — the earlier fix set the wrong
    // property and silently did nothing.
    protected Width|string|null $maxContentWidth = Width::Full;

    /**
     * Set in fillForm() below — a one-time handoff from AbandonedCartResource's
     * "تحويل إلى طلب". Must be public: Livewire only persists public
     * property state across the separate request cycles between mount()
     * (where this gets set) and the later create() call — a protected
     * property silently resets to null in between and the order would
     * always get tagged 'whatsapp' instead.
     */
    public ?int $abandonedCartId = null;

    /**
     * A table action elsewhere (AbandonedCartResource::redirectToOrderCreationFor)
     * can stash a prefill payload in the session before redirecting here —
     * pulled (and cleared) the moment this page loads, so revisiting /create
     * normally afterward starts blank again like always.
     */
    protected function fillForm(): void
    {
        $this->callHook('beforeFill');

        $prefill = session()->pull('order_create_prefill');
        $this->abandonedCartId = $prefill['abandoned_cart_id'] ?? null;
        $this->form->fill($prefill['data'] ?? null);

        $this->callHook('afterFill');
    }

    /**
     * See OrderResource::buildItemsAndTotals() for the item/total math
     * (shared with EditOrder). This just layers on the create-only fields.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = OrderResource::buildItemsAndTotals($data);
        $data = OrderResource::applyStaffNote($data, null);

        // Distinguishable from a real WhatsApp-placed manual order (per
        // the user's explicit ask — this should visibly show it came from
        // an abandoned cart), while behaving exactly the same otherwise:
        // staff already has the customer's intent confirmed either way.
        $data['source']          = $this->abandonedCartId ? 'abandoned_cart' : 'whatsapp';
        $data['access_key']      = Str::random(40);
        // Staff already confirmed everything with the customer before
        // typing it in — immediately eligible for "بدء التجهيز", same as a
        // freshly confirmed real order.
        $data['delivery_status'] = 'confirmed';
        $data['status']          = $data['payment_method'] === 'cod' ? 'cod' : 'paid';

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->abandonedCartId) {
            AbandonedCart::whereKey($this->abandonedCartId)->delete();
        }
    }

    /**
     * Wraps order creation + stock decrement in one transaction, same as
     * OrderController::create()'s COD branch — an ad-hoc item (no real
     * product_id) contributes nothing to decrementStockForItems() and can
     * never cause a shortfall.
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return DB::transaction(function () use ($data) {
                $catalogItems = collect($data['items'])
                    ->filter(fn ($i) => $i['id'] !== null)
                    ->map(fn ($i) => ['id' => $i['id'], 'quantity' => $i['quantity']])
                    ->values()->all();

                if ($catalogItems) {
                    $shortfalls = Product::decrementStockForItems($catalogItems);
                    if ($shortfalls) {
                        throw new InsufficientStockException($shortfalls);
                    }
                }

                return Order::create($data);
            });
        } catch (InsufficientStockException $e) {
            $names = collect($e->shortfalls)->map(fn ($s) => $s['product']->name)->implode('، ');
            Notification::make()
                ->title('الكمية غير كافية')
                ->body("الكمية المتوفرة غير كافية لـ: {$names} — حدّث الكمية وحاول مرة أخرى")
                ->danger()
                ->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
