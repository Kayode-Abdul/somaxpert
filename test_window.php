<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

$start = microtime(true);
\Native\Laravel\Facades\Window::open()->title('Test');
echo "Window opened in " . (microtime(true) - $start) . "s\n";
