<?php
declare(strict_types=1);

// A child process owns an isolated DB. No real credentials or external requests.
if (($argv[1] ?? '') === '--status-fixture') {
    $statusMode = $argv[2] ?? '';
    $GLOBALS['mahara_app_test_config'] = ['production' => false, 'origin' => 'http://127.0.0.1:8765',
        'payments' => ['delivery_mode' => str_starts_with($statusMode, 'prepaid') ? 'cdek_prepaid' : 'cdek_receiver'],
        'shipping' => ['enabled' => true, 'estimate_enabled' => in_array($statusMode, ['estimate', 'prepaid-estimate'], true)]];
    $GLOBALS['mahara_shipping_test_secrets'] = ['account' => 'test-only-account', 'password' => 'test-only-password'];
    $GLOBALS['mahara_payments_test_secrets'] = ['terminal_key' => 'TEST-ONLY', 'password' => 'test-only-bank-password'];
    $GLOBALS['mahara_mail_test_secrets'] = ['username' => '', 'password' => ''];
    $argv = [__FILE__, 'status']; require dirname(__DIR__) . '/tools/commerce.php'; exit;
}
$worker = ($argv[1] ?? '') === '--worker';
if (!$worker) {
    $privateDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mahara-shipping-' . bin2hex(random_bytes(12));
    if (!mkdir($privateDir, 0700)) throw new RuntimeException('Cannot create test directory.');
    putenv('APP_ENV=development'); putenv('DATA_DIR=' . $privateDir); putenv('APP_ORIGIN=http://127.0.0.1:8765');
    $status = 1;
    try {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__), null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start shipping test.');
        fclose($pipes[0]); echo stream_get_contents($pipes[1]); fwrite(STDERR, stream_get_contents($pipes[2]));
        fclose($pipes[1]); fclose($pipes[2]); $status = proc_close($process);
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
$GLOBALS['mahara_app_test_config'] = []; // Never load the shop's private config.
require_once dirname(__DIR__) . '/server/app.php';
require_once dirname(__DIR__) . '/server/payments.php';
require_once dirname(__DIR__) . '/server/shipping.php';
$GLOBALS['mahara_shipping_test_config'] = ['enabled' => true, 'origin_city_code' => 44, 'tariff_codes' => [136],
    'packages_by_category' => ['hoodie' => ['weight' => 800, 'width' => 30, 'height' => 8, 'length' => 40], 'tee' => ['weight' => 300, 'width' => 20, 'height' => 4, 'length' => 30]]];
$GLOBALS['mahara_shipping_test_secrets'] = ['account' => 'test-only-account', 'password' => 'test-only-password'];
$checks = 0; $calls = []; $responseMode = 'success';
$tariffReply = ['currency' => 'RUB', 'delivery_sum' => 200, 'total_sum' => 345.67, 'period_min' => 3, 'period_max' => 5];
$tariffOverride = null;
function shipping_verify(bool $condition, string $message): void {
    global $checks; $checks++;
    if (!$condition) throw new RuntimeException($message);
}
function shipping_error(int $status, callable $action, string $message): void {
    try { $action(); }
    catch (MaharaHttpError $error) { shipping_verify($error->status === $status, $message . ': wrong status ' . $error->status); return; }
    throw new RuntimeException($message . ': expected error.');
}
function shipping_point_fixture(string $code = 'MSK1', int $city = 44): array {
    return ['code' => $code, 'type' => 'PVZ', 'is_handout' => true, 'name' => 'Тестовый ПВЗ',
        'location' => ['city_code' => $city, 'city' => $city === 137 ? 'Санкт-Петербург' : 'Москва', 'country_code' => 'RU', 'address' => 'Тестовая улица, 1']];
}
$GLOBALS['mahara_shipping_test_transport'] = static function (string $method, string $path, array $data, ?string $token) use (&$calls, &$responseMode, $tariffReply, &$tariffOverride): array {
    $calls[] = [$method, $path, $data, $token];
    if ($path === 'oauth/token') {
        shipping_verify($method === 'POST' && $data === ['grant_type' => 'client_credentials', 'client_id' => 'test-only-account', 'client_secret' => 'test-only-password'] && $token === null, 'OAuth stays server-side and uses credentials form.');
        return ['access_token' => 'test-only-bearer', 'expires_in' => 3600];
    }
    shipping_verify($token === 'test-only-bearer', 'Only Bearer token is sent to CDEK endpoints.');
    if ($path === 'location/cities') return [['code' => 44, 'city' => 'Москва', 'region' => 'Москва', 'country_code' => 'RU'], ['code' => 999, 'city' => 'Foreign', 'country_code' => 'XX']];
    if ($path === 'deliverypoints') {
        if (($data['code'] ?? '') === 'UNKNOWN') return [];
        if (($data['code'] ?? '') === 'POINT_ONLY') return [shipping_point_fixture('POINT_ONLY')];
        if (($data['code'] ?? '') === 'FOREIGN') return [array_replace_recursive(shipping_point_fixture('FOREIGN'), ['location' => ['country_code' => 'XX']])];
        return [shipping_point_fixture(), shipping_point_fixture('OTHER_CITY', 137), array_replace(shipping_point_fixture('LOCKER'), ['type' => 'POSTAMAT']), array_replace(shipping_point_fixture('DISABLED'), ['is_handout' => false])];
    }
    if ($path === 'calculator/tarifflist') {
        $destination = $responseMode === 'intercity' ? 137 : 44;
        shipping_verify($method === 'POST' && $data['from_location'] === ['code' => 44] && $data['to_location'] === ['code' => $destination] && $data['currency'] === 1 && $data['type'] === 1, 'Calculator uses verified city codes and RUB.');
        if ($responseMode === 'malformed') return ['tariff_codes' => 'bad'];
        if ($responseMode === 'unavailable') return ['tariff_codes' => [['tariff_code' => 999, 'delivery_mode' => 4, 'delivery_sum' => 10, 'period_min' => 1, 'period_max' => 2]]];
        return ['tariff_codes' => [
            ['tariff_code' => 999, 'delivery_mode' => 4, 'delivery_sum' => 1, 'period_min' => 1, 'period_max' => 2],
            ['tariff_code' => 136, 'delivery_mode' => 3, 'delivery_sum' => 2, 'period_min' => 1, 'period_max' => 2],
            ['tariff_code' => 136, 'delivery_mode' => 4, 'delivery_sum' => mahara_payments_config()['delivery_mode'] === 'cdek_prepaid' ? 200 : 345.67, 'period_min' => 2, 'period_max' => 4],
        ]];
    }
    if ($path === 'calculator/tariff') {
        $list = $calls[count($calls) - 2];
        $point = $responseMode === 'intercity' ? 'OTHER_CITY' : 'MSK1';
        shipping_verify(mahara_payments_config()['delivery_mode'] === 'cdek_prepaid' && $method === 'POST' && $list[1] === 'calculator/tarifflist', 'Only prepaid delivery follows the tariff list with a detailed tariff request.');
        $base = $data; unset($base['services']);
        shipping_verify($base == $list[2] + ['tariff_code' => 136, 'delivery_point' => $point] && !array_key_exists('services', $list[2]), 'The selected tariff and verified PVZ reuse the exact route, currency and parcel from the list request.');
        if ($tariffOverride !== null) return $tariffOverride;
        if (!array_key_exists('services', $data)) return $tariffReply;
        $code = $data['services'][0]['code'] ?? null;
        shipping_verify(is_string($code) && $data['services'] === [['code' => $code, 'parameter' => '1']], 'A single CDEK box is requested exactly once.');
        return $tariffReply + ['services' => [
            ['code' => 'INSURANCE', 'total_sum' => 45.67],
            ['code' => $code, 'sum' => 81.97, 'total_sum' => 100],
        ]];
    }
    throw new RuntimeException('Unexpected test endpoint.');
};

shipping_verify(mahara_shipping_public_config()['enabled'] && mahara_shipping_public_config()['estimateEnabled'] === true, 'Configured delivery keeps estimates enabled by default.');
shipping_verify(!str_contains(json_encode(mahara_shipping_public_config(), JSON_THROW_ON_ERROR), 'test-only'), 'Public configuration never leaks credentials.');
$GLOBALS['mahara_shipping_test_config']['packages_by_category']['tee']['weight'] = 0;
shipping_verify(!mahara_shipping_public_config()['enabled'], 'Missing real package parameters disable delivery.');
$GLOBALS['mahara_shipping_test_config']['packages_by_category']['tee']['weight'] = 300;
shipping_error(400, static fn() => mahara_shipping_cities('М'), 'Too short search rejected before network.');
shipping_error(400, static fn() => mahara_shipping_points('44 OR 1=1'), 'Untrusted city codes rejected.');
shipping_error(400, static fn() => mahara_shipping_point_code('https://attacker.example'), 'Untrusted point URL rejected.');
$cities = mahara_shipping_cities('Моск');
shipping_verify(count($cities) === 1 && $cities[0] === ['code' => 44, 'name' => 'Москва', 'region' => 'Москва'], 'City search is canonical and Russia only.');
$count = count($calls); shipping_verify(mahara_shipping_cities('Моск') === $cities && count($calls) === $count, 'City cache avoids repeat external calls.');
$points = mahara_shipping_points(44);
shipping_verify(count($points) === 1 && $points[0]['code'] === 'MSK1' && $points[0]['cityCode'] === 44, 'Only active PVZ in selected city are listed.');
$count = count($calls); shipping_verify(mahara_shipping_points(44) === $points && count($calls) === $count, 'PVZ cache avoids repeat external calls.');
shipping_verify(count(array_filter($calls, static fn(array $call): bool => $call[1] === 'oauth/token')) === 1, 'OAuth token is reused.');

$product = mahara_content()['products'][0];
$items = [['id' => $product['id'], 'size' => $product['sizes'][0], 'qty' => 2]];
$quote = mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']);
shipping_verify($quote['amount'] === 34567 && $quote['tariffCode'] === 136 && $quote['periodMin'] === 2 && $quote['periodMax'] === 4 && $quote['currency'] === 'RUB' && $quote['estimated'] === true, 'Quote uses contract tariff to PVZ and integer kopecks.');
shipping_verify((bool)preg_match('/^[a-f0-9]{48}$/D', $quote['quoteId']) && $quote['point']['code'] === 'MSK1', 'Quote has unguessable ID and verified point.');
$lastCalc = array_values(array_filter($calls, static fn(array $call): bool => $call[1] === 'calculator/tarifflist'));
$expectedPackage = $GLOBALS['mahara_shipping_test_config']['packages_by_category'][$product['category']];
shipping_verify($lastCalc[0][2]['packages'] === [$expectedPackage, $expectedPackage], 'Each unit uses configured package in grams and cm.');
shipping_verify(!str_contains(json_encode($quote, JSON_THROW_ON_ERROR), 'test-only'), 'Quote never exposes account, password or OAuth token.');
$count = count($calls);
$delivery = mahara_shipping_validate(['quoteId' => $quote['quoteId'], 'city' => 'Подмена', 'point' => 'Подмена', 'address' => 'Подмена'], $items);
shipping_verify($delivery['city'] === 'Москва' && $delivery['point'] === 'MSK1' && $delivery['address'] === 'Тестовая улица, 1' && $delivery['shippingAmount'] === 34567 && $delivery['estimated'] === true, 'Order ignores handwritten destination and uses canonical server quote.');
shipping_verify(count($calls) === $count, 'Order validation never makes a network call.');
$changed = $items; $changed[0]['qty'] = 1;
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $quote['quoteId']], $changed), 'Quote cannot be reused for another cart.');
shipping_error(400, static fn() => mahara_shipping_validate(['city' => 'Москва', 'point' => 'MSK1', 'address' => 'fake'], $items), 'No payment accepted with unquoted PVZ.');
shipping_error(409, static fn() => mahara_shipping_quote(['items' => $items, 'pointCode' => 'UNKNOWN']), 'Unknown point is rejected.');
$GLOBALS['mahara_shipping_test_config']['origin_city_code'] = 137;
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $quote['quoteId']], $items), 'Sender settings invalidate old quote.');
$GLOBALS['mahara_shipping_test_config']['origin_city_code'] = 44;
mahara_query('UPDATE shipping_quotes SET expires_at=? WHERE id=?', [time() - 1, $quote['quoteId']]);
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $quote['quoteId']], $items), 'Expired quote rejected.');
$responseMode = 'unavailable';
shipping_error(409, static fn() => mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']), 'Out-of-contract tariffs rejected.');
$responseMode = 'malformed';
shipping_error(502, static fn() => mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']), 'Malformed provider response rejected.');
$estimatedSettings = $GLOBALS['mahara_shipping_test_config'];
$GLOBALS['mahara_shipping_test_config'] = ['enabled' => true, 'estimate_enabled' => false];
shipping_verify(mahara_shipping_public_config()['enabled'] && mahara_shipping_public_config()['estimateEnabled'] === false, 'Point-only requires no sender city, tariffs or packages.');
$GLOBALS['mahara_shipping_test_config']['estimate_enabled'] = 'false';
shipping_verify(!mahara_shipping_public_config()['enabled'], 'A string cannot select point-only mode.');
$GLOBALS['mahara_shipping_test_config']['estimate_enabled'] = false;
$originalPassword = $GLOBALS['mahara_shipping_test_secrets']['password']; $GLOBALS['mahara_shipping_test_secrets']['password'] = '';
shipping_verify(!mahara_shipping_public_config()['enabled'], 'Point-only still requires private API credentials.'); $GLOBALS['mahara_shipping_test_secrets']['password'] = $originalPassword;
$calculatorCalls = count(array_filter($calls, static fn(array $call): bool => $call[1] === 'calculator/tarifflist')); $beforePoint = count($calls);
$pointQuote = mahara_shipping_quote(['items' => $items, 'pointCode' => 'POINT_ONLY']);
shipping_verify($pointQuote['estimated'] === false && $pointQuote['amount'] === null && $pointQuote['tariffCode'] === null && $pointQuote['periodMin'] === null && $pointQuote['periodMax'] === null && $pointQuote['currency'] === 'RUB', 'Point-only DTO has explicit null price, tariff and dates, never a fake zero.');
shipping_verify(count($calls) === $beforePoint + 1 && $calls[array_key_last($calls)][0] === 'GET' && $calls[array_key_last($calls)][1] === 'deliverypoints' && $calls[array_key_last($calls)][2]['code'] === 'POINT_ONLY', 'Point-only snapshot comes from an actual provider PVZ lookup.');
shipping_verify(count(array_filter($calls, static fn(array $call): bool => $call[1] === 'calculator/tarifflist')) === $calculatorCalls, 'Point-only never invokes calculator, even with malformed calculator response fixture.');
$stored = mahara_query('SELECT * FROM shipping_quotes WHERE id=?', [$pointQuote['quoteId']])->fetch();
shipping_verify(json_decode($stored['quote_json'], true) === $pointQuote && (int)$stored['expires_at'] >= time() + 898 && (int)$stored['expires_at'] <= time() + 900, 'Verified snapshot is persisted for fifteen minutes.');
$count = count($calls); $selected = mahara_shipping_validate(['quoteId' => $pointQuote['quoteId'], 'city' => 'Подмена', 'point' => 'Подмена', 'address' => 'Подмена'], $items);
shipping_verify($selected === ['city' => 'Москва', 'point' => 'POINT_ONLY', 'address' => 'Тестовая улица, 1', 'quoteId' => $pointQuote['quoteId'], 'shippingAmount' => null, 'tariffCode' => null, 'estimated' => false], 'Order destination is canonical server snapshot with unknown delivery amount.');
shipping_verify(count($calls) === $count, 'Point-only validation stays local under order transaction.');
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $changed), 'Point-only remains bound to cart quantities.');
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => str_repeat('f', 48)], $items), 'Forged confirmation IDs are rejected.');
shipping_error(400, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId'], 'shippingAmount' => 0], $items), 'Client cannot submit a fake shipping price.');
shipping_error(400, static fn() => mahara_shipping_quote(['items' => [['id' => $product['id'], 'size' => $product['sizes'][0], 'qty' => 0]], 'pointCode' => 'POINT_ONLY']), 'Point-only retains quantity validation.');
shipping_error(409, static fn() => mahara_shipping_quote(['items' => [['id' => 'not-in-catalog', 'size' => 'S', 'qty' => 1]], 'pointCode' => 'POINT_ONLY']), 'Skipping packages never bypasses catalog membership.');
foreach (['FOREIGN', 'DISABLED', 'LOCKER', 'UNKNOWN'] as $invalidPoint) shipping_error(409, static fn() => mahara_shipping_quote(['items' => $items, 'pointCode' => $invalidPoint]), 'Only actual handout RU PVZ can be confirmed.');
$GLOBALS['mahara_shipping_test_config'] = $estimatedSettings;
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $items), 'Point-only cannot be used after switching to estimates.');
$GLOBALS['mahara_shipping_test_config'] = ['enabled' => true, 'estimate_enabled' => false]; $GLOBALS['mahara_payments_test_config'] = ['delivery_mode' => 'fixed'];
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $items), 'Changed payment delivery mode invalidates confirmation.'); $GLOBALS['mahara_payments_test_config'] = ['delivery_mode' => 'cdek_receiver'];
foreach (['password', 'account'] as $field) {
    $old = $GLOBALS['mahara_shipping_test_secrets'][$field]; $GLOBALS['mahara_shipping_test_secrets'][$field] = 'changed-test-only';
    shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $items), 'Changed credentials invalidate confirmation without provider calls.'); $GLOBALS['mahara_shipping_test_secrets'][$field] = $old;
}
$GLOBALS['mahara_shipping_test_config']['origin_city_code'] = 137;
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $items), 'Changed settings invalidate point-only confirmation.'); unset($GLOBALS['mahara_shipping_test_config']['origin_city_code']);
foreach (['amount', 'tariffCode', 'periodMin', 'periodMax'] as $field) {
    $tampered = $pointQuote; $tampered[$field] = 0; mahara_query('UPDATE shipping_quotes SET quote_json=? WHERE id=?', [json_encode($tampered), $pointQuote['quoteId']]);
    shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $items), 'Malformed stored DTO cannot masquerade as point-only.');
}
$tampered = $pointQuote; unset($tampered['amount']); mahara_query('UPDATE shipping_quotes SET quote_json=? WHERE id=?', [json_encode($tampered), $pointQuote['quoteId']]);
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $items), 'Missing amount does not substitute for explicit null.');
mahara_query('UPDATE shipping_quotes SET quote_json=? WHERE id=?', [json_encode($pointQuote), $pointQuote['quoteId']]);
shipping_verify(mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $items)['shippingAmount'] === null, 'Genuine snapshot still validates without fake price.');
mahara_query('UPDATE shipping_quotes SET expires_at=? WHERE id=?', [time() - 1, $pointQuote['quoteId']]);
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pointQuote['quoteId']], $items), 'Expired point-only confirmation is rejected.');
shipping_verify(!str_contains(json_encode($pointQuote), 'test-only') && !str_contains($stored['quote_json'], 'test-only'), 'Snapshot never exposes credentials or OAuth token.');

