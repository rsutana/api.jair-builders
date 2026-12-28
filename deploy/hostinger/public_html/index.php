<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/** Laravel, its .env and the backups live next to public_html, where no address reaches them. */
$ims = dirname(__DIR__).'/ims-app';

if (file_exists($maintenance = $ims.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $ims.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $ims.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
