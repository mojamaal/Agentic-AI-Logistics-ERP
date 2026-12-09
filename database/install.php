<?php
/**
 * Creates the `caliship-ai` database, loads the schema and (optionally) the demo data.
 *
 *   php database/install.php            create DB + schema + demo data
 *   php database/install.php --no-demo  create DB + schema + reference data only (login: admin / admin123)
 *   php database/install.php --force    DROP the caliship-ai database first and rebuild it
 *
 * This script only ever touches the `caliship-ai` database. It never reads or changes `caliship` or any other database.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }

require_once __DIR__ . '/../config/config.php';
$args = $argv ?? [];
$force = in_array('--force', $args, true);
$demo = !in_array('--no-demo', $args, true);

if (DB_NAME !== 'caliship-ai') { fwrite(STDERR, "Refusing to run: DB_NAME is not 'caliship-ai'.\n"); exit(1); }

$pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$exists = (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'caliship-ai'")->fetchColumn();
if ($exists) {
    $tables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'caliship-ai'")->fetchColumn();
    if ($tables > 0 && !$force) { fwrite(STDERR, "Database 'caliship-ai' already has $tables tables. Re-run with --force to rebuild it (all caliship-ai data will be lost).\n"); exit(1); }
    if ($force) { $pdo->exec('DROP DATABASE `caliship-ai`'); echo "Dropped existing caliship-ai database.\n"; }
}

$sql = file_get_contents(__DIR__ . '/schema.sql') . "\n" . file_get_contents(__DIR__ . '/schema_ai.sql');
$sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql);
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
$n = 0;
foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '') continue;
    $pdo->exec($stmt);
    $n++;
}
echo "Schema loaded ($n statements).\n";

require __DIR__ . '/seed_reference.php';   // chart of accounts, charge codes, workflows, settings, admin user
if ($demo) {
    require __DIR__ . '/seed_demo.php';
    require __DIR__ . '/seed_ai.php';
} else {
    echo "Done. Sign in with admin / admin123.\n";
}
