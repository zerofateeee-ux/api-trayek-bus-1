<?php
// =====================================================================
// rute/trayek.php  --  F4 CRUD objek UTS (resource utama)
//   GET    /trayek                 semua role   (?page=&limit=&q=&sort=)
//   GET    /trayek/{id}           semua role
//   POST   /trayek                 admin, operator
//   PUT    /trayek/{id}           admin, operator
//   DELETE /trayek/{id}           admin, operator
//   GET    /trayek/{id}/cuaca     semua role (F6, lihat rute/cuaca.php)
// =====================================================================

// Kolom yang boleh dipakai untuk ?sort= (whitelist)
const KOLOM_URUT_TRAYEK = [
    'id'          => 'id',
    'kode_trayek' => 'kode_trayek',
    'nama_trayek' => 'nama_trayek',
    'asal'        => 'asal',
    'tujuan'      => 'tujuan',
    'tarif'       => 'tarif',
    'created_at'  => 'created_at',
];

function rute_trayek($method, $bagian, $input, $pengguna)
{
    global $db;

    $id   = $bagian[1] ?? null;
    $aksi = $bagian[2] ?? null;

    // GET /trayek/{id}/cuaca
    if ($aksi === 'cuaca') {
        if ($method !== 'GET') kirim(['status' => 'error', 'pesan' => 'Method tidak diizinkan'], 405);
        return rute_cuaca(validasi_id($id), $pengguna);
    }

    $kolom = 'id, kode_trayek, nama_trayek, asal, tujuan, tarif, lat_tujuan, lng_tujuan, created_at';

    // ---------- GET /trayek ----------
    if ($method === 'GET' && $id === null) {
        $pg    = baca_paginasi();
        $q     = ambil_q();
        $order = baca_urutan(KOLOM_URUT_TRAYEK, '-id');

        $where  = '';
        $params = [];
        if ($q !== '') {
            $where  = 'WHERE kode_trayek LIKE ? OR nama_trayek LIKE ? OR asal LIKE ? OR tujuan LIKE ?';
            $params = ["%$q%", "%$q%", "%$q%", "%$q%"];
        }

        $stmt = $db->prepare("SELECT COUNT(*) FROM trayek $where");
        $stmt->execute($params);
        $total = $stmt->fetchColumn();

        $stmt = $db->prepare(
            "SELECT $kolom FROM trayek $where ORDER BY $order
             LIMIT {$pg['limit']} OFFSET {$pg['offset']}"
        );
        $stmt->execute($params);

        kirim_daftar($stmt->fetchAll(), $pg, $total);
    }

    // Untuk operasi berikutnya, ID wajib valid.
    if ($id !== null) {
        $id = validasi_id($id);
    }

    // ---------- GET /trayek/{id} ----------
    if ($method === 'GET' && $id !== null) {
        kirim(['status' => 'sukses', 'data' => ambil_trayek_atau_404($id, $kolom)]);
    }

    // ---------- POST /trayek ----------
    if ($method === 'POST' && $id === null) {
        wajib_peran(['admin', 'operator'], $pengguna);
        $data = validasi_trayek($input);
        pastikan_kode_unik($data['kode_trayek'], null);

        $stmt = $db->prepare(
            "INSERT INTO trayek (kode_trayek, nama_trayek, asal, tujuan, tarif, lat_tujuan, lng_tujuan)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $data['kode_trayek'], $data['nama_trayek'], $data['asal'], $data['tujuan'],
            $data['tarif'], $data['lat_tujuan'], $data['lng_tujuan']
        ]);

        kirim([
            'status' => 'sukses',
            'pesan'  => 'Trayek berhasil ditambahkan',
            'id'     => (int) $db->lastInsertId()
        ], 201);
    }

    // ---------- PUT /trayek/{id} ----------
    if ($method === 'PUT' && $id !== null) {
        wajib_peran(['admin', 'operator'], $pengguna);
        ambil_trayek_atau_404($id, 'id');
        $data = validasi_trayek($input);
        pastikan_kode_unik($data['kode_trayek'], $id);

        $stmt = $db->prepare(
            "UPDATE trayek SET kode_trayek=?, nama_trayek=?, asal=?, tujuan=?,
             tarif=?, lat_tujuan=?, lng_tujuan=? WHERE id=?"
        );
        $stmt->execute([
            $data['kode_trayek'], $data['nama_trayek'], $data['asal'], $data['tujuan'],
            $data['tarif'], $data['lat_tujuan'], $data['lng_tujuan'], $id
        ]);

        kirim(['status' => 'sukses', 'pesan' => 'Trayek berhasil diubah']);
    }

    // ---------- DELETE /trayek/{id} ----------
    if ($method === 'DELETE' && $id !== null) {
        wajib_peran(['admin', 'operator'], $pengguna);
        ambil_trayek_atau_404($id, 'id');

        try {
            $stmt = $db->prepare("DELETE FROM trayek WHERE id = ?");
            $stmt->execute([$id]);
        } catch (PDOException $e) {
            // Trayek yang sudah punya pemesanan tidak boleh dihapus (foreign key).
            if ($e->getCode() === '23000') {
                kirim(['status' => 'error', 'pesan' => 'Trayek tidak dapat dihapus karena masih memiliki pemesanan'], 409);
            }
            throw $e;
        }

        kirim(['status' => 'sukses', 'pesan' => 'Trayek berhasil dihapus']);
    }

    kirim(['status' => 'error', 'pesan' => 'Method tidak diizinkan'], 405);
}

