<?php
// =====================================================================
// fungsi.php  --  Fungsi bantu: logging, respons, autentikasi, otorisasi,
//                 pagination, validasi input, rate limiting
// =====================================================================

// Nama pengguna yang sedang mengakses (diisi saat login / token diperiksa).
$username_log = null;

// ---------------------------------------------------------------------
// catat_log() : menyimpan satu baris ke log_api untuk request yang masuk (F5)
//   Password dan token TIDAK pernah ikut dicatat.
// ---------------------------------------------------------------------
function catat_log($status, $pesan = '')
{
    global $db, $username_log, $waktu_mulai;

    $durasi = $waktu_mulai ? (int) round((microtime(true) - $waktu_mulai) * 1000) : 0;

    $sql  = "INSERT INTO log_api (waktu, method, path, status, ip, username, pesan, durasi_ms)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $db->prepare($sql);
    $stmt->execute([
        date('Y-m-d H:i:s'),
        $_SERVER['REQUEST_METHOD'],
        substr($_SERVER['REQUEST_URI'], 0, 255),
        $status,
        $_SERVER['REMOTE_ADDR'] ?? '-',
        $username_log,
        substr((string) $pesan, 0, 255),
        $durasi
    ]);
}

// ---------------------------------------------------------------------
// catat_panggilan_luar() : mencatat panggilan ke API pihak ketiga (F5 + F6)
//   $status = kode HTTP hasil panggilan (503 jika gagal total)
// ---------------------------------------------------------------------
function catat_panggilan_luar($alamat, $status, $pesan, $durasi_ms)
{
    global $db, $username_log;

    $sql  = "INSERT INTO log_api (waktu, method, path, status, ip, username, pesan, durasi_ms)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $db->prepare($sql);
    $stmt->execute([
        date('Y-m-d H:i:s'),
        'GET',
        substr('PIHAK-KETIGA ' . $alamat, 0, 255),
        (int) $status,
        $_SERVER['REMOTE_ADDR'] ?? '-',
        $username_log,
        substr((string) $pesan, 0, 255),
        (int) $durasi_ms
    ]);
}

// ---------------------------------------------------------------------
// kirim() : mengirim jawaban JSON, mencatat log, lalu berhenti
// ---------------------------------------------------------------------
function kirim($data, $status = 200)
{
    $pesan = isset($data['pesan']) ? $data['pesan'] : 'OK';
    catat_log($status, $pesan);

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Jawaban daftar (dengan meta pagination).
function kirim_daftar($data, $pg, $total)
{
    kirim([
        'status' => 'sukses',
        'data'   => $data,
        'meta'   => [
            'page'          => $pg['page'],
            'limit'         => $pg['limit'],
            'total'         => (int) $total,
            'total_halaman' => (int) ceil($total / $pg['limit'])
        ]
    ]);
}

// ---------------------------------------------------------------------
// ambil_token() : membaca token dari header "Authorization: Bearer <token>"
// ---------------------------------------------------------------------
function ambil_token()
{
    $header = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $header = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }

    if (preg_match('/^Bearer\s+(\S+)$/', $header, $cocok)) {
        return $cocok[1];
    }
    return null;
}

// ---------------------------------------------------------------------
// wajib_login() : AUTENTIKASI -> "Siapa kamu?"
//   Token tidak ada / rusak / kedaluwarsa -> 401.
// ---------------------------------------------------------------------
function wajib_login()
{
    global $jwt_secret, $username_log;

    $token   = ambil_token();
    $payload = $token ? cek_token($token, $jwt_secret) : null;

    if (!$payload) {
        header('WWW-Authenticate: Bearer');
        kirim(['status' => 'error', 'pesan' => 'Token tidak ada, tidak valid, atau sudah kedaluwarsa'], 401);
    }

    $username_log = $payload['username'];
    return $payload;
}

