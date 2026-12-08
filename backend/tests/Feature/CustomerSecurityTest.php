<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_customer_requires_auth(): void
    {
        $response = $this->postJson('/api/customers', [
            'first_name' => 'Test',
            'phone'      => '0500000099',
        ]);

        // قبل الإصلاح: يفشل هذا الاختبار لأن المسار يرجع 201 وينشئ الحساب بدون مصادقة أو OTP!
        // بعد الإصلاح: ينجح الاختبار لأن المسار سيرجع 401 (غير مصرح).
        $response->assertStatus(401);
    }
}
