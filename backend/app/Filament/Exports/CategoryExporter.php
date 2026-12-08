<?php

namespace App\Filament\Exports;

use App\Models\Category;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

/**
 * نفس فكرة ProductExporter — يصدّر كل التصنيفات بملف واحد، الموظف يعبّي
 * عمود "الاسم (إنجليزي)" بإكسل، ويرفعه برجوع بـCategoryUpdateImporter.
 * "slug" هو مفتاح المطابقة (ثابت وفريد لكل تصنيف، بعكس الاسم اللي ممكن
 * يتكرر تحت آباء مختلفين) — نفس دور SKU بالمنتجات.
 */
class CategoryExporter extends Exporter
{
    protected static ?string $model = Category::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('slug')->label('المعرّف (لا تعدّله)'),
            ExportColumn::make('path')
                ->label('المسار الكامل (للمرجع فقط)')
                ->state(fn (Category $record) => $record->pathLabel()),
            ExportColumn::make('name')->label('الاسم'),
            ExportColumn::make('name_en')->label('الاسم (إنجليزي)'),
            ExportColumn::make('description')->label('الوصف'),
            ExportColumn::make('is_active')->label('مفعّل'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'اكتمل تصدير التصنيفات — تم تصدير ' . Number::format($export->successful_rows) . ' صف.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' فشل تصدير ' . Number::format($failedRowsCount) . ' صف.';
        }

        return $body;
    }
}
