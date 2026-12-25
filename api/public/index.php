<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Na hospedagem só existe a área pública, então a API fica em uma subpasta trancada.
$sistema = __DIR__.'/sistema';

require $sistema.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $sistema.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
