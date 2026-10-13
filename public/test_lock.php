<?php
$dbPath = "/Users/abdullahikayode/Library/Application Support/somaxpert/database.sqlite";
$pdo1 = new PDO("sqlite:{$dbPath}");
$pdo2 = new PDO("sqlite:{$dbPath}");
$result = $pdo2->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'");
echo "Success\n";
