<?php
require __DIR__ . '/../app-php/src/Config/Database.php';

$file = $argv[1] ?? (__DIR__ . '/../database/migrations/007_director_enterprise_suite.sql');
if (!is_file($file)) {
    fwrite(STDERR, "Migration file not found: {$file}\n");
    exit(1);
}

$pdo = \App\Config\Database::getConnection();
$sql = (string)file_get_contents($file);
$applied = 0;
foreach (explode(';', $sql) as $chunk) {
    $lines = [];
    foreach (explode("\n", $chunk) as $line) {
        $t = trim($line);
        if ($t === '' || str_starts_with($t, '--')) {
            continue;
        }
        $lines[] = $line;
    }
    $stmt = trim(implode("\n", $lines));
    if ($stmt !== '') {
        $pdo->exec($stmt);
        $applied++;
    }
}
echo "MIGRATION_OK: {$applied} statements applied from " . basename($file) . "\n";
