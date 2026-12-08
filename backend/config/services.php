<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'paymob' => [
        'api_key'              => env('PAYMOB_API_KEY'),           // legacy 3-step API
        'secret_key'           => env('PAYMOB_SECRET_KEY'),
        'public_key'           => env('PAYMOB_PUBLIC_KEY'),
        'card_integration_id'  => env('PAYMOB_CARD_INTEGRATION_ID', 23389),
        'apple_integration_id' => env('PAYMOB_APPLE_INTEGRATION_ID', 23388),
        'hmac_secret'          => env('PAYMOB_HMAC_SECRET'),
        'currency'             => env('PAYMOB_CURRENCY', 'SAR'),
    ],

    'woocommerce' => [
        'url'            => env('WOOCOMMERCE_URL'),
        'key'            => env('WOOCOMMERCE_KEY'),
        'secret'         => env('WOOCOMMERCE_SECRET'),
        'webhook_secret' => env('WC_WEBHOOK_SECRET'),
    ],

    'app' => [
        'wallet_secret' => env('WALLET_SECRET'),
    ],

    'firebase' => [
        'project_id'      => env('FIREBASE_PROJECT_ID', 'storeseco111'),
        'credential_path' => env('FIREBASE_CREDENTIAL_PATH',
            storage_path('app/firebase-service-account.json')),
    ],

    // Self-hosted, localhost-only (no public port) — product search's
    // typo-tolerance engine. See MeilisearchService.
    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST', 'http://127.0.0.1:7700'),
        'key'  => env('MEILISEARCH_KEY'),
    ],

    'whatsapp' => [
        // Left empty until the Meta WhatsApp Cloud API app is set up —
        // WhatsAppService falls back to logging (not sending) while any of
        // these is unset.
        'token'                     => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id'           => env('WHATSAPP_PHONE_NUMBER_ID'),
        'template_name'             => env('WHATSAPP_CART_TEMPLATE', 'cart_reminder'),
        'substitute_template_name'  => env('WHATSAPP_SUBSTITUTE_TEMPLATE', 'substitute_approval'),
        'order_confirmation_template' => env('WHATSAPP_ORDER_CONFIRMATION_TEMPLATE', 'order_confirmation'),
        'language'                  => env('WHATSAPP_TEMPLATE_LANG', 'ar'),
        // بوت خدمة العملاء الوارد (WhatsAppWebhookController) — app_secret
        // يوثّق توقيع X-Hub-Signature-256 على كل طلب وارد من Meta، verify_token
        // يُستخدم مرة واحدة فقط وقت تسجيل رابط الويبهوك بلوحة تطبيق Meta.
        'app_secret'                => env('WHATSAPP_APP_SECRET'),
        'verify_token'              => env('WHATSAPP_VERIFY_TOKEN'),
    ],

    'snapchat' => [
        // من Snapchat Ads Manager: Events Manager → إعدادات البكسل/التطبيق
        'app_id'       => env('SNAPCHAT_APP_ID'),
        'access_token' => env('SNAPCHAT_ACCESS_TOKEN'),
    ],

    'storefront' => [
        // The customer-facing website — used to build product links in the
        // Google Merchant feed (g:link, image URLs are already absolute).
        // Still the staging subdomain until storeseco.com itself moves to
        // this server; update STOREFRONT_URL the same day that happens, or
        // every feed link keeps pointing at a staging host Google can't
        // usefully send shoppers to.
        'url' => env('STOREFRONT_URL', 'https://staging.storeseco.com'),
    ],

    // App Store / Play review demo login (requested by the store owner,
    // 2026-10-10). Reviewers can't receive an SMS on a Saudi number, and
    // without a working login they can't reach the cart or checkout — a
    // standard rejection reason. When BOTH are set, OTP for exactly this one
    // phone uses this fixed code and sends no SMS; every other number is
    // untouched. Use a dedicated test account, never a real customer's.
    'app_review' => [
        'phone' => env('APP_REVIEW_PHONE'),
        'code'  => env('APP_REVIEW_CODE'),
    ],

    'connectsaudi' => [
        // Left empty until Connect Saudi issues real credentials — SmsService
        // falls back to logging (not sending) while user/sender_id are unset
        // or neither api_key nor password is set.
        'user'      => env('CONNECTSAUDI_USER'),
        'api_key'   => env('CONNECTSAUDI_API_KEY'),
        'password'  => env('CONNECTSAUDI_PASSWORD'),
        'sender_id' => env('CONNECTSAUDI_SENDER_ID'),
    ],

    'openai' => [
        // AiAssistantController's "اسألني" shopping assistant — uses the
        // ChatGPT Pro subscription's monthly API credit, not Claude. Empty
        // until set — the controller returns 503 rather than ever calling
        // the API with no key.
        'key' => env('OPENAI_API_KEY'),
    ],

];
