<?php
declare(strict_types=1);

// Install a pinned copy outside the document root. This is not part of the site.
if (PHP_SAPI !== 'cli') exit(1);

const REPOSITORY = 'https://github.com/valera1532/mahara.git';
const BRANCH = 'codex/reg-release';
const ORIGIN = 'https://maharussia.ru';

function ensure(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}

function put(string $path, string $data, int $mode = 0600): void {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        $mask = umask($mode === 0644 ? 0022 : 0077);
        try { mkdir($dir, 0755, true); } finally { umask($mask); }
    }
    $temp = tempnam($dir, '.reg-');
    try {
        ensure(realpath(dirname($temp)) === realpath($dir) && file_put_contents($temp, $data) === strlen($data), 'Write failed');
        chmod($temp, $mode);
        ensure(rename($temp, $path), 'Rename failed');
    } finally {
        if (is_file($temp)) unlink($temp);
    }
}

function jsonFile(string $file): array {
    return json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
}

function checkedPath(string $root, string $name): string {
    ensure(preg_match('~^(?:\.htaccess|\.user\.ini|assets/vendor/swiper/LICENSE|(?:(?:assets|server|tools)/(?:[A-Za-z0-9_-]+/)*)?[A-Za-z0-9_-][A-Za-z0-9_.-]*\.[A-Za-z0-9]+)$~D', $name) === 1
        && !str_contains($name, '..') && !str_contains(strtolower($name), 'config.local')
        && !preg_match('~\.(?:sqlite|db|env|bak|log|html)$~iD', $name), 'Invalid release path');
    $path = $root;
    foreach (explode('/', $name) as $part) {
        $path .= '/'.$part;
        ensure(!is_link($path), "Symlink in $name");
    }
    ensure(!file_exists($path) || is_file($path), "Non-file at $name");
    return $path;
}

function verifyRelease(string $dir, string $key): array {
    $bytes = file_get_contents("$dir/manifest.json");
    ensure(sodium_crypto_sign_verify_detached(base64_decode(file_get_contents("$dir/manifest.sig"), true),
        $bytes, base64_decode($key, true)), 'Invalid release signature');
    $m = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
    ensure(preg_match('/^[0-9a-f]{40}$/D', $m['commit']) === 1 && is_int($m['run']) && $m['run'] > 0
        && is_int($m['attempt']) && $m['attempt'] > 0, 'Invalid release metadata');
    foreach (['index.php','.htaccess','.user.ini','server/app.php','server/templates/index.html.php',
              'server/templates/checkout.html.php','server/release.json','checkout.js','server/payments.php','server/shipping.php'] as $name) {
        ensure(isset($m['files'][$name]), "Missing $name");
    }
    ensure(!is_link("$dir/site") && is_dir("$dir/site"), 'Bad site directory');
    foreach ($m['files'] as $name => $hash) {
        $path = checkedPath("$dir/site", $name);
        ensure(is_file($path) && hash_file('sha256', $path) === $hash, "Checksum mismatch at $name");
        if (str_ends_with($name, '.php')) token_get_all(file_get_contents($path), TOKEN_PARSE);
    }
    $meta = jsonFile("$dir/site/server/release.json");
    ensure($meta === array_diff_key($m, ['files'=>1]), 'Metadata mismatch');
    return $m;
}

function digestAt(string $path): ?string {
    return is_file($path) ? hash_file('sha256', $path) : null;
}

// Never delete untracked files. A previously managed path must still match its last release.
function planChanges(string $site, array $old, array $new): array {
    $changes = [];
    foreach ($new + $old as $name => $_) {
        $path = checkedPath($site, $name);
        $before = digestAt($path);
        $after = $new[$name] ?? null;
        if ($before === $after) continue;
        ensure(!$old || $before === ($old[$name] ?? null), "Unmanaged change at $name");
        $changes[$name] = ['before'=>$before, 'after'=>$after, 'mode'=>$before === null ? 0644 : fileperms($path) & 0777];
    }
    return $changes;
}

function restore(string $site, string $backup, array $changes): void {
    foreach (array_reverse($changes, true) as $name => $change) {
        $path = checkedPath($site, $name);
        $now = digestAt($path);
        if ($now === $change['before']) continue;
        ensure($now === $change['after'], "Concurrent write at $name");
        if ($change['before'] === null) unlink($path);
        else {
            $bytes = file_get_contents("$backup/$name");
            ensure(hash('sha256', $bytes) === $change['before'], "Backup mismatch at $name");
            put($path, $bytes, $change['mode']);
        }
    }
}

function recover(string $site, string $base): void {
    if (!is_file("$base/pending.json")) return;
    $pending = jsonFile("$base/pending.json");
    $backup = $base.'/'.$pending['id'];
    if (!is_file("$base/state.json") || jsonFile("$base/state.json")['id'] !== $pending['id']) {
        restore($site, $backup, $pending['changes']);
    }
    unlink("$base/pending.json");
}

function installRelease(string $site, string $base, string $source, array $manifest, array $changes, callable $health): void {
    $id = 'backup-'.$manifest['run'].'-'.$manifest['attempt'].'-'.bin2hex(random_bytes(5));
    $backup = "$base/$id";
    mkdir($backup, 0700);
    foreach ($changes as $name => $change) {
        if ($change['before'] === null) continue;
        put("$backup/$name", file_get_contents(checkedPath($site, $name)));
        ensure(digestAt("$backup/$name") === $change['before'], "Backup failed at $name");
    }
    $journal = json_encode(['id'=>$id, 'changes'=>$changes], JSON_THROW_ON_ERROR);
    put("$backup/changes.json", $journal);
    put("$base/pending.json", $journal);
    try {
        foreach ($changes as $name => $change) {
            $path = checkedPath($site, $name);
            ensure(digestAt($path) === $change['before'], "Concurrent write at $name");
            if ($change['after'] === null) unlink($path);
            else put($path, file_get_contents(checkedPath($source, $name)), $change['mode']);
            ensure(digestAt($path) === $change['after'], "Installed checksum mismatch at $name");
        }
        $health($manifest);
        put("$base/state.json", json_encode(['id'=>$id]+$manifest, JSON_THROW_ON_ERROR));
    } finally {
        recover($site, $base);
    }
}

