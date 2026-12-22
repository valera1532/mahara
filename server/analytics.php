<?php
declare(strict_types=1);

function mahara_analytics_ids(array $config): array
{
    $settings = $config['analytics'] ?? [];
    if (!is_array($settings)) return [];
    if (array_key_exists('yandex_counter_id', $settings)) {
        $id = $settings['yandex_counter_id'];
        if (!is_string($id) && !is_int($id)) return [];
        $id = trim((string) $id);
        return preg_match('/^[1-9][0-9]{0,14}$/D', $id) ? ['yandex' => $id] : [];
    }

    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    return in_array($host, ['maharussia.ru', 'www.maharussia.ru', 'maharussia.ru:443', 'www.maharussia.ru:443'], true)
        ? ['yandex' => '114674420'] : [];
}

function mahara_content_security_policy(bool $yandex = false): string
{
    $scriptSources = $yandex ? "'self' https://mc.yandex.ru https://yastatic.net" : "'self'";
    $connectSources = $yandex ? "'self' https://mc.yandex.ru" : "'self'";
    $imageSources = $yandex ? "'self' data: blob: https://mc.yandex.ru" : "'self' data: blob:";
    return "default-src 'self'; script-src $scriptSources; style-src 'self' 'unsafe-inline'; img-src $imageSources; font-src 'self'; connect-src $connectSources; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";
}

function mahara_send_storefront(string $html, string $method): never
{
    $ids = mahara_analytics_ids(mahara_config());
    if (isset($ids['yandex'])) {
        header('Content-Security-Policy: ' . mahara_content_security_policy(true));
        $assets = '<link rel="stylesheet" href="/assets/analytics.css">' . "\n"
            . '<script defer src="/assets/analytics.js" data-yandex="' . $ids['yandex'] . '"></script>';
        $html = str_replace('</head>', $assets . "\n</head>", $html);
        $footer = '<div class="container site-footer__bottom">';
        $settingsButton = '<button type="button" id="analytics-settings" data-analytics-settings>Настройки статистики</button>';
        $html = str_replace($footer, $footer . $settingsButton, $html);
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    if ($method !== 'HEAD') echo $html;
    exit;
}
