<?php
declare(strict_types=1);

/**
 * CareConnect Payment Integration-Ready Module
 * Pre-wired for Nepal (eSewa / Khalti) and international (Stripe) gateways.
 * Configure real gateway keys in .env when going live — NEVER hardcode keys!
 */

if (!defined('PAYMENT_ENABLED')) {
    define('PAYMENT_ENABLED', filter_var(cc_env('PAYMENT_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN));
    define('PAYMENT_CURRENCY', cc_env('PAYMENT_CURRENCY', 'NPR'));
    define('DEFAULT_CONSULTATION_FEE', max(0.0, (float)cc_env('DEFAULT_CONSULTATION_FEE', '500')));
}

if (!function_exists('payment_gateways_status')) {
    function payment_gateways_status(): array
    {
        return [
            'esewa' => [
                'name'       => 'eSewa',
                'configured' => cc_env('ESEWA_MERCHANT_CODE', '') !== '',
                'badge'      => 'Nepal Wallet',
            ],
            'khalti' => [
                'name'       => 'Khalti',
                'configured' => cc_env('KHALTI_PUBLIC_KEY', '') !== '' && cc_env('KHALTI_SECRET_KEY', '') !== '',
                'badge'      => 'Nepal Digital Pay',
            ],
            'stripe' => [
                'name'       => 'Stripe (Card)',
                'configured' => cc_env('STRIPE_PUBLIC_KEY', '') !== '' && cc_env('STRIPE_SECRET_KEY', '') !== '',
                'badge'      => 'Global Cards',
            ],
        ];
    }
}

if (!function_exists('generate_tx_code')) {
    function generate_tx_code(): string
    {
        return 'PAY-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}
