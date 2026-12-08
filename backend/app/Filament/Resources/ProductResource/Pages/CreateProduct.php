<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected array $selectedAttributes = [];

    protected ?int $maxQtyPerCustomer = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->selectedAttributes = $data['selected_attributes'] ?? [];
        unset($data['selected_attributes']);

        $this->maxQtyPerCustomer = $data['max_qty_per_customer'] ?? null;
        unset($data['max_qty_per_customer']);

        return $data;
    }

    protected function afterCreate(): void
    {
        ProductResource::syncAttributeValues($this->record, $this->selectedAttributes);
        ProductResource::syncQtyLimit($this->record, $this->maxQtyPerCustomer);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
