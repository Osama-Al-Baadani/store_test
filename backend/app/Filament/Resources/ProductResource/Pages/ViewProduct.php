<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Widgets\ProductSalesStat;
use Filament\Resources\Pages\ViewRecord;

/**
 * Read-only counterpart to EditProduct — exists for roles that can see a
 * product's data (e.g. a warehouse/stock checker scanning a barcode) but
 * have no Update:Product permission. Reuses ProductResource::form() like
 * EditProduct does, just rendered disabled with no save action, so it
 * needs the same virtual-field fill as EditProduct (selected_attributes,
 * max_qty_per_customer aren't real columns).
 */
class ViewProduct extends ViewRecord
{
    protected static string $resource = ProductResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['selected_attributes'] = ProductResource::attributesToRepeaterState($this->record);
        $data['max_qty_per_customer'] = $this->record->qtyLimit?->max_qty;
        return $data;
    }

    protected function getHeaderWidgets(): array
    {
        return [ProductSalesStat::class];
    }
}
