<?php
declare(strict_types=1);

// Local, quote-only router. Never read the shop's config, stock or bank keys.
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8011') {
    http_response_code(404); exit;
}
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
    && !in_array($path, ['/api/shipping/quote', '/api/checkout/quote'], true)) {
    http_response_code(405); exit;
}
$root = dirname(__DIR__);
$data = $root . '/.local/shipping-prepaid-preview/data';
define('MAHARA_LIBRARY_ONLY', true);
$GLOBALS['mahara_app_test_config'] = [
    'data_dir' => $data, 'production' => false, 'origin' => 'http://127.0.0.1:8011',
    'analytics' => ['yandex_counter_id' => ''],
    'mail' => ['enabled' => false], 'telegram' => ['enabled' => false],
    'shipping' => require __DIR__ . '/cdek-prepaid.example.php',
    'payments' => [
        'enabled' => true, 'receipt_enabled' => true, 'delivery_mode' => 'cdek_prepaid',
        'terms_url' => '/terms.html', 'privacy_url' => '/privacy.html',
        'taxation' => 'usn_income', 'item_tax' => 'none',
    ],
    'merchant' => ['published' => false, 'commerce' => [
        'deliveryTerms' => 'Из Москвы до выбранного пункта выдачи СДЭК. После выбора пункта появятся срок и полная стоимость доставки с коробкой СДЭК.',
        'paymentTerms' => 'Товары и доставка оплачиваются вместе через СБП.',
    ]],
];
$GLOBALS['mahara_payments_test_secrets'] = ['terminal_key' => 'LOCAL-PREVIEW', 'password' => 'local-only'];
$GLOBALS['mahara_payments_test_transport'] = static fn() => throw new LogicException('Preview cannot contact a bank.');
$GLOBALS['mahara_mail_test_secrets'] = ['username' => '', 'password' => ''];
$GLOBALS['mahara_telegram_test_secrets'] = ['token' => ''];
require_once $root . '/server/app.php';
require_once $root . '/server/inventory.php';

if ($path === '/shipping-preview.js') {
    header('Content-Type: application/javascript; charset=utf-8');
    header('Cache-Control: no-store');
    readfile(__DIR__ . '/preview-shipping.js'); exit;
}
if ($path === '/checkout.html' || $path === '/checkout') {
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Security-Policy: ' . mahara_content_security_policy());
    header('Cache-Control: no-store');
    $html = file_get_contents($root . '/checkout.html');
    $guard = '<script defer src="/shipping-preview.js"></script>';
    echo str_replace('</head>', $guard . "\n</head>", $html);
    exit;
}
if (str_starts_with($path, '/api/')) {
    mahara_inventory_schema();
    if (!mahara_query('SELECT 1 FROM inventory_balances LIMIT 1')->fetchColumn()) {
        mahara_inventory_transaction(static function (): void {
            foreach (mahara_content()['products'] as $product) {
                foreach ($product['sizes'] as $size) {
                    $variant = mahara_inventory_variant($size);
                    $variant['initialized'] = true;
                    $variant['quantity'] = 20;
                    mahara_inventory_save($product, $variant);
                }
            }
        }, true);
    }
}
mahara_dispatch();
