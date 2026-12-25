<?php

use Illuminate\Contracts\Console\Kernel;

// One-off helper: render migrations as MySQL DDL without a live MySQL server.
// Usage: php scripts/gen_mysql_schema.php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config(['database.default' => 'mysql']);

$connection = $app['db']->connection('mysql');
// A local PDO keeps the connector from dialling MySQL; pretend mode never executes statements.
$connection->setPdo(new PDO('sqlite::memory:'));
$connection->setReadPdo($connection->getPdo());
$connection->useDefaultSchemaGrammar();

$migrator = $app->make('migrator');
$files = $migrator->getMigrationFiles([database_path('migrations')]);

$migrations = [];
foreach ($files as $file) {
    // v1.0.3 loyalty removal is a forward-only cleanup applied on upgrades;
    // fresh schemas below are generated with the loyalty structures omitted.
    if (str_contains($file, '2026_12_27_000500_remove_loyalty.php')) {
        continue;
    }
    $migrations[] = require $file;
}

$queries = $connection->pretend(function () use ($migrations) {
    foreach ($migrations as $migration) {
        $migration->up();
    }
});

$out = "-- Eli Gallery schema for MySQL 8 / MariaDB 10.4+\n"."
-- Generated from migrations. Charset: utf8mb4. All tables ENGINE=InnoDB.\n"."
-- Note: the installer runs these migrations automatically; this file is for manual import via phpMyAdmin when preferred.\n"."
--\n"."
-- IMPORTANT: MySQL/MariaDB DDL statements cause implicit commits. Do NOT wrap this file in a\n"."
-- transaction and do not assume a failed import is rolled back. Import into an EMPTY database.\n"."
-- If the import fails part-way: delete all tables / recreate an empty database, fix the reported\n"."
-- error (usually lack of CREATE privilege or a too-small upload limit), then run the import again.\n"."
-- Foreign key checks are disabled during the import so table order is not a problem; they are\n"."
-- re-enabled at the end. If import aborts early, re-enable them by reconnecting before dropping tables.\n\n"."
SET NAMES utf8mb4;\n"."
SET time_zone = '+03:30';\n"."
SET FOREIGN_KEY_CHECKS = 0;\n\n";
$tables = 0;
$createdTables = [];
$seenUniqueIndexes = [];
foreach ($queries as $q) {
    $sql = $q['query'] ?? '';
    if (! preg_match('/^(create table|alter table|create index)/i', trim($sql))) {
        continue;
    }
    $line = rtrim($sql, ';');
    $trimmed = ltrim($line);
    if (preg_match('/^create table `(loyalty_|referrals)/i', $trimmed)) {
        continue;
    }
    if (preg_match('/^(alter table|create index)/i', $trimmed) && preg_match('/loyalty_|referral_|referrals|referred_by/', $line)) {
        continue;
    }
    if (preg_match('/^create table `(orders|customer_profiles)`/i', $trimmed)) {
        $line = preg_replace('/, `(?:loyalty_[a-z_]+|referral_code|referred_by)` [^,]+(?=,|\))/', '', $line);
    }
    if (preg_match('/loyalty_|referral_|referrals|referred_by/', $line)) {
        continue;
    }
    if (stripos(ltrim($line), 'create table') === 0 && stripos($line, 'ENGINE=') === false) {
        $line .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    }
    // In pretend mode Schema::getIndexes() cannot see earlier DDL, so conditional
    // unique indexes can be emitted twice. Keep the first one only.
    if (preg_match('/add unique `([^`]+)`/i', $line, $um)) {
        if (isset($seenUniqueIndexes[$um[1]])) {
            continue;
        }
        $seenUniqueIndexes[$um[1]] = true;
    }
    $out .= $line.";\n";
    if (stripos(ltrim($line), 'create table') === 0) {
        $tables++;
        if (stripos($line, 'migrations') === false) {
            $createdTables[] = $line;
        }
    }
}

// Mark migrations as run so the installer can finish the setup after a manual import.
$out .= "\n-- Mark migrations as already run (so /install can complete the setup after this import)\n";
$out .= "create table `migrations` (`id` int unsigned not null auto_increment primary key, `migration` varchar(255) not null, `batch` int not null) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n";
$id = 0;
foreach (array_keys($files) as $name) {
    $id++;
    $safe = str_replace("'", "''", $name);
    $out .= "insert into `migrations` (`id`, `migration`, `batch`) values ({$id}, '{$safe}', 1);\n";
}

// MySQL DDL implicitly commits each statement, so a transaction wrapper would be misleading.
// Instead provide idempotent re-import helpers: DROP TABLE IF EXISTS in reverse dependency-safe order.
$out .= "\nSET FOREIGN_KEY_CHECKS = 1;\n\n";
$out .= "-- Tables: {$tables}\n";
$out .= "--\n-- Recovery after a partial import: recreate an empty database, or run the DROP block below\n";
$out .= "-- (uncomment manually) and import again. The installer will then only seed and create the admin.\n";
$out .= '-- DROP TABLE IF EXISTS '.implode(', ', array_map(fn ($line) => preg_match('/create table `([^`]+)`/i', $line, $m) ? '`'.$m[1].'`' : '', $createdTables)).";\n";

@mkdir(__DIR__.'/../database/install', 0755, true);
file_put_contents(__DIR__.'/../database/install/eli_schema.sql', $out);
echo "Tables: {$tables}, bytes: ".strlen($out)."\n";
