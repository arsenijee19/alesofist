<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

$source = dirname(__DIR__, 2);
$destination = $argv[1] ?? '';
if ($destination === '' || !is_dir($destination) || is_file($destination.'/deploy-snapshot.sqlite')) {
    fwrite(STDERR, "Nedostaje prazan odredišni direktorijum.\n");
    exit(1);
}

require $source.'/vendor/autoload.php';
$app = require $source.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

/** @var Connection $connection */
$connection = DB::connection();
if ($connection->getDriverName() !== 'sqlite') {
    throw new RuntimeException('Ovaj alat očekuje lokalnu SQLite bazu.');
}

umask(0077);
$path = $destination.'/deploy-snapshot.sqlite';
$connection->getPdo()->exec('VACUUM INTO '.$connection->getPdo()->quote($path));
$copy = new PDO('sqlite:'.$path);
$copy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$statistics = [];
$copy->beginTransaction();
try {
    foreach (['orders','service_requests','shop_audit','users'] as $table) {
        $statistics['removed_'.$table] = (int) $copy->query("SELECT count(*) FROM $table")->fetchColumn();
    }
    foreach (['deliveries','order_internal_notes','order_items','orders','service_updates','service_requests',
        'supplier_orders','shop_audit','users','jobs','job_batches','failed_jobs','sessions','cache','cache_locks',
        'password_reset_tokens'] as $table) {
        $copy->exec("DELETE FROM $table");
    }
    $copy->exec('DELETE FROM categories WHERE NOT EXISTS (SELECT 1 FROM products WHERE products.category_id = categories.id)');
    foreach (['products','variants','categories','orders','service_requests','service_updates','order_internal_notes','users'] as $table) {
        $statistics[$table] = (int) $copy->query("SELECT count(*) FROM $table")->fetchColumn();
    }
    $copy->commit();
} catch (Throwable $exception) {
    $copy->rollBack();
    throw $exception;
}
$copy->exec('VACUUM');
if ($copy->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $copy->query('PRAGMA foreign_key_check')->fetch() !== false) {
    throw new RuntimeException('Kopija baze nije prošla proveru integriteta.');
}
echo json_encode($statistics, JSON_THROW_ON_ERROR).PHP_EOL;
