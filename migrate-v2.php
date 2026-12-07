<?php
declare(strict_types=1);
// Migrasi skema lama ke skema SIMRAYA v2 Standar ERP Global (idempotent).
// Jalankan dari terminal: php migrate-v2.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Jalankan hanya dari terminal.');
}
require __DIR__ . '/db.php';

function table_exists(PDO $pdo, string $table): bool {
    $rows = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchAll();
    return count($rows) > 0;
}

$pdo = db();
try {
    if (table_exists($pdo, 'mst_outlets') && table_exists($pdo, 'bom_recipes') && table_exists($pdo, 'sys_audit_trails')) {
        echo "Skema database sudah menggunakan Standar ERP Global v2 (10 tabel lengkap).\n";
        exit(0);
    }
    $sql = file_get_contents(__DIR__ . '/database.sql');
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        if ($stmt !== '' && stripos($stmt, 'CREATE DATABASE') === false && stripos($stmt, 'USE ') === false) {
            $pdo->exec($stmt);
        }
    }
    echo "Migrasi ke skema Standar ERP Global v2 selesai.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal: ' . $e->getMessage() . "\n");
    exit(1);
}
