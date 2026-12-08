<?php

namespace App\Filament\Resources\MarketingNotificationResource\Pages;

use App\Filament\Resources\MarketingNotificationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMarketingNotifications extends ListRecords
{
    protected static string $resource = MarketingNotificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('إرسال إشعار جديد'),
        ];
    }
}
