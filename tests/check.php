<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require dirname(__DIR__) . '/db.php';
try {
    $pdo = db();
    $tables = [
        'outlet',
        'users',
        'menus',
        'inv_stocks',
        'resep',
        'transaksi',
        'fin_expenses',
        'pengajuan_kebutuhan',
        'sys_audit_trails',
        'sec_login_throttles',
    ];
    foreach ($tables as $table) {
        $pdo->query('SELECT 1 FROM `' . $table . '` LIMIT 1');
        echo "OK: $table\n";
    }
    echo "Koneksi dan ke-10 tabel ERP tersedia. Uji juga login dan alur aplikasi lewat browser.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Gagal. Periksa MySQL di Laragon/XAMPP, config.php, dan impor database.sql.\n");
    exit(1);
}
