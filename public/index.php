<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Dukungan akses transparan root .htaccess pada subdirektori (tanpa /public/ di URL browser)
if (isset($_SERVER['SCRIPT_NAME'], $_SERVER['REQUEST_URI'])) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
    $requestPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

    if (str_ends_with($scriptName, '/public/index.php')) {
        $appPrefix = substr($scriptName, 0, -strlen('/public/index.php'));
        if ($appPrefix !== '' && str_starts_with($requestPath, $appPrefix) && ! str_starts_with($requestPath, $appPrefix.'/public')) {
            $_SERVER['SCRIPT_NAME'] = $appPrefix.'/index.php';
            $_SERVER['PHP_SELF'] = $appPrefix.'/index.php';
        }
    }
}

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
