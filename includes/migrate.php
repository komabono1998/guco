<?php
/**
 * Database updates: the files in sql/migrations, applied in order and recorded in schema_migrations.
 * Used by tools/migrate.php (command line) and Admin > Database updates. Needs only a PDO connection.
 */

/** Names of the updates already recorded as applied. */
function migrations_done(PDO $pdo): array
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(120) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)');
    return $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
}

/** All update files as name => path, in order. */
function migration_files(): array
{
    $files = glob(__DIR__ . '/../sql/migrations/*.sql') ?: [];
    sort($files);
    return array_combine(array_map('basename', $files), $files);
}

function migrations_pending(PDO $pdo): array
{
    return array_diff_key(migration_files(), array_flip(migrations_done($pdo)));
}

/** The comment at the top of an update file, as a one-line description. */
function migration_summary(string $path): string
{
    $out = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        if (!str_starts_with(ltrim($line), '--')) {
            break;
        }
        $out[] = trim(ltrim(ltrim($line), '-'));
    }
    return preg_replace('/^\d{3}:\s*/', '', implode(' ', $out));
}

function migration_record(PDO $pdo, string $name): void
{
    $pdo->prepare('INSERT IGNORE INTO schema_migrations (name) VALUES (?)')->execute([$name]);
}

/** Runs one update file and records it. Throws on the first statement that fails; it then stays pending. */
function migration_apply(PDO $pdo, string $name, string $path): void
{
    // Split on statement-ending semicolons at line ends; comments are dropped.
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($path));
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $stmt) {
        if (trim($stmt) !== '') {
            $pdo->exec($stmt);
        }
    }
    migration_record($pdo, $name);
}
