<?php
// =====================================================================
// rute/pemesanan.php  --  F4 resource kedua (berelasi via foreign key) + F2 kepemilikan data
//
//   GET    /pemesanan        admin, operator: semua | penumpang: hanya miliknya
//   GET    /pemesanan/{id}   pemilik, admin, operator
//   POST   /pemesanan        semua role (user_id diambil dari token)
//   PUT    /pemesanan/{id}   admin, operator: semua | penumpang: miliknya,
//                            penumpang tidak boleh mengubah status
//   DELETE /pemesanan/{id}   admin: semua | penumpang: miliknya | operator: 403
//
// total_bayar TIDAK dipercaya dari klien: selalu dihitung ulang di server
// dari tarif trayek x jumlah_tiket.
// =====================================================================

const KOLOM_URUT_PEMESANAN = [
    'id'           => 'p.id',
    'jumlah_tiket' => 'p.jumlah_tiket',
    'total_bayar'  => 'p.total_bayar',
    'status'       => 'p.status',
    'created_at'   => 'p.created_at',
];

function rute_pemesanan($method, $bagian, $input, $pengguna)
{
    global $db;

    $id  = $bagian[1] ?? null;
    $sub = (int) $pengguna['sub'];
    $bisaLihatSemua = in_array($pengguna['role'], ['admin', 'operator'], true);

    $select = "SELECT p.id, p.user_id, u.username, p.trayek_id, t.kode_trayek, t.asal, t.tujuan,
                      p.jumlah_tiket, p.total_bayar, p.status, p.created_at
               FROM pemesanan p
               JOIN users u ON u.id = p.user_id
               JOIN trayek t ON t.id = p.trayek_id";

    // ---------- GET /pemesanan ----------
    if ($method === 'GET' && $id === null) {
        $pg    = baca_paginasi();
        $q     = ambil_q();
        $order = baca_urutan(KOLOM_URUT_PEMESANAN, '-id');

        $syarat = [];
        $params = [];
        if (!$bisaLihatSemua) {                       // penumpang: aturan kepemilikan
            $syarat[] = 'p.user_id = ?';
            $params[] = $sub;
        }
        if ($q !== '') {
            $syarat[] = '(u.username LIKE ? OR t.kode_trayek LIKE ? OR p.status LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%");
        }
        $where = $syarat ? 'WHERE ' . implode(' AND ', $syarat) : '';

        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM pemesanan p JOIN users u ON u.id = p.user_id
             JOIN trayek t ON t.id = p.trayek_id $where"
        );
        $stmt->execute($params);
        $total = $stmt->fetchColumn();

        $stmt = $db->prepare("$select $where ORDER BY $order LIMIT {$pg['limit']} OFFSET {$pg['offset']}");
        $stmt->execute($params);

        kirim_daftar($stmt->fetchAll(), $pg, $total);
    }

    if ($id !== null) {
        $id = validasi_id($id);
    }

    // ---------- GET /pemesanan/{id} ----------
    if ($method === 'GET' && $id !== null) {
        $stmt = $db->prepare("$select WHERE p.id = ?");
        $stmt->execute([$id]);
        $baris = $stmt->fetch();
        if (!$baris) {
            kirim(['status' => 'error', 'pesan' => 'Pemesanan tidak ditemukan'], 404);
        }
        pastikan_pemilik_atau_petugas($baris, $pengguna);
        kirim(['status' => 'sukses', 'data' => $baris]);
    }

    // ---------- POST /pemesanan ----------
    if ($method === 'POST' && $id === null) {
        $trayekId = validasi_bilangan($input['trayek_id'] ?? null, 'trayek_id');
        $jumlah   = validasi_jumlah_tiket($input['jumlah_tiket'] ?? null);

        $trayek = ambil_tarif_trayek($trayekId);

        $total = round((float) $trayek['tarif'] * $jumlah, 2);
        $stmt  = $db->prepare(
            "INSERT INTO pemesanan (user_id, trayek_id, jumlah_tiket, total_bayar, status)
             VALUES (?, ?, ?, ?, 'menunggu')"
        );
        $stmt->execute([$sub, $trayekId, $jumlah, $total]);

        kirim([
            'status'  => 'sukses',
            'pesan'   => 'Pemesanan berhasil dibuat',
            'id'      => (int) $db->lastInsertId(),
            'total_bayar' => $total
        ], 201);
    }

    // ---------- PUT /pemesanan/{id} ----------
    if ($method === 'PUT' && $id !== null) {
        $lama = ambil_pemesanan_atau_404($id, 'id, user_id, status');
        pastikan_pemilik_atau_petugas($lama, $pengguna);

        $trayekId = validasi_bilangan($input['trayek_id'] ?? null, 'trayek_id');
        $jumlah   = validasi_jumlah_tiket($input['jumlah_tiket'] ?? null);

        $statusBaru = $lama['status'];
        if (array_key_exists('status', $input)) {
            if (!$bisaLihatSemua) {
                kirim(['status' => 'error', 'pesan' => 'Penumpang tidak dapat mengubah status pemesanan'], 403);
            }
            if (!in_array($input['status'], ['menunggu', 'dibayar', 'dibatalkan'], true)) {
                kirim(['status' => 'error', 'pesan' => 'Status tidak valid'], 422);
            }
            $statusBaru = $input['status'];
        }

        $trayek = ambil_tarif_trayek($trayekId);
        $total  = round((float) $trayek['tarif'] * $jumlah, 2);

        $stmt = $db->prepare(
            "UPDATE pemesanan SET trayek_id=?, jumlah_tiket=?, total_bayar=?, status=? WHERE id=?"
        );
        $stmt->execute([$trayekId, $jumlah, $total, $statusBaru, $id]);

        kirim(['status' => 'sukses', 'pesan' => 'Pemesanan berhasil diubah', 'total_bayar' => $total]);
    }

    // ---------- DELETE /pemesanan/{id} ----------
    if ($method === 'DELETE' && $id !== null) {
        if ($pengguna['role'] === 'operator') {
            kirim(['status' => 'error', 'pesan' => 'Akses ditolak: operator tidak dapat menghapus pemesanan'], 403);
        }
        $baris = ambil_pemesanan_atau_404($id, 'id, user_id');
        pastikan_pemilik_atau_petugas($baris, $pengguna);

        $stmt = $db->prepare("DELETE FROM pemesanan WHERE id = ?");
        $stmt->execute([$id]);

        kirim(['status' => 'sukses', 'pesan' => 'Pemesanan berhasil dihapus']);
    }

    kirim(['status' => 'error', 'pesan' => 'Method tidak diizinkan'], 405);
}

