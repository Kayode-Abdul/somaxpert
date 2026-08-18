<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$email = 'admin@apexlabs.com';
$password = 'password';
$syncUrl = 'https://labcheck.wandgits.com.ng/api/sync';

try {
    $response = \Illuminate\Support\Facades\Http::withoutVerifying()->timeout(60)->post("{$syncUrl}/login", [
        'email' => $email,
        'password' => $password,
    ]);

    if ($response->successful() && $response->json('status') === 'success') {
        echo "Success!\n";
    } else {
        echo "Failed: " . $response->body() . "\n";
    }
} catch (\Exception $e) {
    echo "Exception: " . $e->getMessage() . "\n";
}
