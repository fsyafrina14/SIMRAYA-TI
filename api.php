<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
// PERBAIKAN BUG SESI: bawaan PHP gc_maxlifetime = 1440 detik (24 menit),
// padahal aplikasi menjanjikan sesi 8 jam (lihat current_user). File sesi
// yang idle bisa dihapus garbage collector jauh sebelum 8 jam, sehingga
// pengguna tiba-tiba logout. Samakan dengan 28800 detik (8 jam).
ini_set('session.gc_maxlifetime', '28800');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','samesite'=>'Strict','path'=>'/']);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
require __DIR__ . '/functions.php';
try {
    $pdo=db();
    $route=$_GET['route']??'';
    $method=$_SERVER['REQUEST_METHOD'];
    if ($method==='GET' && $route==='session') {
        $u=current_user($pdo);
        if (!$u) respond(401,['error'=>'Silakan login.']);
        respond(200,fetch_data($pdo,$u));
    }
    if ($method!=='POST') respond(404,['error'=>'Tidak ditemukan.']);
    if (stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0) respond(415,['error'=>'Format harus JSON.']);
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>16384) respond(413,['error'=>'Data terlalu besar.']);
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (strlen($raw)>16384) respond(413,['error'=>'Data terlalu besar.']);
    $p=json_decode($raw,true);
    if (!is_array($p) || json_last_error()!==JSON_ERROR_NONE) fail('Data tidak valid.');
    if ($route==='login') {
        $username=strtolower(val($p['username']??null,'Username',100));
        $password=$p['password']??null;
        if (!is_string($password) || $password==='' || strlen($password)>72) fail('Password tidak valid.');
        $pdo->exec('DELETE FROM sec_login_throttles WHERE throttle_attempted_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
        $count=query_rows($pdo,'SELECT COUNT(*) AS n FROM sec_login_throttles WHERE throttle_target_username=? AND throttle_attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)',[$username]);
        if ((int)$count[0]['n']>=10) respond(429,['error'=>'Terlalu banyak percobaan. Coba lagi setelah 15 menit.']);
        $rows=query_rows($pdo,'SELECT user_id AS id, user_login_name AS username, user_full_name AS name, user_password_hash AS password_hash, user_role_code AS role, assigned_outlet_id AS outlet_id FROM mst_users WHERE user_login_name=?',[$username]);
        if (!$rows || !password_verify($password,$rows[0]['password_hash'])) {
            execute_sql($pdo,'INSERT INTO sec_login_throttles(throttle_target_username,throttle_attempted_at) VALUES (?,NOW())',[$username]);
            respond(401,['error'=>'Username atau password salah.']);
        }
        execute_sql($pdo,'DELETE FROM sec_login_throttles WHERE throttle_target_username=?',[$username]);
        session_regenerate_id(true);
        $_SESSION['user_id']=$rows[0]['id'];
        $_SESSION['last_activity']=time();
        $_SESSION['csrf']=bin2hex(random_bytes(32));
        $u=current_user($pdo);
        log_audit($pdo,$u,'login','mst_users',$u['id']);
        respond(200,fetch_data($pdo,$u));
    }
    $u=current_user($pdo);
    if (!$u) respond(401,['error'=>'Silakan login.']);
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??'')) respond(403,['error'=>'Sesi tidak valid. Muat ulang halaman.']);
    if ($route==='logout') {
        $_SESSION=[];
        session_destroy();
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>'/','httponly'=>true,'samesite'=>'Strict']);
        respond(200,['ok'=>true]);
    }
    if ($route==='action') {
        $pdo->beginTransaction();
        mutation($pdo,$u,$p);
        $pdo->commit();
        respond(200,fetch_data($pdo,$u));
    }
    respond(404,['error'=>'Tidak ditemukan.']);
}
catch (DomainException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    respond(403,['error'=>$e->getMessage()]);
}
catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    respond(400,['error'=>$e->getMessage()]);
}
catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('SIMRAYA: '.get_class($e));
    respond(500,['error'=>'Terjadi kesalahan server. Periksa koneksi dan konfigurasi database.']);
}
