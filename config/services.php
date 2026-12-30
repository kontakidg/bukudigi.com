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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL').'/auth/google/callback'),
    ],

    'fonnte' => [
        // OTP & notifikasi WhatsApp. false = nomor HP hanya dicatat.
        'enabled' => (bool) env('FONNTE_ENABLED', false),
        'mode' => env('FONNTE_MODE', 'stub'),
        'token' => env('FONNTE_TOKEN'),
        'url' => env('FONNTE_URL', 'https://api.fonnte.com/send'),
    ],

    'facebook' => [
        // App ID untuk OG meta tag fb:app_id (recommended untuk Facebook Insights tracking).
        'app_id' => env('FACEBOOK_APP_ID'),

        // Auto-post ke Facebook Page saat buku di-approve.
        // Isi page_id + page_access_token + app_secret untuk aktifkan.
        'page_id'            => env('FACEBOOK_PAGE_ID'),
        'page_access_token'  => env('FACEBOOK_PAGE_ACCESS_TOKEN'),
        'app_secret'         => env('FACEBOOK_APP_SECRET'),
    ],

    /*
     * AI Article Generator — Anthropic (teks) + KIE Nano Banana (gambar).
     */
    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        // Default Sonnet 4.6 — kualitas prosa Indonesia bagus, biaya moderat.
        // Bisa override: claude-haiku-4-5 (lebih murah) / claude-opus-4-8 (terbaik).
        'model'   => env('ANTHROPIC_MODEL', 'claude-sonnet-4-6'),
    ],

    'kie' => [
        'api_key' => env('KIE_API_KEY'),
        // Default Nano Banana 1 (original) — TERMURAH ~$0.02/gambar.
        // Override via env: google/nano-banana-2 / google/nano-banana-pro.
        'image_model' => env('KIE_IMAGE_MODEL', 'google/nano-banana'),
        'base_url'    => env('KIE_BASE_URL', 'https://api.kie.ai'),
    ],

    /*
     * Payment gateway selector — entah satu gateway aktif.
     * Values: 'stub' (promo gratis), 'paypal', 'midtrans'.
     * Set via env: PAYMENT_GATEWAY=paypal
     */
    'payment_gateway' => env('PAYMENT_GATEWAY', 'stub'),

    // Duitku (QRIS, VA, e-wallet). Aktif di checkout kalau merchant code & API key terisi.
    'duitku' => [
        'merchant_code' => env('DUITKU_MERCHANT_CODE'),
        'api_key' => env('DUITKU_API_KEY'),
        'sandbox' => (bool) env('DUITKU_SANDBOX', true),
        // Sandbox: file buku TIDAK diserahkan (uang tidak asli) kecuali ini true.
        'sandbox_fulfill' => (bool) env('DUITKU_SANDBOX_FULFILL', false),
    ],

    // Mayar (QRIS, VA, e-wallet). Aktif di checkout kalau API key terisi.
    'mayar' => [
        'api_key' => env('MAYAR_API_KEY'),
        'sandbox' => (bool) env('MAYAR_SANDBOX', true),
        // Webhook Token dari dashboard Mayar (Integrasi > API Keys & Token). Kosong = tidak diperiksa.
        'webhook_token' => env('MAYAR_WEBHOOK_TOKEN'),
        // Sandbox: file buku TIDAK diserahkan kecuali ini true.
        'sandbox_fulfill' => (bool) env('MAYAR_SANDBOX_FULFILL', false),
        // false = tombol Mayar disembunyikan dari checkout & keranjang.
        'checkout' => (bool) env('MAYAR_CHECKOUT', true),
    ],

    'paypal' => [
        'mode' => env('PAYPAL_MODE', 'sandbox'),  // 'sandbox' | 'live'
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
        'currency' => env('PAYPAL_CURRENCY', 'USD'),
        // Kurs IDR → USD untuk konversi harga buku (admin update manual periodically).
        // Mis. PAYPAL_USD_TO_IDR=16000 berarti $1 = Rp 16.000.
        'usd_to_idr' => (float) env('PAYPAL_USD_TO_IDR', 16000),
    ],

    'midtrans' => [
        // 'stub' = simulasi tanpa Midtrans (dev). 'live' = beneran call API.
        'mode' => env('MIDTRANS_MODE', 'stub'),
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
        // URL callback — kalau kosong fallback ke APP_URL + route default
        'notify_url' => env('MIDTRANS_NOTIFY_URL'),
        'finish_url' => env('MIDTRANS_FINISH_URL'),
        'unfinish_url' => env('MIDTRANS_UNFINISH_URL'),
        'error_url' => env('MIDTRANS_ERROR_URL'),
        // Boleh enable 3DS untuk credit card
        'enable_3ds' => env('MIDTRANS_ENABLE_3DS', true),
    ],

    'ghostscript' => [
        // Path absolut ke gswin64c.exe (Windows) atau gs (Linux). Kosong = auto-detect.
        'binary' => env('GHOSTSCRIPT_BIN'),
    ],

];
