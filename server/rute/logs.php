<?php
// =====================================================================
// rute/logs.php  --  F5 Logging: GET /logs (khusus admin)
//   ?status=  filter kode status (mis. 401)
//   ?username= filter pengguna
//   ?page= &limit=  paginasi
// (Alias lama GET /log juga diterima; lihat index.php)
// =====================================================================

function rute_logs($method, $bagian, $pengguna)
{
    global $db;

    wajib_peran(['admin'], $pengguna);

    if ($method !== 'GET' || isset($bagian[1])) {
        kirim(['status' => 'error', 'pesan' => 'Endpoint atau method tidak ditemukan'], 404);
    }

    $pg = baca_paginasi();

    $syarat = [];
    $params = [];

    if (isset($_GET['status']) && $_GET['status'] !== '') {
        $kode = $_GET['status'];
        if (!ctype_digit((string) $kode) || (int) $kode < 100 || (int) $kode > 599) {
            kirim(['status' => 'error', 'pesan' => 'Parameter status tidak valid (100–599)'], 422);
        }
        $syarat[] = 'status = ?';
        $params[] = (int) $kode;
    }

    if (isset($_GET['username']) && trim($_GET['username']) !== '') {
        $syarat[] = 'username = ?';
        $params[] = mb_substr(trim($_GET['username']), 0, 30);
    }

    $where = $syarat ? 'WHERE ' . implode(' AND ', $syarat) : '';

    $stmt = $db->prepare("SELECT COUNT(*) FROM log_api $where");
    $stmt->execute($params);
    $total = $stmt->fetchColumn();

    $stmt = $db->prepare(
        "SELECT id, waktu, method, path, status, ip, username, pesan, durasi_ms
         FROM log_api $where ORDER BY id DESC
         LIMIT {$pg['limit']} OFFSET {$pg['offset']}"
    );
    $stmt->execute($params);

    kirim_daftar($stmt->fetchAll(), $pg, $total);
}
