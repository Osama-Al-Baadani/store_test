<?php

namespace App\Filament\Resources\PhoneOtpResource\Pages;

use App\Filament\Resources\PhoneOtpResource;
use Filament\Resources\Pages\ListRecords;

class ListPhoneOtps extends ListRecords
{
    protected static string $resource = PhoneOtpResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
