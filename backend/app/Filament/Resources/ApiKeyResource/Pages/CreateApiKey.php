<?php

namespace App\Filament\Resources\ApiKeyResource\Pages;

use App\Filament\Resources\ApiKeyResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateApiKey extends CreateRecord
{
    protected static string $resource = ApiKeyResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterCreate(): void
    {
        Notification::make()
            ->title('تم إنشاء المفتاح — انسخ السر الآن، لن يظهر مرة أخرى!')
            ->body("Key: {$this->record->key}\nSecret: {$this->record->plainSecret}")
            ->warning()
            ->persistent()
            ->send();
    }
}
