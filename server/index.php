<?php
// =====================================================================
// index.php  --  Pintu masuk API Trayek Bus (routing utama)
//
// Rute publik : GET /  |  POST /auth/register  |  POST /auth/login
// Rute lain   : wajib header  Authorization: Bearer <token>
// =====================================================================

// Catat waktu mulai request -> dipakai untuk kolom durasi_ms di log_api (F5)
$waktu_mulai = microtime(true);

require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/jwt.php';
require_once __DIR__ . '/fungsi.php';
require_once __DIR__ . '/rute/auth.php';
require_once __DIR__ . '/rute/users.php';
require_once __DIR__ . '/rute/trayek.php';
require_once __DIR__ . '/rute/pemesanan.php';
require_once __DIR__ . '/rute/logs.php';
require_once __DIR__ . '/rute/cuaca.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---------- Ambil bagian URL ----------
$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$folder = dirname($_SERVER['SCRIPT_NAME']);
if ($folder !== '/' && strpos($path, $folder) === 0) {
    $path = substr($path, strlen($folder));
}

$bagian = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));

// Alias untuk kompatibilitas dengan versi praktikum
if (isset($bagian[0]) && in_array($bagian[0], ['login', 'me'], true)) {
    array_unshift($bagian, 'auth');              // /login -> /auth/login, /me -> /auth/me
}
if (($bagian[0] ?? '') === 'log') {
    $bagian[0] = 'logs';                         // /log -> /logs
}

$r      = $bagian[0] ?? '';
$a      = $bagian[1] ?? null;
$method = $_SERVER['REQUEST_METHOD'];

$publik = ($r === '') || ($r === 'auth' && in_array($a, ['register', 'login'], true));

try {
    batasi_request();                            // rate limit umum per IP (429)
    $input     = baca_input();                   // body JSON (400 jika rusak)
    $pengguna  = $publik ? null : wajib_login(); // autentikasi (401)

    if ($r === '') {
        kirim(['status' => 'sukses', 'pesan' => 'API Trayek Bus aktif']);
    } elseif ($r === 'auth') {
        rute_auth($method, $bagian, $input, $pengguna);
    } elseif ($r === 'users') {
        rute_users($method, $bagian, $input, $pengguna);
    } elseif ($r === 'trayek') {
        rute_trayek($method, $bagian, $input, $pengguna);
    } elseif ($r === 'pemesanan') {
        rute_pemesanan($method, $bagian, $input, $pengguna);
    } elseif ($r === 'logs') {
        rute_logs($method, $bagian, $pengguna);
    } else {
        kirim(['status' => 'error', 'pesan' => 'Endpoint tidak ditemukan'], 404);
    }

} catch (PDOException $e) {
    // Detail error database tidak ditampilkan ke client (keamanan)
    kirim(['status' => 'error', 'pesan' => 'Terjadi kesalahan pada database'], 500);
}
