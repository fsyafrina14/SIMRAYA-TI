<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Jalankan hanya dari terminal.');
}
require __DIR__ . '/db.php';

function prompt(string $message): string {
    echo $message;
    return trim((string)fgets(STDIN));
}

function text_input(string $message, int $max): string {
    $v = prompt($message);
    if ($v === '' || strlen($v) > $max) throw new RuntimeException('Isian kosong atau terlalu panjang.');
    return $v;
}

function password_input(): string {
    echo "Perhatian: password akan terlihat saat diketik di terminal.\n";
    $p = prompt('Password (minimal 8 karakter): ');
    $again = prompt('Ulangi password: ');
    if (strlen($p) < 8 || strlen($p) > 72 || $p !== $again) throw new RuntimeException('Password harus 8–72 karakter dan cocok.');
    return password_hash($p, PASSWORD_DEFAULT);
}
try {
    $pdo = db();
    $command = $argv[1] ?? '';
    if ($command === 'setup') {
        if ((int)$pdo->query('SELECT COUNT(*) FROM mst_users')->fetchColumn() !== 0) throw new RuntimeException('Setup sudah dilakukan.');
        $outlet = text_input('Nama outlet pertama: ', 120);
        $username = strtolower(text_input('Username Owner: ', 100));
        $name = text_input('Nama Owner: ', 120);
        $password = password_input();
        $pdo->beginTransaction();
        $q = $pdo->prepare('INSERT INTO mst_outlets(outlet_name) VALUES (?)');
        $q->execute([$outlet]);
        $q = $pdo->prepare("INSERT INTO mst_users(user_login_name,user_full_name,user_password_hash,user_role_code,assigned_outlet_id) VALUES (?,?,?,'owner',NULL)");
        $q->execute([$username,$name,$password]);
        $pdo->commit();
        echo "Setup selesai. Buka http://localhost/SIMRAYA-php/\n";
    }
    elseif ($command === 'add-outlet') {
        $q = $pdo->prepare('INSERT INTO mst_outlets(outlet_name) VALUES (?)');
        $q->execute([text_input('Nama outlet: ',120)]);
        echo "Outlet ditambahkan.\n";
    }
    elseif ($command === 'add-user') {
        $username = strtolower(text_input('Username: ',100));
        $name = text_input('Nama: ',120);
        $role = strtolower(prompt('Peran (owner/pegawai): '));
        if (!in_array($role,['owner','pegawai'],true)) throw new RuntimeException('Peran harus owner atau pegawai.');
        $oid = null;
        if ($role === 'pegawai') {
            foreach ($pdo->query('SELECT outlet_id,outlet_name FROM mst_outlets ORDER BY outlet_id') as $outlet) echo $outlet['outlet_id'] . ': ' . $outlet['outlet_name'] . "\n";
            $raw = prompt('Nomor outlet: ');
            if (!ctype_digit($raw) || (int)$raw < 1) throw new RuntimeException('Nomor outlet tidak valid.');
            $q=$pdo->prepare('SELECT outlet_id FROM mst_outlets WHERE outlet_id=?');
            $q->execute([(int)$raw]);
            $oid=$q->fetchColumn();
            if (!$oid) throw new RuntimeException('Outlet tidak ditemukan.');
        }
        $password=password_input();
        $q=$pdo->prepare('INSERT INTO mst_users(user_login_name,user_full_name,user_password_hash,user_role_code,assigned_outlet_id) VALUES (?,?,?,?,?)');
        $q->execute([$username,$name,$password,$role,$oid]);
        echo "Akun ditambahkan.\n";
    }
    else {
        echo "Perintah: php setup.php setup | add-outlet | add-user\n";
        exit(1);
    }
}
catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Gagal: ' . ($e instanceof PDOException ? 'Periksa koneksi database, database.sql, atau data yang duplikat.' : $e->getMessage()) . "\n");
    exit(1);
}
