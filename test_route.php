<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

$request = Illuminate\Http\Request::create(
    '/', 'GET'
);

$start = microtime(true);
$response = $kernel->handle($request);
echo "Response generated in " . (microtime(true) - $start) . "s\n";
echo "Status: " . $response->getStatusCode() . "\n";
