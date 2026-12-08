<?php

namespace App\Http\Controllers;

use App\Models\OrderFulfillmentItem;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public, no-login page a customer reaches from a WhatsApp link to approve
 * or reject a picked substitute. Re-checking customer_approval_status=pending
 * on both show() and respond() is what blocks replay — once a token is
 * resolved, a second visit or submit 404s instead of re-recording a decision.
 */
class SubstituteApprovalController extends Controller
{
    public function show(string $token): View
    {
        $item = OrderFulfillmentItem::where('approval_token', $token)
            ->where('customer_approval_status', 'pending')
            ->firstOrFail();

        return view('substitute-approval', ['item' => $item, 'order' => $item->order, 'done' => false]);
    }

    public function respond(Request $request, string $token): View
    {
        $request->validate(['decision' => 'required|in:approved,rejected']);

        $item = OrderFulfillmentItem::where('approval_token', $token)
            ->where('customer_approval_status', 'pending')
            ->firstOrFail();

        $decision = $request->string('decision')->toString();

        $item->update([
            'customer_approval_status' => $decision,
            'approved_at' => now(),
            'approved_by' => 'customer',
        ]);

        if ($decision === 'approved') {
            $item->applyApprovedSubstituteToOrder();
        }

        return view('substitute-approval', ['item' => $item, 'order' => $item->order, 'done' => true]);
    }
}
