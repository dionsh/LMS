<?php

declare(strict_types=1);

/*
 * The parts of the hosting (T26) that run without a host, for
 * tests/hosting_test.sh: what the environment sets in the configuration,
 * and HTTPS, the visitor's address and the demo notice behind a proxy.
 * It prints one "name=value" line per fact; the bash test compares them.
 *
 *   php tests/hosting_checks.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Request;
use App\Core\SecurityHeaders;

$show = static function (string $name, mixed $value): void {
    echo $name . '=' . (is_bool($value) ? ($value ? 'true' : 'false') : (is_scalar($value) ? (string) $value : json_encode($value))) . "\n";
};

// What the environment set (the bash test runs this with chosen variables)
foreach (['app.env', 'app.url', 'app.trusted_proxy', 'app.demo_notice', 'app.log', 'db.host', 'db.port', 'db.name', 'db.user',
          'db.ssl_ca', 'ai.key', 'ai.model', 'ai.fallback_models', 'ai.daily_limit'] as $key) {
    $show($key, Config::get($key));
}
$show('db.pass.set', (string) Config::get('db.pass') !== '');

// A request as a proxy forwards it: HTTP from the proxy, HTTPS and the visitor in headers
$_SERVER['HTTPS'] = '';
$_SERVER['SERVER_PORT'] = '10000';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
$server = [
    'REMOTE_ADDR'          => '10.1.2.3',
    'HTTP_X_FORWARDED_FOR' => getenv('TEST_FORWARDED_FOR') ?: '203.0.113.7, 10.0.0.1',
];
if (getenv('TEST_CF_IP')) {
    $server['HTTP_CF_CONNECTING_IP'] = getenv('TEST_CF_IP');
}
$request = Request::create('GET', '/', [], [], [], $server);
$show('https', is_https());
$show('ip', $request->ip());

$headers = SecurityHeaders::all();
$show('hsts', isset($headers['Strict-Transport-Security']));
$show('robots', $headers['X-Robots-Tag'] ?? 'none');
