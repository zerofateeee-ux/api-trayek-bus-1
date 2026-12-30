<?php
// =====================================================================
// koneksi.php  --  Koneksi database + pengaturan keamanan (dibaca dari .env)
// Di-include oleh index.php. Hasilnya: variabel $db siap dipakai.
// =====================================================================

require_once __DIR__ . '/env.php';

function gagal_konfigurasi($pesan)
{
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'pesan' => $pesan], JSON_PRETTY_PRINT);
    exit;
}

// ---------------- Database (semua dari .env) ----------------
$host    = env('DB_HOST', 'localhost');
$nama_db = env('DB_NAME', 'db_trayek_bus');
$user    = env('DB_USER', 'root');
$pass    = env('DB_PASS', '');

// ---------------- Rahasia JWT (WAJIB dari .env) ----------------
// Kunci ini dipakai menandatangani token. Jangan pernah ditulis di kode.
$jwt_secret = env('JWT_SECRET');
if ($jwt_secret === null || strlen($jwt_secret) < 32 || strpos($jwt_secret, 'ganti-') === 0) {
    gagal_konfigurasi('JWT_SECRET belum diatur di .env (minimal 32 karakter acak)');
}

// Masa berlaku token: maksimal 1 jam (3600 detik) sesuai ketentuan modul.
$jwt_berlaku = min((int) env('JWT_TTL_DETIK', 3600), 3600);

// ---------------- Rate limiting ----------------
$batas_login = (int) env('BATAS_LOGIN_PER_MENIT', 5);      // gagal login per username per menit
$batas_umum  = (int) env('BATAS_REQUEST_PER_MENIT', 120);  // request per IP per menit

try {
    $db = new PDO("mysql:host=$host;dbname=$nama_db;charset=utf8mb4", $user, $pass);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    gagal_konfigurasi('Tidak bisa terhubung ke database');
}