function readSite(string $path): string {
    $ch = curl_init(ORIGIN.$path.'?check='.bin2hex(random_bytes(6)));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>4, CURLOPT_TIMEOUT=>8]);
    $body = curl_exec($ch);
    ensure(is_string($body) && strlen($body)>0 && curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200, "HTTP error at $path");
    return $body;
}

function smoke(array $manifest): void {
    // Allow time for web PHP workers to revalidate their opcode caches.
    for ($i=0; $i<5; $i++) {
        try {
            $meta = json_decode(readSite('/api/release'), true);
            foreach (['commit','run','attempt'] as $key) ensure(($meta[$key] ?? null) === $manifest[$key], 'Old release');
            foreach (['/','/catalog.html','/checkout.html'] as $path) {
                ensure(str_contains(strtolower(readSite($path)), '</html>'), "Invalid page $path");
            }
            $payment = json_decode(readSite('/api/checkout/config'), true);
            $shipping = json_decode(readSite('/api/shipping/config'), true);
            ensure(($payment['enabled'] ?? false) && ($payment['delivery']['mode'] ?? '') === 'cdek_prepaid'
                && ($shipping['enabled'] ?? false) && ($shipping['estimateEnabled'] ?? false), 'Store not ready');
            return;
        } catch (Throwable $e) {
            if ($i === 4) throw $e;
            sleep(3);
        }
    }
}

function cleanTree(string $base, string $dir): void {
    ensure(dirname($dir) === $base && preg_match('/^(?:incoming|backup-[0-9]+-[0-9]+-[a-f0-9]{10})$/D', basename($dir))
        && !is_link($dir) && is_dir($dir), 'Unsafe cleanup');
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $file) {
        if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($dir);
}

function remoteHeads(): array {
    exec('timeout 30 git ls-remote '.REPOSITORY.' refs/heads/main refs/heads/'.BRANCH, $rows, $status);
    ensure($status === 0, 'Git lookup failed');
    $heads = [];
    foreach ($rows as $row) {
        [$sha,$ref] = explode("\t", $row);
        $heads[$ref] = $sha;
    }
    return [$heads['refs/heads/main'], $heads['refs/heads/'.BRANCH]];
}

function pull(string $mode): void {
    $base = __DIR__;
    $site = dirname($base).'/www/maharussia.ru';
    ensure(realpath($site) === $site && is_file("$site/server/config.local.php") && (fileperms($base)&0777) === 0700, 'Check installation paths');
    $lock = fopen("$base/lock", 'c');
    if (!flock($lock, LOCK_EX|LOCK_NB)) return;
    recover($site, $base);
    $old = is_file("$base/state.json") ? jsonFile("$base/state.json") : [];
    putenv('GIT_TERMINAL_PROMPT=0');
    [$main,$head] = remoteHeads();
    if (($old['head'] ?? '') === $head) return;
    $src = "$base/incoming";
    if (is_dir($src)) cleanTree($base, $src);
    exec('timeout 90 git clone -q --depth=1 --single-branch --no-tags --branch '.BRANCH.' '.REPOSITORY.' '.escapeshellarg($src), $out, $status);
    ensure($status === 0, 'Clone failed');
    exec('git -C '.escapeshellarg($src).' rev-parse HEAD', $rev, $status);
    ensure($status === 0 && ($rev[0] ?? '') === $head, 'Unexpected branch tip');
    $m = verifyRelease($src, trim(file_get_contents("$base/release.pub")));
    ensure($main === $m['commit'], 'Waiting for the current main build');
    ensure(!$old || [$m['run'],$m['attempt']] > [$old['run'],$old['attempt']], 'Outdated build');
    $changes = planChanges($site, $old['files'] ?? [], $m['files']);
    $plan = hash('sha256', json_encode([$head, $changes], JSON_THROW_ON_ERROR));
    if ($mode === '--plan') {
        echo "plan=$plan\n";
        foreach ($changes as $name=>$change) {
            $same = $change['before'] && hash('sha256', str_replace("\r\n","\n",file_get_contents("$site/$name"))) === $change['after'];
            if (!$same) echo $name.' '.($change['before'] ?? 'new')."\n";
        }
        return;
    }
    ensure($old ? $mode === '--pull' : $mode === '--init='.$plan, 'Initial plan approval required');
    ensure(remoteHeads() === [$main,$head], 'Newer release detected');
    installRelease($site, $base, "$src/site", ['head'=>$head]+$m, $changes, 'smoke');
    echo "Deployed ".$m['commit'].' files='.count($changes)."\n";
    cleanTree($base, $src);
    $backups = glob("$base/backup-*", GLOB_ONLYDIR);
    usort($backups, fn($a,$b)=>filemtime($b)<=>filemtime($a));
    foreach (array_slice($backups,5) as $dir) cleanTree($base,$dir);
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    umask(0077);
    set_error_handler(static function(int $code, string $message): never { throw new RuntimeException($message); });
    try { pull($argv[1] ?? '--plan'); }
    catch (Throwable $e) { fwrite(STDERR, date('c').' '.$e->getMessage()."\n"); exit(1); }
}
