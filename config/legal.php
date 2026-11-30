<?php

return [
    'brand_name' => env('LEGAL_BRAND_NAME', 'Maik Cat'),
    'operator_name' => env('LEGAL_OPERATOR_NAME', 'Maik Cat'),
    'operator_address' => env('LEGAL_OPERATOR_ADDRESS'),
    'billing_effective_date' => env('LEGAL_BILLING_EFFECTIVE_DATE', '2026-11-19'),
    'support_email' => env('LEGAL_SUPPORT_EMAIL', 'maikviki4321@gmail.com'),
    'support_phone' => env('LEGAL_SUPPORT_PHONE', '+359 87 646 4621'),
    'website_url' => env('LEGAL_WEBSITE_URL', env('APP_URL')),
    'effective_date' => env('LEGAL_EFFECTIVE_DATE', '2026-08-02'),
    'jurisdiction' => env('LEGAL_JURISDICTION'),
];
