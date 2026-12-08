<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * cart:remind-abandoned (2026-11-28): القناة الأساسية push، لكن عميل بدون
 * توكن FCM مسجّل كان يُتجاهل كلياً قبل هذا التعديل — الآن يتحوّل لتذكير
 * واتساب (sendCartReminder، موجودة من قبل لكن ما كانت تُستدعى من أي مكان).
 */
class SendAbandonedCartRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_falls_back_to_whatsapp_when_no_fcm_token_is_registered(): void
    {
        $cart = AbandonedCart::create([
            'name' => 'عميل أ', 'phone' => '0500000009',
            'cart_items' => [], 'total' => 150,
        ]);
        $cart->timestamps = false;
        $cart->forceFill(['updated_at' => now()->subHours(2)])->save();

        Http::fake(); // بدون توكنات واتساب مضبوطة = سقوط لـLog فقط، أي استدعاء شبكة = فشل

        $this->artisan('cart:remind-abandoned')->assertSuccessful();

        $this->assertNotNull($cart->refresh()->reminded_at);
        Http::assertNothingSent();
    }

    public function test_sends_push_instead_of_whatsapp_when_an_fcm_token_exists(): void
    {
        $cart = AbandonedCart::create([
            'name' => 'عميل ب', 'phone' => '0500000010',
            'cart_items' => [], 'total' => 150,
        ]);
        $cart->timestamps = false;
        $cart->forceFill(['updated_at' => now()->subHours(2)])->save();

        DB::table('customer_fcm_tokens')->insert([
            'phone' => '0500000010', 'fcm_token' => 'token-abc',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        config(['services.whatsapp.token' => 'test-token', 'services.whatsapp.phone_number_id' => '123']);
        Http::fake(); // لو حاول يرسل واتساب هنا بدل push، الاستدعاء هذا يفشل الاختبار

        $this->artisan('cart:remind-abandoned')->assertSuccessful();

        $this->assertNotNull($cart->refresh()->reminded_at);
        Http::assertNothingSent();
    }
}
