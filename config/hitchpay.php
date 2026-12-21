<?php

return [

    // Confirmed base URLs from HitchPay's published docs
    // (hitchpay.gitbook.io/hitchpay-api-doc) — sandbox and production
    // are genuinely different hosts, not just a path difference.
    'base_url' => env('HITCHPAY_BASE_URL', 'https://sandbox.hitchpay.ng'),

    'client_id' => env('HITCHPAY_CLIENT_ID'),
    'client_secret' => env('HITCHPAY_CLIENT_SECRET'),

    // Signs incoming webhooks (header x-hitchpay-signature). From the HitchPay
    // dashboard webhook settings.
    'webhook_secret' => env('HITCHPAY_WEBHOOK_SECRET'),

    // Dev-route helpers only (read via config so they survive config:cache).
    'test_customer_uuid' => env('HITCHPAY_TEST_CUSTOMER_UUID'),
    'test_bvn' => env('HITCHPAY_TEST_BVN'),

];
