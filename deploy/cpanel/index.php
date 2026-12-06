<?php

$root = dirname(__DIR__).'/gamestore';

if (!is_file($root.'/.env')) {
    header('Location: /install.php', true, 302);
    exit;
}

define('LARAVEL_START', microtime(true));

if (is_file($maintenance = $root.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Illuminate\Http\Request::capture());
