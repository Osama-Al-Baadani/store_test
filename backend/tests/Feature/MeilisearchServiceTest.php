<?php

namespace Tests\Feature;

use App\Services\MeilisearchService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * configureIndex() (2026-11-28): لقينا بحث الباركود الحقيقي يرجّع منتجات
 * بباركود "قريب" من المطلوب — بسبب سماحية الأخطاء الإملائية المفعّلة على
 * sku، وهي صحيحة لاسم المنتج لكن غلط تماماً لرقم تعريف دقيق كالباركود.
 */
class MeilisearchServiceTest extends TestCase
{
    public function test_typo_tolerance_is_disabled_specifically_on_sku(): void
    {
        Http::fake(['*/settings' => Http::response([])]);

        (new MeilisearchService())->configureIndex();

        Http::assertSent(function (ClientRequest $request) {
            $typoTolerance = $request->data()['typoTolerance'] ?? null;
            return $typoTolerance !== null
                && $typoTolerance['enabled'] === true
                && in_array('sku', $typoTolerance['disableOnAttributes'] ?? [], true);
        });
    }
}
