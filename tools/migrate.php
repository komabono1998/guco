<?php
// Applies pending files from sql/migrations in order and records them in schema_migrations.
// Usage:  php tools/migrate.php            apply to the configured database
//         php tools/migrate.php --status   list applied and pending migrations
//         php tools/migrate.php --db=NAME  apply to another database (for example a scratch copy)
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$config = require __DIR__ . '/../config.php';
$db = $config['db'];
foreach ($argv as $a) {
    if (str_starts_with($a, '--db=')) {
        $db['name'] = substr($a, 5);
    }
}
$pdo = new PDO("mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
require __DIR__ . '/../includes/migrate.php';
$done = migrations_done($pdo);
$status = in_array('--status', $argv, true);
foreach (migration_files() as $name => $path) {
    if (in_array($name, $done, true)) {
        echo ($status ? 'applied  ' : 'skip     ') . "$name
";
        continue;
    }
    if ($status) {
        echo "pending  $name
";
        continue;
    }
    migration_apply($pdo, $name, $path);
    echo "applied  $name
";
}
