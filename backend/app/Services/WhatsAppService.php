<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    /**
     * Sends a cart-reminder template message via Meta's WhatsApp Cloud API
     * once the app is configured (WHATSAPP_ACCESS_TOKEN / WHATSAPP_PHONE_NUMBER_ID
     * in .env). Until those arrive, falls back to just logging so the
     * abandoned-cart flow keeps working end-to-end for testing.
     *
     * The template must already be approved in Meta Business Manager with
     * two body variables ({{1}} = customer name, {{2}} = cart total) and a
     * static URL button pointing at the app's cart deep link.
     */
    public function sendCartReminder(string $phone, string $name, float $total): bool
    {
        $token         = config('services.whatsapp.token');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $template      = config('services.whatsapp.template_name');
        $language      = config('services.whatsapp.language');

        if (!$token || !$phoneNumberId) {
            Log::info('[WhatsApp] (stub — Cloud API credentials not configured yet)', [
                'phone' => $phone,
                'name'  => $name,
                'total' => $total,
            ]);
            return true;
        }

        try {
            $res = Http::withToken($token)
                ->timeout(10)
                ->post("https://graph.facebook.com/v20.0/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to'                => $this->toInternationalFormat($phone),
                    'type'              => 'template',
                    'template'          => [
                        'name'     => $template,
                        'language' => ['code' => $language],
                        'components' => [
                            [
                                'type'       => 'body',
                                'parameters' => [
                                    ['type' => 'text', 'text' => $name ?: 'عميلنا العزيز'],
                                    ['type' => 'text', 'text' => number_format($total, 2)],
                                ],
                            ],
                        ],
                    ],
                ]);

            if (!$res->successful()) {
                Log::warning('[WhatsApp] Cloud API send failed', [
                    'phone'    => $phone,
                    'response' => $res->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('[WhatsApp] Cloud API request exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Asks the customer to approve/reject a picked substitute, via a link to
     * a public (no-login) approval page. Needs its own approved Meta
     * template (e.g. "substitute_approval", two body variables: original
     * item name, substitute item name; one dynamic URL button carrying the
     * approval token as its suffix) — until that template is approved and
     * WHATSAPP_SUBSTITUTE_TEMPLATE/credentials are configured, this falls
     * back to logging like sendCartReminder() does, so the picking → QC
     * flow stays fully testable without it.
     */
    public function sendSubstituteApproval(string $phone, string $originalName, string $substituteName, string $approvalUrl): bool
    {
        $token         = config('services.whatsapp.token');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $template      = config('services.whatsapp.substitute_template_name');
        $language      = config('services.whatsapp.language');

        if (!$token || !$phoneNumberId) {
            Log::info('[WhatsApp] (stub — Cloud API credentials not configured yet) substitute approval', [
                'phone'       => $phone,
                'original'    => $originalName,
                'substitute'  => $substituteName,
                'approvalUrl' => $approvalUrl,
            ]);
            return true;
        }

        try {
            $res = Http::withToken($token)
                ->timeout(10)
                ->post("https://graph.facebook.com/v20.0/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to'                => $this->toInternationalFormat($phone),
                    'type'              => 'template',
                    'template'          => [
                        'name'     => $template,
                        'language' => ['code' => $language],
                        'components' => [
                            [
                                'type'       => 'body',
                                'parameters' => [
                                    ['type' => 'text', 'text' => $originalName],
                                    ['type' => 'text', 'text' => $substituteName],
                                ],
                            ],
                            [
                                'type'       => 'button',
                                'sub_type'   => 'url',
                                'index'      => 0,
                                'parameters' => [
                                    ['type' => 'text', 'text' => basename($approvalUrl)],
                                ],
                            ],
                        ],
                    ],
                ]);

            if (!$res->successful()) {
                Log::warning('[WhatsApp] substitute approval send failed', [
                    'phone'    => $phone,
                    'response' => $res->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('[WhatsApp] substitute approval request exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Sent the moment an order is placed (COD) or paid (card) — this is a
     * business-initiated message, not a reply to anything the customer sent
     * on WhatsApp, so it can't use sendText()'s free-form path: Meta only
     * allows free-form replies inside the 24h window after the customer's
     * own last message, and a customer who ordered through the app/website
     * may never have messaged WhatsApp at all. Needs its own approved Meta
     * template (e.g. "order_confirmation", two body variables: customer
     * name, order number) — until that template is approved and
     * WHATSAPP_ORDER_CONFIRMATION_TEMPLATE/credentials are configured, this
     * falls back to logging like sendCartReminder() does.
     */
    public function sendOrderConfirmation(string $phone, string $customerName, int $orderNumber): bool
    {
        $token         = config('services.whatsapp.token');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $template      = config('services.whatsapp.order_confirmation_template');
        $language      = config('services.whatsapp.language');

        if (!$token || !$phoneNumberId) {
            Log::info('[WhatsApp] (stub — Cloud API credentials not configured yet) order confirmation', [
                'phone'       => $phone,
                'name'        => $customerName,
                'orderNumber' => $orderNumber,
            ]);
            return true;
        }

        try {
            $res = Http::withToken($token)
                ->timeout(10)
                ->post("https://graph.facebook.com/v20.0/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to'                => $this->toInternationalFormat($phone),
                    'type'              => 'template',
                    'template'          => [
                        'name'     => $template,
                        'language' => ['code' => $language],
                        'components' => [
                            [
                                'type'       => 'body',
                                'parameters' => [
                                    ['type' => 'text', 'text' => $customerName ?: 'عميلنا العزيز'],
                                    ['type' => 'text', 'text' => (string) $orderNumber],
                                ],
                            ],
                        ],
                    ],
                ]);

            if (!$res->successful()) {
                Log::warning('[WhatsApp] order confirmation send failed', [
                    'phone'    => $phone,
                    'response' => $res->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('[WhatsApp] order confirmation request exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Sends a free-form text reply (type: text, no template) — only valid
     * within Meta's 24h customer-service window after the customer's own
     * last message, which is exactly the reactive bot/staff-reply use case
     * (WhatsAppWebhookController, WhatsAppSupportBoard). Outside that window
     * Meta rejects it; that's fine here since we only ever call this in
     * direct response to an inbound message. Same credentials-missing
     * fallback as the template methods above, so the webhook/board stay
     * fully testable before Meta credentials exist.
     */
    public function sendText(string $phone, string $body): bool
    {
        $token         = config('services.whatsapp.token');
        $phoneNumberId = config('services.whatsapp.phone_number_id');

        if (!$token || !$phoneNumberId) {
            Log::info('[WhatsApp] (stub — Cloud API credentials not configured yet) text reply', [
                'phone' => $phone,
                'body'  => $body,
            ]);
            return true;
        }

        try {
            $res = Http::withToken($token)
                ->timeout(10)
                ->post("https://graph.facebook.com/v20.0/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to'                => $this->toInternationalFormat($phone),
                    'type'              => 'text',
                    'text'              => ['body' => $body],
                ]);

            if (!$res->successful()) {
                Log::warning('[WhatsApp] text send failed', [
                    'phone'    => $phone,
                    'response' => $res->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('[WhatsApp] text send request exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Meta's Cloud API expects international format with no '+' and no
     * leading zero (e.g. 966501234567) — our numbers are stored as local
     * (05XXXXXXXX).
     */
    private function toInternationalFormat(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($digits, '00966')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '966' . substr($digits, 1);
        } elseif (!str_starts_with($digits, '966')) {
            $digits = '966' . $digits;
        }
        return $digits;
    }
}
