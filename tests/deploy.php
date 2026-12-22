<?php
declare(strict_types=1);

require dirname(__DIR__).'/tools/deploy/pull.php';

function rejects(callable $fn, string $contains): void {
    try { $fn(); }
    catch (Throwable $e) {
        if (str_contains($e->getMessage(), $contains)) return;
        throw $e;
    }
    throw new RuntimeException("Expected $contains");
}
$base = sys_get_temp_dir().'/mahara-'.bin2hex(random_bytes(6));
mkdir($base, 0700);
$root = "$base/incoming";
$site = "$root/store";
$src = "$root/package/site";
try {
    put("$site/index.php", 'v1');
    put("$site/old.js", 'obsolete');
    put("$site/server/config.local.php", 'private');
    put("$site/photo.jpg", 'user');
    $meta = ['commit'=>str_repeat('a',40), 'run'=>1, 'attempt'=>1];
    $m = $meta;
    foreach (['index.php','.htaccess','.user.ini','server/app.php','server/templates/index.html.php',
              'server/templates/checkout.html.php','server/release.json','checkout.js','server/payments.php','server/shipping.php'] as $name) {
        $contents = $name === 'server/release.json' ? json_encode($meta) : 'v2';
        put("$src/$name", $contents);
        $m['files'][$name] = hash('sha256', $contents);
    }
    $pair = sodium_crypto_sign_keypair();
    $key = base64_encode(sodium_crypto_sign_publickey($pair));
    put("$root/package/manifest.json", json_encode($m));
    put("$root/package/manifest.sig", base64_encode(sodium_crypto_sign_detached(json_encode($m), sodium_crypto_sign_secretkey($pair))));
    ensure(verifyRelease("$root/package", $key) === $m, 'Validation');
    rejects(fn()=>verifyRelease("$root/package", base64_encode(random_bytes(32))), 'Invalid release signature');
    put("$src/index.php", 'changed');
    rejects(fn()=>verifyRelease("$root/package", $key), 'Checksum');
    put("$src/index.php", 'v2');
    foreach (['../data/file','server/config.local.php','server/../tools/a.php','server/.env','data/shop.sqlite','uploads/photo.jpg'] as $name) {
        rejects(fn()=>checkedPath($site,$name), 'Invalid release path');
    }
    $old = ['index.php'=>hash('sha256','v1'),'old.js'=>hash('sha256','obsolete')];
    $changes = planChanges($site, $old, $m['files']);
    rejects(fn()=>planChanges($site, ['index.php'=>'wrong'], $m['files']), 'Unmanaged change');
    rejects(fn()=>installRelease($site, $root, $src, $m, $changes, fn()=>throw new RuntimeException('bad HTTP')), 'bad HTTP');
    ensure(planChanges($site, $old, $old) === [] && !file_exists("$site/checkout.js") && !file_exists("$root/state.json"), 'Rollback');
    installRelease($site, $root, $src, $m, $changes, fn()=>true);
    ensure(planChanges($site, $m['files'], $m['files']) === [] && !file_exists("$site/old.js"), 'Update');
    ensure(file_get_contents("$site/server/config.local.php")==='private' && file_get_contents("$site/photo.jpg")==='user', 'Private data');
    ensure(!file_exists("$root/pending.json") && jsonFile("$root/state.json")['commit'] === $m['commit'], 'Journal');
    echo "PASS: signed deployment, integrity checks, drift, rollback, private data and successful install\n";
} finally {
    cleanTree($base,$root);
    rmdir($base);
}
