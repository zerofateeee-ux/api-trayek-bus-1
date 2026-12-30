<?php
// =====================================================================
// rute/auth.php  --  F1 Pendaftaran, F3 Login & token
//   POST /auth/register  (publik)
//   POST /auth/login     (publik, rate limit)
//   GET  /auth/me        (login)
// =====================================================================

function rute_auth($method, $bagian, $input, $pengguna)
{
    $aksi = $bagian[1] ?? '';

    if ($aksi === 'register') {
        if ($method !== 'POST') kirim(['status' => 'error', 'pesan' => 'Method tidak diizinkan'], 405);
        return auth_register($input);
    }
    if ($aksi === 'login') {
        if ($method !== 'POST') kirim(['status' => 'error', 'pesan' => 'Method tidak diizinkan'], 405);
        return auth_login($input);
    }
    if ($aksi === 'me') {
        if ($method !== 'GET') kirim(['status' => 'error', 'pesan' => 'Method tidak diizinkan'], 405);
        return auth_me($pengguna);
    }

    kirim(['status' => 'error', 'pesan' => 'Endpoint tidak ditemukan'], 404);
}

// ---------------------------------------------------------------------
// F1: POST /auth/register
//   - wajib isi, format email, username 4–30 huruf/angka, password >= 8
//   - password di-hash dengan password_hash()
//   - username/email kembar -> 409
//   - role SELALU 'penumpang' (role terendah); klien tidak bisa memilih role
//   - respons 201 tanpa password
// ---------------------------------------------------------------------
function auth_register($input)
{
    global $db;

    foreach (['nama', 'username', 'email', 'password'] as $f) {
        if (!isset($input[$f]) || !is_string($input[$f]) || trim($input[$f]) === '') {
            kirim(['status' => 'error', 'pesan' => 'Semua field wajib diisi'], 422);
        }
    }

    $nama     = trim($input['nama']);
    $username = trim($input['username']);
    $email    = trim($input['email']);
    $password = $input['password'];

    if (mb_strlen($nama) > 100) {
        kirim(['status' => 'error', 'pesan' => 'Nama maksimal 100 karakter'], 422);
    }
    if (!preg_match('/^[A-Za-z0-9]{4,30}$/', $username)) {
        kirim(['status' => 'error', 'pesan' => 'Username harus 4–30 karakter berupa huruf atau angka'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        kirim(['status' => 'error', 'pesan' => 'Format email tidak valid'], 422);
    }
    if (strlen($password) < 8) {
        kirim(['status' => 'error', 'pesan' => 'Password minimal 8 karakter'], 422);
    }
    if (strlen($password) > 72) {
        kirim(['status' => 'error', 'pesan' => 'Password maksimal 72 karakter'], 422);
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $email]);
    if ($stmt->fetch()) {
        kirim(['status' => 'error', 'pesan' => 'Username atau email sudah digunakan'], 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $db->prepare(
            "INSERT INTO users (nama, username, email, password, role)
             VALUES (?, ?, ?, ?, 'penumpang')"
        );
        $stmt->execute([$nama, $username, $email, $hash]);
    } catch (PDOException $e) {
        // Dua permintaan bersamaan bisa lolos pengecekan di atas; UNIQUE di DB tetap menolak.
        if ($e->getCode() === '23000') {
            kirim(['status' => 'error', 'pesan' => 'Username atau email sudah digunakan'], 409);
        }
        throw $e;
    }

    kirim([
        'status' => 'sukses',
        'pesan'  => 'Registrasi berhasil',
        'data'   => [
            'id'       => (int) $db->lastInsertId(),
            'nama'     => $nama,
            'username' => $username,
            'email'    => $email,
            'role'     => 'penumpang'
        ]
    ], 201);
}

// ---------------------------------------------------------------------
// F3: POST /auth/login
//   - pesan gagal selalu sama ("Username atau password salah")
//   - rate limit: gagal login per username dibatasi (lihat $batas_login)
//   - token JWT berisi sub, username, role, iat, exp (<= 1 jam)
// ---------------------------------------------------------------------
function auth_login($input)
{
    global $db, $jwt_secret, $jwt_berlaku, $batas_login, $username_log;

    if (!isset($input['username'], $input['password']) ||
        !is_string($input['username']) || !is_string($input['password']) ||
        trim($input['username']) === '' || $input['password'] === '') {
        kirim(['status' => 'error', 'pesan' => 'Username dan password wajib diisi'], 422);
    }

    $username = trim($input['username']);
    $password = $input['password'];

    // Catat username yang dicoba, supaya gagal login bisa dihitung per username.
    $username_log = $username;

    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM log_api
         WHERE path LIKE ? AND status = 401 AND username = ? AND waktu >= ?"
    );
    $stmt->execute(['%/auth/login%', $username, date('Y-m-d H:i:s', time() - 60)]);
    if ((int) $stmt->fetchColumn() >= $batas_login) {
        header('Retry-After: 60');
        kirim(['status' => 'error', 'pesan' => 'Terlalu banyak percobaan login. Coba lagi 1 menit lagi'], 429);
    }

    $stmt = $db->prepare("SELECT id, username, password, role FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $akun = $stmt->fetch();

    // Jika username tidak ada, tetap jalankan password_verify agar waktu respons tidak membocorkan info.
    $hash_pembanding = $akun ? $akun['password'] : password_hash('pembanding-palsu', PASSWORD_DEFAULT);
    $cocok = password_verify($password, $hash_pembanding);

    if (!$akun || !$cocok) {
        kirim(['status' => 'error', 'pesan' => 'Username atau password salah'], 401);
    }

    $token = buat_token([
        'sub'      => (int) $akun['id'],
        'username' => $akun['username'],
        'role'     => $akun['role']
    ], $jwt_secret, $jwt_berlaku);

    kirim([
        'status'        => 'sukses',
        'pesan'         => 'Login berhasil',
        'token'         => $token,
        'tipe'          => 'Bearer',
        'berlaku_detik' => $jwt_berlaku,
        'user'          => [
            'id'       => (int) $akun['id'],
            'username' => $akun['username'],
            'role'     => $akun['role']
        ]
    ]);
}

// ---------------------------------------------------------------------
// GET /auth/me  -> profil pengguna dari token (data terbaru dari database)
// ---------------------------------------------------------------------
function auth_me($pengguna)
{
    global $db;

    $stmt = $db->prepare("SELECT id, nama, username, email, role FROM users WHERE id = ?");
    $stmt->execute([(int) $pengguna['sub']]);
    $profil = $stmt->fetch();

    if (!$profil) {
        kirim(['status' => 'error', 'pesan' => 'Akun tidak ditemukan. Silakan login ulang'], 401);
    }

    $profil['id'] = (int) $profil['id'];
    $profil['token_habis_pada'] = date('Y-m-d H:i:s', $pengguna['exp']);

    kirim(['status' => 'sukses', 'data' => $profil]);
}
