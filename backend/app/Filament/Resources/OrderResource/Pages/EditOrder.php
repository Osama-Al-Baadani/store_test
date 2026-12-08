<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    /** Translates the stored `items` JSON shape back into the repeater's row shape, so it shows pre-filled for editing. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['items'] = collect($data['items'] ?? [])->map(fn (array $item) => [
            'product_id' => $item['id'] ?? null,
            'name'       => $item['name'] ?? '',
            'price'      => $item['price'] ?? 0,
            'quantity'   => $item['quantity'] ?? 1,
            'barcode'    => $item['sku'] ?? null,
            'image'      => $item['image'] ?? null,
        ])->values()->all();

        return $data;
    }

    /** See OrderResource::buildItemsAndTotals() — same math CreateOrder uses. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = OrderResource::buildItemsAndTotals($data);

        return OrderResource::applyStaffNote($data, $this->record);
    }

    /**
     * Reconciles stock against the NET per-product quantity change (not
     * line-by-line — the same product can appear on more than one line),
     * then — if the order already has fulfillment progress — wipes it and
     * starts picking over on the updated item list. Both inside one
     * transaction: a stock shortfall for an increased quantity aborts the
     * whole save, never a half-applied edit.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Order $record */
        try {
            return DB::transaction(function () use ($record, $data) {
                $oldQtyByProduct = collect($record->items)
                    ->filter(fn ($i) => $i['id'] !== null)
                    ->groupBy('id')
                    ->map(fn ($g) => $g->sum('quantity'));

                $newQtyByProduct = collect($data['items'])
                    ->filter(fn ($i) => $i['id'] !== null)
                    ->groupBy('id')
                    ->map(fn ($g) => $g->sum('quantity'));

                $allProductIds = $oldQtyByProduct->keys()->merge($newQtyByProduct->keys())->unique();

                $toDecrement = [];
                $toRestock = [];
                foreach ($allProductIds as $productId) {
                    $diff = $newQtyByProduct->get($productId, 0) - $oldQtyByProduct->get($productId, 0);
                    if ($diff > 0) {
                        $toDecrement[] = ['id' => $productId, 'quantity' => $diff];
                    } elseif ($diff < 0) {
                        $toRestock[] = ['id' => $productId, 'quantity' => abs($diff)];
                    }
                }

                if ($toRestock) {
                    Product::restockForItems($toRestock);
                }
                if ($toDecrement) {
                    $shortfalls = Product::decrementStockForItems($toDecrement);
                    if ($shortfalls) {
                        throw new InsufficientStockException($shortfalls);
                    }
                }

                $hadFulfillmentStarted = $record->fulfillmentItems()->exists();

                $record->update($data);

                if ($hadFulfillmentStarted) {
                    $record->fulfillmentItems()->delete();
                    OrderFulfillmentItem::seedForOrder($record);
                    $record->update([
                        'delivery_status' => 'picking',
                        'picker_user_id' => null,
                        'qc_user_id' => null,
                    ]);
                }

                $note = '✏️ تم تعديل الطلب يدوياً — أُعيد حساب السلة والمبلغ'
                    . ($hadFulfillmentStarted ? '، وأي تقدم تجهيز/مراجعة سابق انصفّر وبدأ من جديد' : '');
                $record->update(['admin_notes' => trim(($record->admin_notes ? $record->admin_notes . "\n" : '') . $note)]);

                return $record;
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
