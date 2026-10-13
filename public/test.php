<?php
$start = microtime(true);
require __DIR__.'/../vendor/autoload.php';
echo "Autoload: " . (microtime(true) - $start) . "\n";

$start = microtime(true);
$app = require_once __DIR__.'/../bootstrap/app.php';
echo "Bootstrap: " . (microtime(true) - $start) . "\n";

$start = microtime(true);
$request = Illuminate\Http\Request::capture();
$response = $app->handleRequest($request);
echo "Handle: " . (microtime(true) - $start) . "\n";
