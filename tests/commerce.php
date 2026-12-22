<?php
declare(strict_types=1);

// Exercise the real shipping -> checkout -> notification flow against an isolated
// database. Only the two providers' HTTP transports use synthetic responses.
if (($argv[1] ?? '') === '--status-fixture') {
    $GLOBALS['mahara_app_test_config'] = ['production' => false, 'origin' => 'https://merchant.example.test',
        'payments' => ['enabled' => true, 'receipt_enabled' => true, 'taxation' => 'usn_income', 'item_tax' => 'none', 'delivery_mode' => 'fixed', 'terms_url' => '/terms.html', 'privacy_url' => '/privacy.html']];
    $GLOBALS['mahara_payments_test_secrets'] = ['terminal_key' => 'TEST-ONLY', 'password' => 'test-only-bank-password'];
    $GLOBALS['mahara_shipping_test_secrets'] = ['account' => '', 'password' => ''];
    $GLOBALS['mahara_mail_test_secrets'] = ['username' => '', 'password' => ''];
    $GLOBALS['mahara_payments_test_transport'] = static function (): never { throw new RuntimeException('Status cannot call the bank.'); };
    $argv = [__FILE__, 'status']; require dirname(__DIR__) . '/tools/commerce.php'; exit;
}
if (($argv[1] ?? '') !== '--worker') {
    $privateDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mahara-commerce-' . bin2hex(random_bytes(12));
    if (!mkdir($privateDir, 0700)) throw new RuntimeException('Cannot create test directory.');
    putenv('APP_ENV=development');
    putenv('DATA_DIR=' . $privateDir);
    putenv('APP_ORIGIN=http://127.0.0.1:8765');
    $status = 1;
    try {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__), null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start commerce test.');
        fclose($pipes[0]);
        echo stream_get_contents($pipes[1]);
        fwrite(STDERR, stream_get_contents($pipes[2]));
        fclose($pipes[1]); fclose($pipes[2]);
        $status = proc_close($process);
    } finally {
        foreach (['mahara.sqlite', 'mahara.sqlite-wal', 'mahara.sqlite-shm'] as $name) {
            $path = $privateDir . DIRECTORY_SEPARATOR . $name;
            if (is_file($path) && !is_link($path)) unlink($path);
        }
        rmdir($privateDir);
    }
    exit($status);
}

define('MAHARA_LIBRARY_ONLY', true);
$GLOBALS['mahara_app_test_config'] = []; // Do not load a shop's private config.
require_once dirname(__DIR__) . '/server/app.php';
require_once dirname(__DIR__) . '/server/merchant.php';
require_once dirname(__DIR__) . '/server/shipping.php';
require_once dirname(__DIR__) . '/server/payments.php';
require_once dirname(__DIR__) . '/server/notifications.php';

$GLOBALS['mahara_shipping_test_config'] = [
    'enabled' => true, 'origin_city_code' => 44, 'tariff_codes' => [136],
    'packages_by_category' => [
        'hoodie' => ['weight' => 800, 'width' => 30, 'height' => 8, 'length' => 40],
        'tee' => ['weight' => 300, 'width' => 20, 'height' => 4, 'length' => 30],
    ],
];
$GLOBALS['mahara_shipping_test_secrets'] = ['account' => 'test-only-account', 'password' => 'test-only-password'];
$GLOBALS['mahara_payments_test_config'] = [
    'enabled' => true, 'receipt_enabled' => true, 'taxation' => 'usn_income', 'item_tax' => 'none',
    'delivery_mode' => 'cdek_receiver', 'terms_url' => '/terms.html', 'privacy_url' => '/privacy.html',
];
$GLOBALS['mahara_payments_test_secrets'] = ['terminal_key' => 'TEST-TERMINAL', 'password' => 'fixture-password'];
$GLOBALS['mahara_mail_test_config'] = ['enabled' => true, 'host' => 'smtp.example.test', 'from' => 'shop@example.test', 'shop_email' => 'owner@example.test'];
$GLOBALS['mahara_mail_test_secrets'] = ['username' => 'fixture-user', 'password' => 'fixture-mail-password'];
$GLOBALS['mahara_mail_test_transport'] = static function (): never { throw new RuntimeException('Commerce web hooks must not send SMTP.'); };
$GLOBALS['mahara_telegram_test_config'] = ['enabled' => false];
$GLOBALS['mahara_telegram_test_secrets'] = ['token' => ''];

