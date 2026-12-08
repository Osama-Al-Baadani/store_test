<?php

namespace App\Filament\Imports;

use App\Models\Category;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;

/**
 * نفس فكرة ProductUpdateImporter بالضبط — بس للتصنيفات. يطابق بـ"slug"
 * (مو الاسم، لأنه ممكن يتكرر تحت آباء مختلفين)، ويحدّث فقط الأعمدة
 * الموجودة فعلياً بالملف (خلية فاضية = "خلّه كما هو"، مو "امسحه").
 * الهدف الأساسي: تعبئة الاسم الإنجليزي لعدد كبير من التصنيفات دفعة
 * وحدة بدل فتح كل تصنيف لحاله.
 */
class CategoryUpdateImporter extends Importer
{
    protected static ?string $model = Category::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('slug')
                ->label('المعرّف (slug)')
                ->requiredMapping()
                ->rules(['required', 'string']),

            ImportColumn::make('name')
                ->label('الاسم')
                ->rules(['nullable', 'string'])
                ->ignoreBlankState(),

            ImportColumn::make('name_en')
                ->label('الاسم (إنجليزي)')
                ->rules(['nullable', 'string'])
                ->ignoreBlankState(),

            ImportColumn::make('description')
                ->label('الوصف')
                ->ignoreBlankState(),

            ImportColumn::make('is_active')
                ->label('مفعّل')
                ->boolean()
                ->ignoreBlankState(),
        ];
    }

    /**
     * slug لازم يكون موجود مسبقاً — هذا المستورد يحدّث فقط، ما ينشئ
     * تصنيف جديد. صف بـslug غير موجود يفشل مع سبب واضح، نفس أسلوب SKU
     * بالمنتجات.
     */
    public function resolveRecord(): Category
    {
        $slug = trim((string) ($this->data['slug'] ?? ''));

        $category = Category::where('slug', $slug)->first();

        if (! $category) {
            throw new RowImportFailedException("المعرّف غير موجود: \"{$slug}\" — لا يوجد تصنيف بهذا الـslug، لم يتم إنشاء تصنيف جديد.");
        }

        return $category;
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'اكتمل تحديث التصنيفات — تم تحديث ' . Number::format($import->successful_rows) . ' تصنيف.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' تعذّر تحديث ' . Number::format($failedRowsCount) . ' صف — نزّل ملف الصفوف الفاشلة لمعرفة السبب (غالباً slug غير موجود).';
        }

        return $body;
    }
}
