<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The public, no-login link a customer taps from WhatsApp to approve/reject
 * a picked substitute. No auth header/cookie is used anywhere here on
 * purpose — that's the entire point of this flow.
 */
class SubstituteApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function pendingItem(): OrderFulfillmentItem
    {
        $original = Product::create(['name' => 'أصلي', 'slug' => 'orig', 'regular_price' => 100, 'is_active' => true]);
        $sub = Product::create(['name' => 'بديل', 'slug' => 'sub', 'regular_price' => 110, 'is_active' => true]);
        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'status' => 'cod',
            'delivery_status' => 'awaiting_customer_approval',
            'payment_method' => 'cod',
            'items' => [['id' => $original->id, 'name' => $original->name, 'quantity' => 1, 'price' => 100]],
        ]);

        return OrderFulfillmentItem::create([
            'order_id' => $order->id,
            'item_index' => 0,
            'product_id' => $original->id,
            'ordered_qty' => 1,
            'status' => 'substituted',
            'substitute_product_id' => $sub->id,
            'substitute_price' => 110,
            'customer_approval_status' => 'pending',
            'approval_token' => Str::random(40),
        ]);
    }

    public function test_guest_can_view_a_valid_pending_token_with_no_auth(): void
    {
        $item = $this->pendingItem();

        $this->get("/substitute-approval/{$item->approval_token}")
            ->assertOk()
            ->assertSee('بديل'); // substitute product name appears
    }

    public function test_bogus_token_is_not_found(): void
    {
        $this->pendingItem();
        $this->get('/substitute-approval/not-a-real-token')->assertNotFound();
    }

    public function test_guest_can_approve_with_no_auth_and_it_is_recorded(): void
    {
        $item = $this->pendingItem();

        $this->post("/substitute-approval/{$item->approval_token}", ['decision' => 'approved'])
            ->assertOk();

        $item->refresh();
        $this->assertSame('approved', $item->customer_approval_status);
        $this->assertSame('customer', $item->approved_by);
        $this->assertNotNull($item->approved_at);
    }

    public function test_customer_approving_via_the_link_adjusts_the_order_total(): void
    {
        $item = $this->pendingItem(); // original price 100, substitute price 110

        $this->post("/substitute-approval/{$item->approval_token}", ['decision' => 'approved'])->assertOk();

        $this->assertEquals(110.0, (float) $item->order->fresh()->total); // 100 + (110-100)
    }

    public function test_customer_rejecting_via_the_link_does_not_touch_the_order_total(): void
    {
        $item = $this->pendingItem();

        $this->post("/substitute-approval/{$item->approval_token}", ['decision' => 'rejected'])->assertOk();

        $this->assertEquals(100.0, (float) $item->order->fresh()->total);
    }

    public function test_a_resolved_token_cannot_be_replayed(): void
    {
        $item = $this->pendingItem();

        $this->post("/substitute-approval/{$item->approval_token}", ['decision' => 'approved'])->assertOk();

        // Second visit or submit on the same token after it's resolved — no re-voting.
        $this->get("/substitute-approval/{$item->approval_token}")->assertNotFound();
        $this->post("/substitute-approval/{$item->approval_token}", ['decision' => 'rejected'])->assertNotFound();

        $this->assertSame('approved', $item->refresh()->customer_approval_status);
    }
}
