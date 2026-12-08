<?php

namespace Tests\Feature;

use App\Services\WhatsAppService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * sendOrderConfirmation() (2026-11-28): رسالة "تم استلام طلبك" اللي تُرسل
 * فور إنشاء/تأكيد الطلب — رسالة تبدأها الشركة (مو رد على شي العميل بعثه
 * بواتساب)، فلازم تستخدم مسار القالب المعتمد مثل sendCartReminder، لا
 * sendText() الحر.
 */
class WhatsAppServiceTest extends TestCase
{
    public function test_falls_back_to_logging_when_credentials_are_not_configured(): void
    {
        config(['services.whatsapp.token' => null, 'services.whatsapp.phone_number_id' => null]);
        Http::fake(); // أي استدعاء شبكة هنا = فشل الاختبار

        $result = app(WhatsAppService::class)->sendOrderConfirmation('0500000001', 'عميل أ', 123);

        $this->assertTrue($result);
        Http::assertNothingSent();
    }

    public function test_sends_the_order_confirmation_template_with_name_and_order_number(): void
    {
        config([
            'services.whatsapp.token' => 'test-token',
            'services.whatsapp.phone_number_id' => '1234567890',
            'services.whatsapp.order_confirmation_template' => 'order_confirmation',
            'services.whatsapp.language' => 'ar',
        ]);
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);

        $result = app(WhatsAppService::class)->sendOrderConfirmation('0500000001', 'عميل أ', 123);

        $this->assertTrue($result);
        Http::assertSent(function (ClientRequest $request) {
            $body = $request->data();
            return $request->url() === 'https://graph.facebook.com/v20.0/1234567890/messages'
                && $body['to'] === '966500000001'
                && $body['type'] === 'template'
                && $body['template']['name'] === 'order_confirmation'
                && $body['template']['components'][0]['parameters'][0]['text'] === 'عميل أ'
                && $body['template']['components'][0]['parameters'][1]['text'] === '123';
        });
    }
}
