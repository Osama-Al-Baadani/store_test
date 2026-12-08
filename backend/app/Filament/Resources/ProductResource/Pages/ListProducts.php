<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Exports\ProductExporter;
use App\Filament\Imports\ProductImporter;
use App\Filament\Imports\ProductUpdateImporter;
use App\Filament\Resources\ProductResource;
use App\Models\Product;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('scanBarcode')
                ->label('مسح الباركود')
                ->icon('heroicon-o-camera')
                ->color('gray')
                ->modalHeading('امسح باركود المنتج')
                ->modalContent(fn () => view('filament.barcode-scanner-modal'))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('إغلاق'),
            Actions\ImportAction::make()
                ->label('استيراد')
                ->importer(ProductImporter::class)
                ->visible(fn () => auth()->user()?->can('Import:Product') ?? false),
            Actions\ImportAction::make('updateProducts')
                ->label('تحديث المنتجات')
                ->color('warning')
                ->icon('heroicon-o-arrow-path')
                ->importer(ProductUpdateImporter::class)
                ->visible(fn () => auth()->user()?->can('Import:Product') ?? false),
            Actions\ExportAction::make()
                ->label('تصدير')
                ->exporter(ProductExporter::class)
                ->visible(fn () => auth()->user()?->can('Export:Product') ?? false),
            Actions\CreateAction::make()->label('إضافة منتج'),
        ];
    }

    /** Called from the barcode scanner modal's JS once a code is decoded. */
    public function searchByBarcode(string $code): void
    {
        $code = trim($code);

        $product = Product::findByAnyCode($code);

        if (! $product) {
            Notification::make()
                ->title("ما لقيت منتج بهذا الباركود: {$code}")
                ->warning()
                ->send();
            return;
        }

        // A role that can only view products (e.g. a stock/warehouse
        // checker scanning barcodes, no Update:Product) would otherwise
        // get redirected into an edit form Filament then blocks them from
        // — land on the read-only view page instead. Staff who can
        // actually edit keep the existing scan-to-edit shortcut.
        $url = auth()->user()?->can('Update:Product')
            ? ProductResource::getUrl('edit', ['record' => $product])
            : ProductResource::getUrl('view', ['record' => $product]);
        $this->redirect($url);
    }
}
