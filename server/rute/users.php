<?php
// =====================================================================
// rute/users.php  --  F2 Jenis akun: manajemen user (khusus admin)
//   GET   /users                 -> daftar user (?page=&limit=&q=&sort=)
//   PATCH /users/{id}/role       -> ubah role user
// =====================================================================

function rute_users($method, $bagian, $input, $pengguna)
{
    global $db;

    wajib_peran(['admin'], $pengguna);   // operator & penumpang -> 403

    $id    = $bagian[1] ?? null;
    $aksi  = $bagian[2] ?? null;

    // ---------- GET /users ----------
    if ($id === null && $method === 'GET') {
        $pg    = baca_paginasi();
        $q     = ambil_q();
        $order = baca_urutan(['id' => 'id', 'username' => 'username', 'nama' => 'nama', 'created_at' => 'created_at'], '-id');

        $where  = '';
        $params = [];
        if ($q !== '') {
            $where  = 'WHERE username LIKE ? OR nama LIKE ? OR email LIKE ?';
            $params = ["%$q%", "%$q%", "%$q%"];
        }

        $stmt = $db->prepare("SELECT COUNT(*) FROM users $where");
        $stmt->execute($params);
        $total = $stmt->fetchColumn();

        $stmt = $db->prepare(
            "SELECT id, nama, username, email, role, created_at
             FROM users $where ORDER BY $order
             LIMIT {$pg['limit']} OFFSET {$pg['offset']}"
        );
        $stmt->execute($params);

        kirim_daftar($stmt->fetchAll(), $pg, $total);
    }

    // ---------- PATCH /users/{id}/role ----------
    if ($method === 'PATCH' && $id !== null && $aksi === 'role' && !isset($bagian[3])) {
        $id = validasi_id($id);

        if (!isset($input['role']) || !in_array($input['role'], ['admin', 'operator', 'penumpang'], true)) {
            kirim(['status' => 'error', 'pesan' => 'Role tidak valid. Pilihan: admin, operator, penumpang'], 422);
        }

        if ($id === (int) $pengguna['sub']) {
            kirim(['status' => 'error', 'pesan' => 'Tidak dapat mengubah role sendiri'], 403);
        }

        $stmt = $db->prepare("UPDATE users SET role = ? WHERE id = ?");
        $stmt->execute([$input['role'], $id]);

        if ($stmt->rowCount() === 0) {
            $stmt = $db->prepare("SELECT id FROM users WHERE id = ?");
            $stmt->execute([$id]);
            if (!$stmt->fetch()) {
                kirim(['status' => 'error', 'pesan' => 'Pengguna tidak ditemukan'], 404);
            }
        }

        kirim(['status' => 'sukses', 'pesan' => 'Role berhasil diubah', 'data' => ['id' => $id, 'role' => $input['role']]]);
    }

    kirim(['status' => 'error', 'pesan' => 'Endpoint atau method tidak ditemukan'], 404);
}