// ---------------------------------------------------------------------
// wajib_peran() : OTORISASI -> "Bolehkah kamu melakukan ini?"
//   $peran = daftar role yang diizinkan, mis. ['admin','operator'].
//   Role lain -> 403 Forbidden.
// ---------------------------------------------------------------------
function wajib_peran(array $peran, $pengguna)
{
    if (!in_array($pengguna['role'], $peran, true)) {
        kirim([
            'status' => 'error',
            'pesan'  => 'Akses ditolak: role Anda tidak memiliki izin untuk aksi ini'
        ], 403);
    }
}

// ---------------------------------------------------------------------
// batasi_request() : rate limiting umum per IP (dihitung dari log_api)
// ---------------------------------------------------------------------
function batasi_request()
{
    global $db, $batas_umum;

    $semenit_lalu = date('Y-m-d H:i:s', time() - 60);
    $stmt = $db->prepare("SELECT COUNT(*) FROM log_api WHERE ip = ? AND waktu >= ?");
    $stmt->execute([$_SERVER['REMOTE_ADDR'] ?? '-', $semenit_lalu]);

    if ((int) $stmt->fetchColumn() >= $batas_umum) {
        header('Retry-After: 60');
        kirim(['status' => 'error', 'pesan' => 'Terlalu banyak request. Coba lagi 1 menit lagi'], 429);
    }
}

// ---------------------------------------------------------------------
// baca_input() : membaca body JSON. Body kosong -> array kosong.
//   Body ada tetapi bukan JSON valid -> 400.
// ---------------------------------------------------------------------
function baca_input()
{
    $mentah = file_get_contents('php://input');
    if (trim($mentah) === '') {
        return [];
    }

    $data = json_decode($mentah, true);
    if (!is_array($data)) {
        kirim(['status' => 'error', 'pesan' => 'Body harus berupa JSON yang valid'], 400);
    }
    return $data;
}

// ---------------------------------------------------------------------
// validasi_id() : ID di URL harus bilangan bulat positif -> 400 jika tidak.
// ---------------------------------------------------------------------
function validasi_id($id)
{
    if ($id === null || !ctype_digit((string) $id) || (int) $id < 1) {
        kirim(['status' => 'error', 'pesan' => 'ID tidak valid'], 400);
    }
    return (int) $id;
}

// ---------------------------------------------------------------------
// baca_paginasi() : ?page= dan ?limit= (limit 1–100, default 10).
// ---------------------------------------------------------------------
function baca_paginasi()
{
    $page  = $_GET['page']  ?? '1';
    $limit = $_GET['limit'] ?? '10';

    if (!ctype_digit((string) $page) || (int) $page < 1 ||
        !ctype_digit((string) $limit) || (int) $limit < 1 || (int) $limit > 100) {
        kirim(['status' => 'error', 'pesan' => 'Parameter page/limit tidak valid (limit 1–100)'], 422);
    }

    return [
        'page'   => (int) $page,
        'limit'  => (int) $limit,
        'offset' => ((int) $page - 1) * (int) $limit
    ];
}

// ---------------------------------------------------------------------
// baca_urutan() : ?sort=kolom atau ?sort=-kolom (tanda - = menurun).
//   Hanya kolom dalam daftar $peta yang diterima (mencegah SQL injection).
// ---------------------------------------------------------------------
function baca_urutan(array $peta, $bawaan)
{
    $sort = trim($_GET['sort'] ?? $bawaan);

    if (!preg_match('/^(-?)([a-z_]+)$/', $sort, $m) || !isset($peta[$m[2]])) {
        kirim([
            'status' => 'error',
            'pesan'  => 'Parameter sort tidak valid. Pilihan: ' . implode(', ', array_keys($peta))
                        . ' (awali dengan - untuk menurun)'
        ], 422);
    }

    return $peta[$m[2]] . ($m[1] === '-' ? ' DESC' : ' ASC');
}

// ---------------------------------------------------------------------
// ambil_q() : kata pencarian ?q= (dipotong 50 karakter).
// ---------------------------------------------------------------------
function ambil_q()
{
    return mb_substr(trim($_GET['q'] ?? ''), 0, 50);
}
