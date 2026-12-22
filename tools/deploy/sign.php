<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('GITHUB_REF') !== 'refs/heads/main') exit(1);
require __DIR__ . '/pull.php';
$dir = realpath($argv[1]);
$meta = ['commit' => getenv('GITHUB_SHA'), 'run' => (int)getenv('GITHUB_RUN_ID'), 'attempt' => (int)getenv('GITHUB_RUN_ATTEMPT')];
put("$dir/site/server/release.json", json_encode($meta, JSON_THROW_ON_ERROR)."\n", 0644);
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dir/site", FilesystemIterator::SKIP_DOTS)) as $file) {
    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen("$dir/site/")));
    $files[$relative] = hash_file('sha256', $file->getPathname());
}
ksort($files);
$data = json_encode($meta + ['files' => $files], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
$pair = sodium_crypto_sign_seed_keypair(base64_decode(getenv('REG_RELEASE_SEED'), true));
put("$dir/manifest.json", $data, 0644);
put("$dir/manifest.sig", base64_encode(sodium_crypto_sign_detached($data, sodium_crypto_sign_secretkey($pair))), 0644);
verifyRelease($dir, trim(file_get_contents(__DIR__.'/release.pub')));
