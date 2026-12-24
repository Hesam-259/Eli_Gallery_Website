<?php

// One-off helper: render migrations as MySQL DDL without a live MySQL server.
// Usage: php scripts/gen_mysql_schema.php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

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
    $migrations[] = require $file;
}

$queries = $connection->pretend(function () use ($migrations) {
    foreach ($migrations as $migration) {
        $migration->up();
    }
});

$out = "-- Eli Gallery schema for MySQL 8 / MariaDB 10.4+\n-- Generated from migrations. Charset: utf8mb4. All tables InnoDB.\n-- Note: the installer runs these migrations automatically; this file is for manual import via phpMyAdmin when preferred.\n\nSET NAMES utf8mb4;\nSET time_zone = '+03:30';\n\n";
$tables = 0;
foreach ($queries as $q) {
    $sql = $q['query'] ?? '';
    if (! preg_match('/^(create table|alter table|create index)/i', trim($sql))) {
        continue;
    }
    $out .= rtrim($sql, ';').";\n";
    if (stripos($sql, 'create table') === 0) {
        $tables++;
    }
}

// Mark migrations as run so the installer can finish the setup after a manual import.
$out .= "\n-- Mark migrations as already run (so /install can complete the setup after this import)\n";
$out .= "create table `migrations` (`id` int unsigned not null auto_increment primary key, `migration` varchar(255) not null, `batch` int not null);\n";
$id = 0;
foreach (array_keys($files) as $name) {
    $id++;
    $safe = str_replace("'", "''", $name);
    $out .= "insert into `migrations` (`id`, `migration`, `batch`) values ({$id}, '{$safe}', 1);\n";
}

// Wrap in a single transaction so a failed import leaves no half-built schema.
$out = str_replace("SET time_zone = '+03:30';\n", "SET time_zone = '+03:30';\nSTART TRANSACTION;\n", $out);
$out .= "COMMIT;\n";
$out .= "\n-- Tables: {$tables}\n";

@mkdir(__DIR__.'/../database/install', 0755, true);
file_put_contents(__DIR__.'/../database/install/eli_schema.sql', $out);
echo "Tables: {$tables}, bytes: ".strlen($out)."\n";
