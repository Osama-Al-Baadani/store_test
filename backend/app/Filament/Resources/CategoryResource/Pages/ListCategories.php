<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Exports\CategoryExporter;
use App\Filament\Imports\CategoryUpdateImporter;
use App\Filament\Resources\CategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCategories extends ListRecords
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ImportAction::make('updateCategories')
                ->label('تحديث التصنيفات')
                ->color('warning')
                ->icon('heroicon-o-arrow-path')
                ->importer(CategoryUpdateImporter::class)
                ->visible(fn () => auth()->user()?->can('Import:Category') ?? false),
            Actions\ExportAction::make()
                ->label('تصدير')
                ->exporter(CategoryExporter::class)
                ->visible(fn () => auth()->user()?->can('Export:Category') ?? false),
            Actions\CreateAction::make()->label('إضافة تصنيف'),
        ];
    }
}