// Prepaid calculation must be priced and remains bound to the exact cart/settings.
$GLOBALS['mahara_payments_test_config'] = ['delivery_mode' => 'cdek_prepaid'];
$beforePrepaid = count($calls);
shipping_verify(!mahara_shipping_public_config()['enabled'] && mahara_shipping_public_config()['mode'] === 'cdek_prepaid', 'Prepaid mode is advertised but disabled when only PVZ confirmation is configured.');
shipping_error(503, static fn() => mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']), 'Point-only cannot produce a payable prepaid quote');
shipping_verify(count($calls) === $beforePrepaid, 'Misconfigured prepaid calculation fails without calling CDEK.');
$boxes = ['S' => ['length' => 23, 'width' => 19, 'height' => 10], 'M' => ['length' => 33, 'width' => 25, 'height' => 15]];
$GLOBALS['mahara_shipping_test_config'] = [
    'packages_by_category' => ['tee' => ['weight' => 500] + $boxes['S'], 'hoodie' => ['weight' => 800] + $boxes['M']],
    'packing_mode' => 'single_box', 'packing_units_by_category' => ['tee' => 1, 'hoodie' => 2],
    // Deliberately put M first: the smallest suitable box should win regardless of rule order.
    'single_box_rules' => [
        ['capacity_units' => 4, 'box' => $boxes['M'], 'max_weight' => 5000, 'tare_weight' => 0],
        ['capacity_units' => 1, 'box' => $boxes['S'], 'max_weight' => 2000, 'tare_weight' => 0],
    ],
] + $estimatedSettings;
$responseMode = 'success';
shipping_verify(mahara_shipping_public_config()['enabled'] && mahara_shipping_public_config()['estimateEnabled'] === true, 'Prepaid mode enables only with actual calculator inputs configured.');
$validPacking = $GLOBALS['mahara_shipping_test_config'];
foreach ([['capacity_units' => 1], ['max_weight' => 899, 'tare_weight' => 100], ['tare_weight' => -1]] as $invalidRule) {
    $GLOBALS['mahara_shipping_test_config']['single_box_rules'][0] = $invalidRule + $validPacking['single_box_rules'][0];
    shipping_verify(!mahara_shipping_public_config()['enabled'], 'Prepaid setup requires valid packing rules and enough capacity and gross weight for at least one hoodie.');
}
$GLOBALS['mahara_shipping_test_config'] = $validPacking;
$catalogue = array_column(mahara_content()['products'], null, 'category');
$cart = static function (int $tees, int $hoodies) use ($catalogue): array {
    $lines = [];
    foreach (['tee' => $tees, 'hoodie' => $hoodies] as $category => $qty) {
        if ($qty) $lines[] = ['id' => $catalogue[$category]['id'], 'size' => $catalogue[$category]['sizes'][0], 'qty' => $qty];
    }
    return $lines;
};
foreach ([
    [1, 0, 'S', 500], [2, 0, 'M', 1000], [4, 0, 'M', 2000],
    [0, 1, 'M', 800], [0, 2, 'M', 1600], [1, 1, 'M', 1300], [2, 1, 'M', 1800],
] as [$tees, $hoodies, $box, $grams]) {
    $cartItems = $cart($tees, $hoodies);
    $boxQuote = mahara_shipping_quote(['items' => $cartItems, 'pointCode' => 'MSK1']);
    $calc = $calls[array_key_last($calls)];
    shipping_verify($calc[1] === 'calculator/tariff' && !array_key_exists('services', $calc[2]) && $calc[2]['packages'] == [['weight' => $grams] + $boxes[$box]],
        "CDEK receives a single $box box weighing $grams g for $tees tee(s) and $hoodies hoodie(s).");
    $snapshot = mahara_shipping_validate(['quoteId' => $boxQuote['quoteId']], $cartItems);
    shipping_verify($snapshot['shippingAmount'] === 34567 && $snapshot['package'] === $calc[2]['packages'][0], 'Checkout retains the price and the exact parcel sent to CDEK.');
    shipping_verify($boxQuote['amount'] === 34567 && $boxQuote['periodMin'] === 3 && $boxQuote['periodMax'] === 5 && !array_intersect(['packagingCode', 'packagingAmount'], array_keys($boxQuote + $snapshot)), 'Without a purchased box the detailed total and periods still apply, with no packaging fields.');
}
$responseMode = 'intercity';
$intercity = mahara_shipping_quote(['items' => $cart(1, 1), 'pointCode' => 'OTHER_CITY']);
shipping_verify($intercity['point']['cityCode'] === 137 && $intercity['point']['city'] === 'Санкт-Петербург', 'The selected PVZ sets the destination independently of the Moscow origin.');
$responseMode = 'success';
$beforeOversize = count($calls);
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][0]['tare_weight'] = 100;
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][0]['max_weight'] = 1700;
shipping_verify(mahara_shipping_packages($cart(0, 2)) == [['weight' => 1700] + $boxes['M']], 'Optional tare is added once per parcel, including at the gross weight limit.');
shipping_error(409, static fn() => mahara_shipping_packages($cart(2, 1)), 'Overweight mixed cart is rejected even when its volume fits');
$GLOBALS['mahara_shipping_test_config'] = $validPacking;
foreach ([[5, 0], [0, 3], [3, 1], [1, 2]] as [$tees, $hoodies]) {
    shipping_error(409, static fn() => mahara_shipping_quote(['items' => $cart($tees, $hoodies), 'pointCode' => 'MSK1']), 'An oversized cart cannot be split into extra boxes or quoted as one M');
}
shipping_verify(count($calls) === $beforeOversize, 'No provider requests for orders exceeding the configured capacity.');
$expectedPackage = $GLOBALS['mahara_shipping_test_config']['packages_by_category'][$product['category']];
$prepaidQuote = mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']);
$prepaidCalculations = array_values(array_filter($calls, static fn(array $call): bool => $call[1] === 'calculator/tarifflist'));
$prepaidPackages = $prepaidCalculations[array_key_last($prepaidCalculations)][2]['packages'];
shipping_verify(count($prepaidPackages) === 1 && $prepaidPackages[0] == ['weight' => $expectedPackage['weight'] * 2, 'length' => 33, 'width' => 25, 'height' => 15], 'Prepaid packs multiple fixture items into one configured box with their summed weight.');
$beforePrepaid = count($calls);
$prepaidDelivery = mahara_shipping_validate(['quoteId' => $prepaidQuote['quoteId']], $items);
shipping_verify($prepaidDelivery['shippingAmount'] === 34567 && $prepaidDelivery['estimated'] === true && $prepaidDelivery['tariffCode'] === 136, 'Prepaid validation returns the exact persisted kopeck amount and tariff.');
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $prepaidQuote['quoteId']], $changed), 'Prepaid quote remains cart-bound');
$GLOBALS['mahara_payments_test_config']['delivery_mode'] = 'cdek_receiver';
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $prepaidQuote['quoteId']], $items), 'Changing who pays delivery invalidates a new checkout quote');
$GLOBALS['mahara_payments_test_config']['delivery_mode'] = 'cdek_prepaid';
$GLOBALS['mahara_shipping_test_config']['origin_city_code'] = 137;
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $prepaidQuote['quoteId']], $items), 'Prepaid sender change invalidates its quote');
$GLOBALS['mahara_shipping_test_config']['origin_city_code'] = 44;
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][0]['box']['length'] = 34;
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $prepaidQuote['quoteId']], $items), 'Changing the selected box invalidates a saved prepaid price');
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][0]['box']['length'] = 33;
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][0]['max_weight'] = $expectedPackage['weight'] * 2 - 1;
shipping_error(409, static fn() => mahara_shipping_quote(['items' => $items, 'pointCode' => 'MSK1']), 'An overweight cart is never silently priced as a smaller package');
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][0]['max_weight'] = 5000;
foreach ([
    ['amount' => null], ['amount' => '34567'], ['amount' => -1], ['amount' => 10000001],
    ['quoteId' => str_repeat('f', 48)], ['currency' => 'USD'], ['expiresAt' => '2099-01-01T00:00:00Z'], ['point' => null],
    ['tariffCode' => 999], ['periodMin' => -1], ['periodMax' => 1], ['periodMax' => 366], ['estimated' => false],
    ['packagingCode' => 'CARTON_BOX_M', 'packagingAmount' => 10000],
] as $invalidFields) {
    $tampered = $invalidFields + $prepaidQuote;
    mahara_query('UPDATE shipping_quotes SET quote_json=? WHERE id=?', [json_encode($tampered), $prepaidQuote['quoteId']]);
    shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $prepaidQuote['quoteId']], $items), 'Malformed persisted prepaid quote field rejected: ' . array_key_first($invalidFields));
}
mahara_query('UPDATE shipping_quotes SET quote_json=? WHERE id=?', [json_encode($prepaidQuote), $prepaidQuote['quoteId']]);
shipping_verify(mahara_shipping_validate(['quoteId' => $prepaidQuote['quoteId']], $items)['shippingAmount'] === 34567, 'An intact prepaid snapshot still validates after rejected corrupt fixtures.');
mahara_query('UPDATE shipping_quotes SET expires_at=? WHERE id=?', [time() - 1, $prepaidQuote['quoteId']]);
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $prepaidQuote['quoteId']], $items), 'Expired prepaid quote is rejected');
shipping_verify(count($calls) === $beforePrepaid, 'All prepaid snapshot validation and rejection remains local.');
// The shop's M box holds four packing units, but only one hoodie regardless of colour.
$example = require dirname(__DIR__) . '/tools/cdek-prepaid.example.php';
$GLOBALS['mahara_shipping_test_config'] = $example;
foreach ([
    [1, 0, 23, 19, 10, 500], [4, 0, 33, 25, 15, 2000], [0, 1, 33, 25, 15, 800],
    [1, 1, 33, 25, 15, 1300], [2, 1, 33, 25, 15, 1800],
    [0, 2, 31, 25, 38, 1600], [1, 2, 31, 25, 38, 2100],
    [3, 2, 31, 25, 38, 3100], [4, 2, 31, 25, 38, 3600], [5, 2, 60, 35, 30, 4100],
    [0, 4, 31, 25, 38, 3200], [9, 0, 60, 35, 30, 4500], [0, 6, 60, 35, 30, 4800],
] as [$tees, $hoodies, $length, $width, $height, $weight]) {
    shipping_verify(mahara_shipping_packages($cart($tees, $hoodies)) == [compact('length', 'width', 'height', 'weight')], 'The preview selects one matching box for ' . $tees . ' tees and ' . $hoodies . ' hoodies.');
}
shipping_error(409, static fn() => mahara_shipping_packages($cart(1, 6)), 'A sample cart larger than XL is not quoted or split');
foreach ([[1, 0, 'CARTON_BOX_S_2_KILOS'], [1, 1, 'CARTON_BOX_M'], [0, 2, 'CARTON_BOX_L_12_KILOS'], [5, 2, 'CARTON_BOX_XL_18_KILOS']] as [$tees, $hoodies, $code]) {
    $sampleItems = $cart($tees, $hoodies);
    $sampleQuote = mahara_shipping_quote(['items' => $sampleItems, 'pointCode' => 'MSK1']);
    $detail = $calls[array_key_last($calls)];
    shipping_verify($detail[1] === 'calculator/tariff' && $detail[2]['services'] === [['code' => $code, 'parameter' => '1']], "The preview requests one $code box.");
    shipping_verify($sampleQuote['amount'] === 34567 && $sampleQuote['packagingCode'] === $code && $sampleQuote['packagingAmount'] === 10000, 'Only the matching service total is identified as packaging inside the final price.');
    $sampleDelivery = mahara_shipping_validate(['quoteId' => $sampleQuote['quoteId']], $sampleItems);
    shipping_verify($sampleDelivery['shippingAmount'] === 34567 && $sampleDelivery['packagingCode'] === $code && $sampleDelivery['packagingAmount'] === 10000, 'The saved quote retains the box breakdown without adding it to the provider total again.');
}