// ---------------------------------------------------------------------
// Bantuan
// ---------------------------------------------------------------------
function ambil_pemesanan_atau_404($id, $kolom)
{
    global $db;
    $stmt = $db->prepare("SELECT $kolom FROM pemesanan p WHERE p.id = ?");
    $stmt->execute([$id]);
    $baris = $stmt->fetch();
    if (!$baris) {
        kirim(['status' => 'error', 'pesan' => 'Pemesanan tidak ditemukan'], 404);
    }
    return $baris;
}

// Aturan kepemilikan: pemilik pesanan atau admin/operator boleh; selain itu 403.
function pastikan_pemilik_atau_petugas($baris, $pengguna)
{
    $petugas = in_array($pengguna['role'], ['admin', 'operator'], true);
    if (!$petugas && (int) $baris['user_id'] !== (int) $pengguna['sub']) {
        kirim(['status' => 'error', 'pesan' => 'Akses ditolak: pemesanan ini bukan milik Anda'], 403);
    }
}

function ambil_tarif_trayek($trayekId)
{
    global $db;
    $stmt = $db->prepare("SELECT id, tarif FROM trayek WHERE id = ?");
    $stmt->execute([$trayekId]);
    $trayek = $stmt->fetch();
    if (!$trayek) {
        kirim(['status' => 'error', 'pesan' => 'trayek_id tidak ditemukan'], 422);
    }
    return $trayek;
}

function validasi_bilangan($nilai, $nama)
{
    if ($nilai === null || !is_numeric($nilai) || (int) $nilai != $nilai || (int) $nilai < 1) {
        kirim(['status' => 'error', 'pesan' => "Field $nama wajib berupa bilangan bulat positif"], 422);
    }
    return (int) $nilai;
}

function validasi_jumlah_tiket($nilai)
{
    $jumlah = validasi_bilangan($nilai, 'jumlah_tiket');
    if ($jumlah > 10) {
        kirim(['status' => 'error', 'pesan' => 'jumlah_tiket maksimal 10 per pemesanan'], 422);
    }
    return $jumlah;
}
