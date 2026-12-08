<?php

namespace App\Filament\Resources\BrandSettingResource\Pages;

use App\Filament\Resources\BrandSettingResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBrandSetting extends CreateRecord
{
    protected static string $resource = BrandSettingResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return BrandSettingResource::denormalizeFromBrand($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
