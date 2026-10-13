<?php
$start = microtime(true);
try {
    $pdo = new PDO('sqlite:/Users/abdullahikayode/Library/Application Support/somaxpert/database.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt = $pdo->query('SELECT * FROM labs LIMIT 1');
    $result = $stmt->fetchAll();
    echo "Success in " . (microtime(true) - $start) . "s\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "Failed in " . (microtime(true) - $start) . "s\n";
}
