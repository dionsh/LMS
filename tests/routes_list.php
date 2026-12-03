<?php

declare(strict_types=1);

/*
 * Every route of app/routes.php, one per line — methods, pattern and
 * middleware, tab-separated — for the authorization sweep of
 * tests/security_test.sh. The router's table is read by reflection, so the
 * application needs no hook for it. The router is built as public/index.php
 * builds it. With "production", the routes as the live server would have them.
 *
 *   php tests/routes_list.php [production]
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Router;
use App\Middleware\Authenticate;
use App\Middleware\EnsurePasswordChanged;
use App\Middleware\GuestOnly;
use App\Middleware\RequireRole;
use App\Middleware\VerifyCsrf;

if (($argv[1] ?? '') === 'production') {
    $items = (new ReflectionProperty(Config::class, 'items'))->getValue();
    $items['app']['env'] = 'production';
    Config::load($items);
}

$router = new Router([
    'csrf'             => VerifyCsrf::class,
    'auth'             => Authenticate::class,
    'guest'            => GuestOnly::class,
    'role'             => RequireRole::class,
    'password.changed' => EnsurePasswordChanged::class,
]);

require ROOT_PATH . '/app/routes.php';

foreach ((new ReflectionProperty(Router::class, 'routes'))->getValue($router) as $route) {
    printf(
        "%s\t%s\t%s\n",
        implode(',', array_values(array_diff($route['methods'], ['HEAD']))),
        $route['pattern'],
        implode(',', $route['middleware']) ?: '-',
    );
}