$checks = 0; $cdekCalls = []; $bankCalls = []; $bank = []; $shippingPrice = 345.67;
function commerce_verify(bool $condition, string $message): void {
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException($message);
}
function commerce_error(int $status, callable $action, string $message): void {
    try { $action(); }
    catch (MaharaHttpError $error) {
        commerce_verify($error->status === $status, $message . ': received ' . $error->status . ', expected ' . $status);
        return;
    }
    throw new RuntimeException($message . ': expected rejection.');
}
function commerce_uuid(): string {
    static $number = 0;
    return sprintf('00000000-0000-4000-8000-%012d', ++$number);
}
function commerce_request(array $items, string $quoteId, ?int $expectedTotal = null): array {
    return [
        'requestId' => commerce_uuid(), 'items' => $items,
        'expectedTotalAmount' => $expectedTotal ?? mahara_payments_quote($items)['totalAmount'],
        'customer' => ['firstName' => 'Иван', 'lastName' => 'Покупатель', 'email' => 'buyer@example.test', 'phone' => '+7 (999) 123-45-67'],
        'delivery' => ['city' => 'Поддельный город', 'point' => 'FAKE1', 'address' => 'Поддельный адрес', 'quoteId' => $quoteId],
        'acceptedTerms' => true,
    ];
}
function commerce_balance(string $productId): int {
    return (int)mahara_query('SELECT quantity FROM inventory_balances WHERE product_id=? AND size=?', [$productId, 'S'])->fetchColumn();
}
function commerce_state(): array {
    global $cdekCalls, $bankCalls;
    return [
        'orders' => (int)mahara_query('SELECT COUNT(*) FROM checkout_orders')->fetchColumn(),
        'reservations' => (int)mahara_query('SELECT COALESCE(SUM(quantity),0) FROM checkout_reservations')->fetchColumn(),
        'cdekCalls' => count($cdekCalls), 'bankCalls' => count($bankCalls),
    ];
}
function commerce_provider_outside_write_lock(): void {
    // A second SQLite writer can start only after checkout releases its write lock.
    $probe = new PDO('sqlite:' . mahara_config()['data_dir'] . '/mahara.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $probe->exec('PRAGMA busy_timeout=1');
    $probe->exec('BEGIN IMMEDIATE');
    $probe->exec('ROLLBACK');
}

$statusProcess = proc_open([PHP_BINARY, __FILE__, '--status-fixture'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $statusPipes, dirname(__DIR__), null, ['bypass_shell' => true]);
if (!is_resource($statusProcess)) throw new RuntimeException('Cannot start isolated readiness fixture.');
fclose($statusPipes[0]); $statusOutput = stream_get_contents($statusPipes[1]); $statusErrors = stream_get_contents($statusPipes[2]); fclose($statusPipes[1]); fclose($statusPipes[2]);
commerce_verify(proc_close($statusProcess) === 0 && $statusErrors === '', 'Readiness report runs without bank requests or private shop files.');
$readiness = json_decode($statusOutput, true, 64, JSON_THROW_ON_ERROR);
commerce_verify($readiness['paymentEnabled'] === true && $readiness['legalPublished'] === false && $readiness['legalMissing'] !== [] && $readiness['missing'] === [], 'Draft documents remain honestly unpublished and informational without blocking payment readiness.');
commerce_verify(!mahara_merchant_legal_status()['ready'] && mahara_payments_public_config()['enabled'], 'Configured checkout can operate with built-in draft documents without publishing them.');

$GLOBALS['mahara_shipping_test_transport'] = static function (string $method, string $path, array $data, ?string $token) use (&$cdekCalls, &$shippingPrice): array {
    commerce_provider_outside_write_lock();
    $cdekCalls[] = [$method, $path, $data];
    if ($path === 'oauth/token') {
        commerce_verify($method === 'POST' && $token === null && $data['client_id'] === 'test-only-account', 'CDEK authenticates with synthetic server credentials.');
        return ['access_token' => 'test-only-bearer', 'expires_in' => 3600];
    }
    commerce_verify($token === 'test-only-bearer', 'CDEK requests use the synthetic bearer token.');
    if ($path === 'deliverypoints') {
        commerce_verify($method === 'GET' && $data['code'] === 'MSK1', 'Shipping resolves the requested PVZ through CDEK.');
        return [[
            'code' => 'MSK1', 'type' => 'PVZ', 'is_handout' => true, 'name' => 'Тестовый ПВЗ',
            'location' => ['city_code' => 44, 'city' => 'Москва', 'country_code' => 'RU', 'address' => 'Тестовая улица, 1'],
        ]];
    }
    if ($path === 'calculator/tarifflist') {
        commerce_verify($method === 'POST' && $data['from_location'] === ['code' => 44] && $data['to_location'] === ['code' => 44], 'Shipping calculates between verified sender/destination city codes.');
        if (($GLOBALS['mahara_shipping_test_config']['packing_mode'] ?? 'per_item') === 'single_box') {
            commerce_verify($data['packages'] == [['weight' => 1600, 'length' => 31, 'width' => 25, 'height' => 38]], 'Prepaid CDEK calculation packs both hoodies in one L box.');
        } else commerce_verify($data['packages'] === array_fill(0, 2, $GLOBALS['mahara_shipping_test_config']['packages_by_category']['hoodie']), 'Legacy receiver calculation retains the configured package per unit.');
        $listPrice = mahara_payments_config()['delivery_mode'] === 'cdek_prepaid' ? 575 : $shippingPrice;
        return ['tariff_codes' => [['tariff_code' => 136, 'delivery_mode' => 4, 'delivery_sum' => $listPrice, 'period_min' => 2, 'period_max' => 4]]];
    }
    if ($path === 'calculator/tariff') {
        $list = $cdekCalls[count($cdekCalls) - 2];
        commerce_verify($method === 'POST' && $list[1] === 'calculator/tarifflist' && $data == $list[2] + [
            'tariff_code' => 136, 'delivery_point' => 'MSK1', 'services' => [['code' => 'CARTON_BOX_L_12_KILOS', 'parameter' => '1']],
        ], 'The prepaid calculation requests one L box on the selected tariff and PVZ.');
        return ['currency' => 'RUB', 'delivery_sum' => $shippingPrice ? 575 : 0, 'total_sum' => $shippingPrice, 'period_min' => 3, 'period_max' => 5,
            'services' => [
                ['code' => 'INSURANCE', 'total_sum' => $shippingPrice ? 40.25 : 0],
                ['code' => 'CARTON_BOX_L_12_KILOS', 'total_sum' => $shippingPrice ? 181.9 : 0],
            ]];
    }
    throw new RuntimeException('Unexpected CDEK transport call: ' . $path);
};
$GLOBALS['mahara_payments_test_transport'] = static function (string $method, array $payload, string $url) use (&$bankCalls, &$bank): array {
    commerce_provider_outside_write_lock();
    $bankCalls[] = [$method, $payload];
    commerce_verify($url === 'https://securepay.tinkoff.ru/v2/' . $method, 'Bank requests have the fixed provider URL.');
    commerce_verify($payload['Token'] === mahara_tbank_token($payload, 'fixture-password'), 'Bank requests carry a valid synthetic terminal signature.');
    if ($method === 'Init') {
        $paymentId = (string)(100000 + count($bank));
        $bank[$paymentId] = [
            'Success' => true, 'ErrorCode' => '0', 'TerminalKey' => 'TEST-TERMINAL',
            'OrderId' => $payload['OrderId'], 'PaymentId' => $paymentId,
            'Amount' => $payload['Amount'], 'Status' => 'NEW',
        ];
        return $bank[$paymentId];
    }
    $paymentId = (string)($payload['PaymentId'] ?? '');
    if (!isset($bank[$paymentId])) throw new RuntimeException('Unknown synthetic payment.');
    if ($method === 'GetQr') {
        commerce_verify($payload['PaymentMethod'] === 'SBP', 'The checkout requests SBP explicitly.');
        return ['Success' => true, 'ErrorCode' => '0', 'PaymentId' => $paymentId, 'Data' => $payload['DataType'] === 'IMAGE'
            ? '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h10v10z"/></svg>'
            : 'https://qr.nspk.ru/' . $paymentId . '?type=02'];
    }
    if ($method === 'GetState') return $bank[$paymentId];
    if ($method === 'Cancel') { $bank[$paymentId]['Status'] = 'REFUNDED'; $bank[$paymentId]['Amount'] = 0; return $bank[$paymentId]; }
    throw new RuntimeException('Unexpected bank transport call: ' . $method);
};

commerce_verify(realpath((new ReflectionFunction('mahara_shipping_validate'))->getFileName()) === realpath(dirname(__DIR__) . '/server/shipping.php'), 'Checkout uses the real shipping validation implementation.');
commerce_verify(mahara_shipping_public_config()['enabled'] && mahara_payments_public_config()['enabled'], 'Both modules enable only with complete synthetic configuration.');
$document = mahara_content();
$product = $document['products'][0];
$product['sizes'] = ['S']; $product['price'] = 1900; $product['category'] = 'hoodie';
$document['products'] = [$product]; unset($document['revision']);
mahara_query('UPDATE content SET document=?,revision=revision+1 WHERE id=1', [json_encode($document, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
$productId = $product['id'];
mahara_inventory_movement(['requestId' => commerce_uuid(), 'productId' => $productId, 'size' => 'S', 'type' => 'receipt', 'quantity' => 12, 'expectedRevision' => 0, 'note' => ''], 'fixture');
$items = [['id' => $productId, 'size' => 'S', 'qty' => 2]];
$shipping = mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']);
commerce_verify($shipping['amount'] === 34567 && $shipping['point']['cityCode'] === 44, 'A real shipping quote persists the separate kopeck estimate and verified PVZ.');
$request = commerce_request($items, $shipping['quoteId']);
$cdekCount = count($cdekCalls);
$created = mahara_payments_create($request);
$row = mahara_payments_row($created['order']['id']);
commerce_verify(mahara_query("SELECT COUNT(*) FROM order_mail_queue WHERE event='order_created'")->fetchColumn() === 2, 'Creation schedules customer/shop notification jobs without sending SMTP.');
commerce_verify((int)$row['accepted_at'] >= (int)$row['created_at'] && $row['terms_url'] === '/terms.html' && $row['privacy_url'] === '/privacy.html' && $row['legal_version'] === '', 'Integration persists actual draft document URLs and an empty version without inventing publication.');
$delivery = json_decode($row['delivery_json'], true, 64, JSON_THROW_ON_ERROR);
commerce_verify($created['order']['status'] === 'payment_pending' && $created['payment']['url'] === 'https://qr.nspk.ru/' . $row['payment_id'] . '?type=02', 'Checkout creates a pending order and usable SBP link.');
commerce_verify($created['order']['totalAmount'] === 380000 && $created['order']['deliveryAmount'] === 0 && $delivery['shippingAmount'] === 34567, 'The bank total contains goods only while the receiver-paid estimate is stored separately.');
commerce_verify($delivery === ['city' => 'Москва', 'point' => 'MSK1', 'address' => 'Тестовая улица, 1', 'quoteId' => $shipping['quoteId'], 'shippingAmount' => 34567, 'tariffCode' => 136, 'estimated' => true, 'deliveryMode' => 'cdek_receiver'], 'Persisted delivery replaces all forged destination fields and records the payment mode.');
commerce_verify(count($cdekCalls) === $cdekCount, 'Checkout validates its persisted quote without any further CDEK request.');
$inits = array_values(array_filter($bankCalls, static fn(array $call): bool => $call[0] === 'Init'));
commerce_verify(count($inits) === 1 && $inits[0][1]['Amount'] === 380000, 'Exactly one bank Init charges the goods total.');
$receiptItems = $inits[0][1]['Receipt']['Items'];
commerce_verify(count($receiptItems) === 1 && $receiptItems[0]['Quantity'] === 2 && $receiptItems[0]['Price'] === 190000 && array_sum(array_column($receiptItems, 'Amount')) === 380000, 'The payment receipt contains the goods only and matches the bank amount.');
commerce_verify(commerce_balance($productId) === 12 && mahara_payments_reserved($productId, 'S') === 2, 'Pending payment reserves units without writing off stock.');

// Retries identify the original request before validating an expired quote.
mahara_query('UPDATE shipping_quotes SET expires_at=? WHERE id=?', [time() - 1, $shipping['quoteId']]);
$retried = mahara_payments_create($request);
commerce_verify(mahara_query("SELECT COUNT(*) FROM order_mail_queue WHERE event='order_created'")->fetchColumn() === 2, 'Idempotent create retry cannot duplicate notification jobs.');
commerce_verify($retried['order']['id'] === $created['order']['id'] && $retried['accessToken'] === $created['accessToken'], 'An identical retry returns the existing order and access token after shipping quote expiry.');
commerce_verify(count(array_filter($bankCalls, static fn(array $call): bool => $call[0] === 'Init')) === 1 && mahara_payments_reserved($productId, 'S') === 2, 'Retry neither initializes a second bank payment nor reserves more stock.');
commerce_verify(count($cdekCalls) === $cdekCount, 'Retry does not recalculate expired delivery.');

$notification = $bank[$row['payment_id']];
$notification['Status'] = 'CONFIRMED';
$bank[$row['payment_id']] = $notification;
$notification['Token'] = mahara_tbank_token($notification, 'fixture-password');
mahara_payments_notification($notification);
commerce_verify(mahara_payments_row($row['id'])['status'] === 'paid' && commerce_balance($productId) === 10 && mahara_payments_reserved($productId, 'S') === 0, 'A signed CONFIRMED callback marks paid, writes off two units and releases reservations.');
mahara_payments_notification($notification);
commerce_verify(commerce_balance($productId) === 10 && (int)mahara_query("SELECT COUNT(*) FROM inventory_movements WHERE request_id LIKE 'payment:%'")->fetchColumn() === 1, 'Duplicate signed callbacks apply stock and audit movement exactly once.');
commerce_verify(mahara_query("SELECT COUNT(*) FROM order_mail_queue WHERE event='payment_paid'")->fetchColumn() === 2, 'Repeated confirmed callbacks schedule each paid notification once.');
mahara_payments_fulfillment($row['id'], ['status' => 'shipped', 'trackingNumber' => 'FIXTURE-123']);
mahara_payments_fulfillment($row['id'], ['status' => 'shipped', 'trackingNumber' => 'FIXTURE-123']);
mahara_payments_fulfillment($row['id'], ['status' => 'completed', 'trackingNumber' => 'FIXTURE-123']);
commerce_verify(mahara_query("SELECT COUNT(*) FROM order_mail_queue WHERE event IN ('order_shipped','order_completed')")->fetchColumn() === 4, 'Fulfillment changes queue shipped/completed notifications without duplicates.');
mahara_payments_refund($row['id'], ['requestId' => commerce_uuid()]);
commerce_verify(mahara_payments_row($row['id'])['status'] === 'refunded' && commerce_balance($productId) === 10 && mahara_query("SELECT COUNT(*) FROM order_mail_queue WHERE event='refund_completed'")->fetchColumn() === 2, 'Confirmed full refund queues notifications without automatically restocking goods.');
commerce_verify(mahara_query("SELECT COUNT(*) FROM order_mail_queue WHERE status<>'pending' OR sent_at IS NOT NULL")->fetchColumn() === 0, 'Web payment/order hooks never send mail directly.');

$staleRequest = $request; $staleRequest['requestId'] = commerce_uuid();
$before = commerce_state();
commerce_error(409, static fn() => mahara_payments_create($staleRequest), 'A new order cannot use an expired shipping quote');
commerce_verify(commerce_state() === $before, 'Expired quote rejection creates no order, reservation or provider request.');

$fresh = mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']);
$changedItems = $items; $changedItems[0]['qty'] = 1;
$changedRequest = commerce_request($changedItems, $fresh['quoteId']);
$before = commerce_state();
commerce_error(409, static fn() => mahara_payments_create($changedRequest), 'A shipping quote cannot be reused for a changed cart');
commerce_verify(commerce_state() === $before, 'Cart binding failure rolls back without reservations or provider requests.');

$disabledRequest = commerce_request($items, $fresh['quoteId']);
$GLOBALS['mahara_payments_test_config']['enabled'] = false;
$before = commerce_state();
commerce_error(503, static fn() => mahara_payments_create($disabledRequest), 'Disabled payment configuration blocks a new checkout');
commerce_verify(commerce_state() === $before && commerce_balance($productId) === 10, 'Disabled payments persist nothing and leave stock unchanged.');
$GLOBALS['mahara_payments_test_config']['enabled'] = true;
$GLOBALS['mahara_shipping_test_config']['enabled'] = false;
commerce_verify(!mahara_payments_public_config()['enabled'], 'Receiver-paid checkout is disabled when CDEK setup is disabled.');
$disabledRequest['requestId'] = commerce_uuid();
commerce_error(503, static fn() => mahara_payments_create($disabledRequest), 'Disabled shipping configuration also blocks a new checkout');
commerce_verify(commerce_state() === $before && commerce_balance($productId) === 10, 'Disabled shipping creates no order, reservation or provider request.');

// Prepaid delivery uses the saved provider quote, never a browser-supplied price.
$shippingPrice = 797.15;
$GLOBALS['mahara_shipping_test_config'] = require dirname(__DIR__) . '/tools/cdek-prepaid.example.php';
$GLOBALS['mahara_payments_test_config']['delivery_mode'] = 'cdek_prepaid';
$before = commerce_state();
$pendingQuote = mahara_payments_quote($items);
commerce_verify($pendingQuote['subtotalAmount'] === 380000 && $pendingQuote['deliveryAmount'] === null && $pendingQuote['totalAmount'] === null && $pendingQuote['deliveryPending'] === true && $pendingQuote['shippingQuoteId'] === null, 'Prepaid checkout without a shipping quote has no payable total or fake zero delivery.');
commerce_verify(commerce_state() === $before, 'An unfinished prepaid quote creates no order, reservation or provider request.');
$prepaidShipping = mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']);
commerce_verify($prepaidShipping['amount'] === 79715 && $prepaidShipping['packagingCode'] === 'CARTON_BOX_L_12_KILOS' && $prepaidShipping['packagingAmount'] === 18190, 'The public CDEK quote includes the L box in the final price, separate from the base delivery rate.');
$before = commerce_state();
$prepaidQuote = mahara_payments_quote($items, $prepaidShipping['quoteId']);
commerce_verify($prepaidQuote['subtotalAmount'] === 380000 && $prepaidQuote['deliveryAmount'] === 79715 && $prepaidQuote['totalAmount'] === 459715 && $prepaidQuote['deliveryPending'] === false && $prepaidQuote['shippingQuoteId'] === $prepaidShipping['quoteId'], 'Final prepaid quote includes the exact persisted CDEK amount once.');
commerce_verify(commerce_state() === $before, 'Finalizing the payable total validates the quote locally without calling providers.');
$prepaidRequest = commerce_request($items, $prepaidShipping['quoteId'], 459715);
$prepaidCreated = mahara_payments_create($prepaidRequest);
$prepaidRow = mahara_payments_row($prepaidCreated['order']['id']);
$prepaidDelivery = json_decode($prepaidRow['delivery_json'], true, 64, JSON_THROW_ON_ERROR);
commerce_verify($prepaidCreated['order']['totalAmount'] === 459715 && $prepaidCreated['order']['deliveryAmount'] === 79715 && $prepaidCreated['order']['deliveryMode'] === 'cdek_prepaid' && $prepaidDelivery['shippingAmount'] === 79715 && $prepaidDelivery['deliveryMode'] === 'cdek_prepaid', 'Stored order and public order view retain the charged delivery, mode and total.');
commerce_verify($prepaidDelivery['packagingCode'] === 'CARTON_BOX_L_12_KILOS' && $prepaidDelivery['packagingAmount'] === 18190, 'The order records the packaging component of the detailed provider total.');
commerce_verify($prepaidDelivery['point'] === 'MSK1' && $prepaidDelivery['address'] === 'Тестовая улица, 1', 'Prepaid order replaces forged destination with the persisted provider snapshot.');
commerce_verify($prepaidDelivery['package'] == ['weight' => 1600, 'length' => 31, 'width' => 25, 'height' => 38], 'Shipping staff can retrieve the single L box calculated for two hoodies.');
$prepaidInits = array_values(array_filter($bankCalls, static fn(array $call): bool => $call[0] === 'Init' && $call[1]['OrderId'] === $prepaidRow['number']));
commerce_verify(count($prepaidInits) === 1 && $prepaidInits[0][1]['Amount'] === 459715, 'One bank Init charges goods plus the quoted delivery.');
$prepaidReceipt = $prepaidInits[0][1]['Receipt']['Items'];
$services = array_values(array_filter($prepaidReceipt, static fn(array $item): bool => $item['PaymentObject'] === 'service'));
commerce_verify(count($prepaidReceipt) === 2 && count($services) === 1 && $services[0]['Price'] === 79715 && $services[0]['Amount'] === 79715 && $services[0]['Quantity'] === 1 && $services[0]['PaymentMethod'] === 'full_prepayment', 'The prepaid receipt contains one delivery service at the charged price.');
commerce_verify(array_sum(array_column($prepaidReceipt, 'Amount')) === $prepaidInits[0][1]['Amount'], 'All receipt positions sum exactly to the bank Init amount.');
commerce_verify(count($cdekCalls) === $before['cdekCalls'] && commerce_balance($productId) === 10 && mahara_payments_reserved($productId, 'S') === 2, 'Prepaid creation uses no new CDEK request and reserves only goods, without stock write-off.');

// Historical orders remain historical after switching mode and disabling estimates.
$legacyBefore = mahara_payments_row($row['id']);
$legacyRetry = mahara_payments_create($request);
commerce_verify($legacyRetry['order']['id'] === $row['id'] && $legacyRetry['order']['deliveryAmount'] === 0 && $legacyRetry['order']['totalAmount'] === 380000, 'An old receiver-paid retry stays goods-only under current prepaid configuration.');
$legacyAfter = mahara_payments_row($row['id']);
commerce_verify($legacyAfter['delivery_json'] === $legacyBefore['delivery_json'] && $legacyAfter['request_payload'] === $legacyBefore['request_payload'] && $legacyAfter['legal_version'] === $legacyBefore['legal_version'], 'Old destination, request and accepted legal snapshot are not rewritten.');
mahara_query('UPDATE shipping_quotes SET expires_at=? WHERE id=?', [time() - 1, $prepaidShipping['quoteId']]);
$GLOBALS['mahara_payments_test_config']['delivery_mode'] = 'cdek_receiver';
$GLOBALS['mahara_shipping_test_config']['estimate_enabled'] = false;
$beforeRetry = commerce_state();
$prepaidRetry = mahara_payments_create($prepaidRequest);
$prepaidAfter = mahara_payments_row($prepaidRow['id']);
commerce_verify($prepaidRetry['order']['id'] === $prepaidRow['id'] && $prepaidRetry['accessToken'] === $prepaidCreated['accessToken'] && $prepaidRetry['order']['totalAmount'] === 459715 && $prepaidRetry['order']['deliveryAmount'] === 79715, 'Prepaid retry after mode change and quote expiry recovers the original payable snapshot.');
commerce_verify($prepaidAfter['delivery_json'] === $prepaidRow['delivery_json'] && $prepaidAfter['items_json'] === $prepaidRow['items_json'] && $prepaidAfter['request_payload'] === $prepaidRow['request_payload'], 'Recovery never recalculates or rewrites an existing prepaid order.');
commerce_verify(count(array_filter($bankCalls, static fn(array $call): bool => $call[0] === 'Init' && $call[1]['OrderId'] === $prepaidRow['number'])) === 1 && count($cdekCalls) === $beforeRetry['cdekCalls'] && mahara_payments_reserved($productId, 'S') === 2, 'Recovery does not initialize, recalculate or reserve a second time.');
commerce_verify(array_sum(array_column(mahara_payments_receipt($prepaidAfter)['Items'], 'Amount')) === 459715 && count(mahara_payments_receipt($legacyAfter)['Items']) === 1, 'Receipt reconstruction uses saved delivery amounts for both historical modes.');

// Even after a mode switch, the bank must confirm the full amount including delivery.
$confirmed = $bank[$prepaidRow['payment_id']];
$confirmed['Status'] = 'CONFIRMED';
$goodsOnly = $confirmed; $goodsOnly['Amount'] = 380000;
$goodsOnly['Token'] = mahara_tbank_token($goodsOnly, 'fixture-password');
commerce_error(409, static fn() => mahara_payments_notification($goodsOnly), 'A goods-only confirmation cannot settle a prepaid order');
commerce_verify(mahara_payments_row($prepaidRow['id'])['status'] === 'payment_pending' && commerce_balance($productId) === 10 && mahara_payments_reserved($productId, 'S') === 2, 'An underpayment leaves the reservation intact.');
$bank[$prepaidRow['payment_id']] = $confirmed;
$confirmed['Token'] = mahara_tbank_token($confirmed, 'fixture-password');
mahara_payments_notification($confirmed);
mahara_payments_notification($confirmed);
commerce_verify(mahara_payments_row($prepaidRow['id'])['status'] === 'paid' && commerce_balance($productId) === 8 && mahara_payments_reserved($productId, 'S') === 0, 'Repeated full confirmations settle the order and deduct the two hoodies exactly once.');

$GLOBALS['mahara_payments_test_config']['delivery_mode'] = 'cdek_prepaid';
$GLOBALS['mahara_shipping_test_config']['estimate_enabled'] = true;
$freshPrepaid = mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']);
$wrongTotal = commerce_request($items, $freshPrepaid['quoteId'], 380000);
$before = commerce_state();
commerce_error(409, static fn() => mahara_payments_create($wrongTotal), 'Goods-only expected total cannot underpay prepaid delivery');
commerce_verify(commerce_state() === $before, 'Wrong prepaid total creates no order, reservation or provider request.');
foreach ([380000 + 57500, 459715 + 18190] as $incorrectTotal) {
    $incorrectRequest = commerce_request($items, $freshPrepaid['quoteId'], $incorrectTotal);
    commerce_error(409, static fn() => mahara_payments_create($incorrectRequest), 'Neither a base-only tariff nor a double-counted box may reach payment');
}
commerce_verify(commerce_state() === $before, 'Incorrect shipping totals never call either provider or reserve stock.');
$wrongCart = commerce_request($changedItems, $freshPrepaid['quoteId'], 269715);
commerce_error(409, static fn() => mahara_payments_create($wrongCart), 'Prepaid shipping quote cannot be reused for a different cart');
commerce_verify(commerce_state() === $before, 'Prepaid cart mismatch is rejected before any financial side effect.');
$changedSettings = commerce_request($items, $freshPrepaid['quoteId'], 459715);
$mIndex = array_search('M', array_column($GLOBALS['mahara_shipping_test_config']['single_box_rules'], 'size'), true);
commerce_verify($mIndex !== false, 'The sample configuration includes an M box.');
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][$mIndex]['max_by_category']['hoodie'] = 2;
commerce_error(409, static fn() => mahara_payments_create($changedSettings), 'A change to the M box hoodie limit invalidates the previously quoted L box');
commerce_verify(commerce_state() === $before, 'A stale parcel rule cannot create an order, reserve stock or initiate payment.');
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][$mIndex]['max_by_category']['hoodie'] = 1;
$GLOBALS['mahara_shipping_test_config']['origin_city_code'] = 137;
commerce_error(409, static fn() => mahara_payments_create($changedSettings), 'Prepaid quote is invalid after sender settings change');
commerce_verify(commerce_state() === $before, 'Changed shipping settings fail locally before order creation.');
$GLOBALS['mahara_shipping_test_config']['origin_city_code'] = 44;
mahara_query('UPDATE shipping_quotes SET expires_at=? WHERE id=?', [time() - 1, $freshPrepaid['quoteId']]);
$expiredPrepaid = commerce_request($items, $freshPrepaid['quoteId'], 459715);
commerce_error(409, static fn() => mahara_payments_create($expiredPrepaid), 'A new prepaid order rejects an expired quote');
commerce_verify(commerce_state() === $before, 'Expired prepaid quote creates no order, reservation or provider request.');
$GLOBALS['mahara_shipping_test_config']['estimate_enabled'] = false;
commerce_verify(!mahara_shipping_public_config()['enabled'] && !mahara_payments_public_config()['enabled'], 'Prepaid delivery cannot operate in point-only mode.');
commerce_error(503, static fn() => mahara_payments_create(commerce_request($items, $freshPrepaid['quoteId'], 459715)), 'Disabled prepaid estimation blocks new checkout');
commerce_verify(commerce_state() === $before, 'Missing prepaid calculation is never silently treated as free delivery.');

// A provider-confirmed zero price is different from an unknown or receiver-paid fee.
$GLOBALS['mahara_shipping_test_config']['estimate_enabled'] = true; $shippingPrice = 0;
$zeroShipping = mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']);
commerce_verify($zeroShipping['packagingAmount'] === 0 && $zeroShipping['packagingCode'] === 'CARTON_BOX_L_12_KILOS', 'An explicitly free box is still identified in a zero-price CDEK quote.');
$zeroQuote = mahara_payments_quote($items, $zeroShipping['quoteId']);
commerce_verify($zeroQuote['deliveryAmount'] === 0 && $zeroQuote['totalAmount'] === 380000 && $zeroQuote['deliveryPending'] === false, 'A verified zero delivery price can finalize prepaid checkout.');
$zeroCreated = mahara_payments_create(commerce_request($items, $zeroShipping['quoteId'], 380000));
$zeroRow = mahara_payments_row($zeroCreated['order']['id']);
commerce_verify($zeroCreated['order']['deliveryMode'] === 'cdek_prepaid' && $zeroCreated['order']['deliveryAmount'] === 0, 'Zero-priced prepaid delivery is not relabeled as receiver-paid.');
$GLOBALS['mahara_payments_test_config']['delivery_mode'] = 'cdek_receiver';
commerce_verify(mahara_payments_view($zeroRow)['order']['deliveryMode'] === 'cdek_prepaid', 'Historical zero-priced delivery keeps its saved mode after configuration changes.');
commerce_verify(count(mahara_payments_receipt($zeroRow)['Items']) === 1 && array_sum(array_column(mahara_payments_receipt($zeroRow)['Items'], 'Amount')) === 380000, 'Zero shipping does not add a zero-price receipt position and the receipt remains balanced.');

echo 'Commerce integration checks passed: ' . $checks . PHP_EOL;
