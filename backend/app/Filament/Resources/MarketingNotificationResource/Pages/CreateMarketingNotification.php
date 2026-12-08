<?php

namespace App\Filament\Resources\MarketingNotificationResource\Pages;

use App\Filament\Resources\MarketingNotificationResource;
use App\Jobs\SendMarketingNotificationJob;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateMarketingNotification extends CreateRecord
{
    protected static string $resource = MarketingNotificationResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();
        return $data;
    }

    protected function afterCreate(): void
    {
        SendMarketingNotificationJob::dispatch($this->record->id);

        Notification::make()
            ->title('جاري إرسال الإشعار')
            ->body('بيوصل للعملاء خلال دقائق — تقدر تشوف عدد المستلمين بالقائمة بعد ما يخلص.')
            ->success()
            ->send();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