// ---------------------------------------------------------------------
// Bantuan
// ---------------------------------------------------------------------
function ambil_trayek_atau_404($id, $kolom)
{
    global $db;
    $stmt = $db->prepare("SELECT $kolom FROM trayek WHERE id = ?");
    $stmt->execute([$id]);
    $baris = $stmt->fetch();
    if (!$baris) {
        kirim(['status' => 'error', 'pesan' => 'Trayek tidak ditemukan'], 404);
    }
    return $baris;
}

function pastikan_kode_unik($kode, $idKecuali)
{
    global $db;
    $stmt = $db->prepare("SELECT id FROM trayek WHERE kode_trayek = ? AND id <> ?");
    $stmt->execute([$kode, (int) $idKecuali]);
    if ($stmt->fetch()) {
        kirim(['status' => 'error', 'pesan' => 'Kode trayek sudah digunakan'], 409);
    }
}

// Validasi input trayek -> mengembalikan data yang sudah dibersihkan (422 jika gagal).
function validasi_trayek($input)
{
    foreach (['kode_trayek', 'nama_trayek', 'asal', 'tujuan', 'tarif'] as $f) {
        if (!isset($input[$f]) || (is_string($input[$f]) && trim($input[$f]) === '')) {
            kirim(['status' => 'error', 'pesan' => "Field $f wajib diisi"], 422);
        }
    }

    $kode = trim((string) $input['kode_trayek']);
    if (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $kode)) {
        kirim(['status' => 'error', 'pesan' => 'Kode trayek 3–20 karakter (huruf, angka, atau -)'], 422);
    }

    $nama  = trim((string) $input['nama_trayek']);
    $asal  = trim((string) $input['asal']);
    $tujuan = trim((string) $input['tujuan']);
    if (mb_strlen($nama) > 100 || mb_strlen($asal) > 100 || mb_strlen($tujuan) > 100) {
        kirim(['status' => 'error', 'pesan' => 'Nama, asal, dan tujuan maksimal 100 karakter'], 422);
    }

    if (!is_numeric($input['tarif']) || (float) $input['tarif'] < 0 || (float) $input['tarif'] > 99999999.99) {
        kirim(['status' => 'error', 'pesan' => 'Tarif tidak valid (angka, minimal 0)'], 422);
    }

    // Koordinat tujuan bersifat opsional, tetapi jika diisi harus lengkap dan benar rentangnya.
    $lat = $input['lat_tujuan'] ?? null;
    $lng = $input['lng_tujuan'] ?? null;
    if ($lat === '' ) $lat = null;
    if ($lng === '') $lng = null;
    if (($lat === null) !== ($lng === null)) {
        kirim(['status' => 'error', 'pesan' => 'lat_tujuan dan lng_tujuan harus diisi berdua'], 422);
    }
    if ($lat !== null) {
        if (!is_numeric($lat) || abs((float) $lat) > 90 || !is_numeric($lng) || abs((float) $lng) > 180) {
            kirim(['status' => 'error', 'pesan' => 'Koordinat tidak valid (lat -90..90, lng -180..180)'], 422);
        }
        $lat = round((float) $lat, 6);
        $lng = round((float) $lng, 6);
    }

    return [
        'kode_trayek' => $kode,
        'nama_trayek' => $nama,
        'asal'        => $asal,
        'tujuan'      => $tujuan,
        'tarif'       => round((float) $input['tarif'], 2),
        'lat_tujuan'  => $lat,
        'lng_tujuan'  => $lng
    ];
}
