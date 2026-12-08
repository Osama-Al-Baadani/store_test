<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected array $selectedAttributes = [];

    protected ?int $maxQtyPerCustomer = null;

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()->label('حذف')];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['selected_attributes'] = ProductResource::attributesToRepeaterState($this->record);
        $data['max_qty_per_customer'] = $this->record->qtyLimit?->max_qty;
        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->selectedAttributes = $data['selected_attributes'] ?? [];
        unset($data['selected_attributes']);

        $this->maxQtyPerCustomer = $data['max_qty_per_customer'] ?? null;
        unset($data['max_qty_per_customer']);

        return $data;
    }

    protected function afterSave(): void
    {
        ProductResource::syncAttributeValues($this->record, $this->selectedAttributes);
        ProductResource::syncQtyLimit($this->record, $this->maxQtyPerCustomer);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
