<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$email = 'admin@apexlabs.com';
$password = 'password';
$syncUrl = 'https://labcheck.wandgits.com.ng/api/sync';

try {
    $response = \Illuminate\Support\Facades\Http::timeout(15)->post("{$syncUrl}/login", [
        'email' => $email,
        'password' => $password,
    ]);

    if ($response->successful() && $response->json('status') === 'success') {
        $userData = $response->json('user');
        $labData = $response->json('lab');

        if ($labData) {
            $labColumns = \Illuminate\Support\Facades\Schema::getColumnListing('labs');
            $cleanLabData = \Illuminate\Support\Arr::only($labData, $labColumns);
            
            $localLab = \App\Models\Lab::updateOrCreate(
                ['sync_id' => $labData['sync_id']],
                \Illuminate\Support\Arr::except($cleanLabData, ['id', 'is_synced'])
            );
            $userData['lab_id'] = $localLab->id;
            echo "Lab created successfully.\n";
        }

        $userColumns = \Illuminate\Support\Facades\Schema::getColumnListing('users');
        $cleanUserData = \Illuminate\Support\Arr::only($userData, $userColumns);
        
        $localUser = \App\Models\User::updateOrCreate(
            ['email' => $userData['email']],
            \Illuminate\Support\Arr::except($cleanUserData, ['id', 'is_synced'])
        );
        echo "User created successfully.\n";
    } else {
        echo "HTTP Request failed or status not success: " . $response->body() . "\n";
    }
} catch (\Exception $e) {
    echo "Exception: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
}