// A list price is never a fallback for an incomplete detailed quote.
$boxService = ['code' => 'CARTON_BOX_M', 'total_sum' => 100];
$validTariff = $tariffReply + ['services' => [$boxService]];
$invalidTariffs = [];
foreach (['total_sum', 'currency', 'period_min', 'period_max', 'services'] as $missingField) {
    $invalidTariffs['missing ' . $missingField] = array_diff_key($validTariff, [$missingField => true]);
}
foreach ([
    ['total_sum' => '345.67'], ['total_sum' => -1], ['total_sum' => 100001], ['currency' => 'USD'],
    ['period_min' => -1], ['period_max' => 2], ['period_max' => '5'], ['period_max' => 366],
    ['services' => []], ['services' => 'bad'], ['services' => [['code' => 'INSURANCE', 'total_sum' => 100]]],
    ['services' => [['code' => 'CARTON_BOX_M', 'sum' => 100]]],
    ['services' => [['code' => 'CARTON_BOX_L_12_KILOS', 'total_sum' => 100]]], ['services' => [$boxService, $boxService]],
] as $badFields) $invalidTariffs[json_encode($badFields)] = $badFields + $validTariff;
foreach ([-1, '100', 345.68] as $boxPrice) {
    $invalidTariffs['box price ' . json_encode($boxPrice)] = ['services' => [['total_sum' => $boxPrice] + $boxService]] + $validTariff;
}
$quoteCount = (int)mahara_query('SELECT COUNT(*) FROM shipping_quotes')->fetchColumn();
foreach ($invalidTariffs as $reason => $tariffOverride) {
    shipping_error(502, static fn() => mahara_shipping_quote(['items' => $cart(0, 1), 'pointCode' => 'MSK1']), 'Unusable detailed tariff rejected: ' . $reason);
}
$tariffOverride = null;
shipping_verify((int)mahara_query('SELECT COUNT(*) FROM shipping_quotes')->fetchColumn() === $quoteCount, 'Rejected detailed tariffs do not issue payable quotes.');
$colours = [['id' => 'hoodie-black', 'size' => 'M', 'qty' => 1], ['id' => 'hoodie-green', 'size' => 'L', 'qty' => 1]];
$pairQuote = mahara_shipping_quote(['items' => $colours, 'pointCode' => 'MSK1']);
$pairDelivery = mahara_shipping_validate(['quoteId' => $pairQuote['quoteId']], array_reverse($colours));
shipping_verify($pairDelivery['package'] == ['weight' => 1600, 'length' => 31, 'width' => 25, 'height' => 38], 'The hoodie limit counts units across different SKUs and sizes in either cart order.');
$singleQuote = mahara_shipping_quote(['items' => $cart(0, 1), 'pointCode' => 'MSK1']);
$beforeRuleChange = count($calls);
foreach ([['packagingCode' => 'CARTON_BOX_S_2_KILOS'], ['packagingAmount' => null], ['packagingAmount' => -1], ['packagingAmount' => 34568]] as $invalidBox) {
    mahara_query('UPDATE shipping_quotes SET quote_json=? WHERE id=?', [json_encode($invalidBox + $singleQuote), $singleQuote['quoteId']]);
    shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $singleQuote['quoteId']], $cart(0, 1)), 'Reject corrupted stored box data before charging');
}
mahara_query('UPDATE shipping_quotes SET quote_json=? WHERE id=?', [json_encode($singleQuote), $singleQuote['quoteId']]);
$mIndex = array_search('M', array_column($example['single_box_rules'], 'size'), true);
shipping_verify($mIndex !== false && $example['single_box_rules'][$mIndex]['capacity_units'] === 4 && $example['single_box_rules'][$mIndex]['max_by_category'] === ['hoodie' => 1], 'Only hoodies have an extra limit in the four-unit M box.');
foreach ([null, 'INSURANCE', 'CARTON_BOX_UNKNOWN', 'CARTON_BOX_L_12_KILOS'] as $badService) {
    $GLOBALS['mahara_shipping_test_config']['single_box_rules'][$mIndex]['cdek_service'] = $badService;
    shipping_verify(!mahara_shipping_public_config()['enabled'], 'The M box must use the matching service code if configured.');
    shipping_error(503, static fn() => mahara_shipping_quote(['items' => $cart(0, 1), 'pointCode' => 'MSK1']), 'Invalid service codes block the calculator before any provider request');
}
unset($GLOBALS['mahara_shipping_test_config']['single_box_rules'][$mIndex]['cdek_service']);
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $singleQuote['quoteId']], $cart(0, 1)), 'Switching to the shop’s own box invalidates a CDEK packaging charge for the same dimensions');
$GLOBALS['mahara_shipping_test_config'] = $example;
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][$mIndex]['max_by_category'] = ['hoodie' => 2];
shipping_verify(mahara_shipping_packages($colours) == [['weight' => 1600] + $boxes['M']], 'Relaxing the M limit allows two hoodies in that box.');
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $pairQuote['quoteId']], $colours), 'The previously selected L box becomes stale after changing hoodie capacity');
shipping_error(409, static fn() => mahara_shipping_validate(['quoteId' => $singleQuote['quoteId']], $cart(0, 1)), 'The stored settings also invalidate a quote whose parcel dimensions did not change');
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][$mIndex]['max_by_category'] = ['hoodie' => 0, 'tee' => 50];
shipping_verify(mahara_shipping_public_config()['enabled'] && mahara_shipping_packages($cart(0, 1)) == [['weight' => 800, 'length' => 31, 'width' => 25, 'height' => 38]], 'A zero category limit excludes hoodies from M while L remains available.');
shipping_verify(mahara_shipping_packages($cart(4, 0)) == [['weight' => 2000] + $boxes['M']], 'The upper category limit is accepted without changing the box volume.');
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][$mIndex]['max_by_category'] = ['tee' => 1];
shipping_verify(mahara_shipping_packages($cart(2, 0)) == [['weight' => 1000, 'length' => 31, 'width' => 25, 'height' => 38]], 'A tee limit also counts multiple units on one cart line.');
foreach ([null, 'hoodie', [1], ['other' => 1], ['hoodie' => -1], ['tee' => 51], ['hoodie' => '1'], ['tee' => 1.5], ['hoodie' => true]] as $invalidLimits) {
    $GLOBALS['mahara_shipping_test_config']['single_box_rules'][$mIndex]['max_by_category'] = $invalidLimits;
    shipping_verify(!mahara_shipping_public_config()['enabled'], 'Invalid category limits disable calculation: ' . json_encode($invalidLimits));
}
$GLOBALS['mahara_shipping_test_config'] = $validPacking;
$GLOBALS['mahara_shipping_test_config']['single_box_rules'][0]['max_by_category'] = ['hoodie' => 0];
shipping_verify(!mahara_shipping_public_config()['enabled'], 'Shipping cannot activate when no box accepts a single hoodie.');
shipping_verify(count($calls) === $beforeRuleChange, 'Rule validation and stale quote checks never contact the carrier.');
shipping_verify(!mahara_query("SELECT name FROM sqlite_master WHERE name IN ('checkout_orders','checkout_reservations','inventory_balances','inventory_movements')")->fetch(), 'Point selection never creates orders, reservations or stock.');
foreach (['point', 'estimate', 'prepaid-point', 'prepaid-estimate'] as $statusMode) {
    $process = proc_open([PHP_BINARY, __FILE__, '--status-fixture', $statusMode], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__), null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start status fixture.');
    fclose($pipes[0]); $body = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    shipping_verify(proc_close($process) === 0 && $errors === '', 'Readiness runs only against isolated fixture settings.'); $report = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
    shipping_verify($report['shippingEstimateEnabled'] === in_array($statusMode, ['estimate', 'prepaid-estimate'], true) && $report['shippingEnabled'] === ($statusMode === 'point'), 'Readiness distinguishes receiver point-only from prepaid and missing calculator settings.');
    $missing = implode(' ', $report['missing']);
    if ($statusMode === 'point') shipping_verify(!str_contains($missing, 'вес и размеры'), 'Receiver point-only readiness never falsely requires estimate inputs.');
    else shipping_verify(str_contains($missing, 'СДЭК'), 'Missing prepaid/estimate prerequisites remain explicit in readiness.');
}
echo 'Shipping checks passed: ' . $checks . PHP_EOL;
