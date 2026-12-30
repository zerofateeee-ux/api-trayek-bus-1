<?php
// =====================================================================
// rute/cuaca.php  --  F6 API pihak ketiga: GET /trayek/{id}/cuaca
//
// Alur:
//   1. Ambil koordinat kota tujuan dari database.
//   2. Jika cache masih segar (CUACA_CACHE_DETIK) -> pakai cache.
//   3. Panggil Open-Meteo dari SERVER (PHP cURL), timeout 5 detik.
//   4. Olah respons (ringkas, beri keterangan) lalu simpan ke cache.
//   5. Gagal? -> pakai cache lama jika ada (dengan peringatan), kalau tidak ada -> 503.
//   Setiap panggilan (berhasil/gagal) dicatat ke log_api.
//
// Sumber: Open-Meteo.com, data bebas dipakai non-komersial dengan atribusi (CC BY 4.0).
// Open-Meteo tidak memerlukan API key.
// =====================================================================

const CUACA_HOST     = 'api.open-meteo.com';
const CUACA_TIMEOUT  = 5;   // detik, sesuai ketentuan modul (<= 5)
const CUACA_SUMBER   = 'Open-Meteo.com (lisensi CC BY 4.0)';
const CUACA_SUMBER_URL = 'https://open-meteo.com/';

function rute_cuaca($id, $pengguna)
{
    global $db;

    $stmt = $db->prepare("SELECT id, kode_trayek, tujuan, lat_tujuan, lng_tujuan FROM trayek WHERE id = ?");
    $stmt->execute([$id]);
    $trayek = $stmt->fetch();
    if (!$trayek) {
        kirim(['status' => 'error', 'pesan' => 'Trayek tidak ditemukan'], 404);
    }
    if ($trayek['lat_tujuan'] === null || $trayek['lng_tujuan'] === null) {
        kirim(['status' => 'error', 'pesan' => 'Koordinat tujuan belum diisi untuk trayek ini'], 422);
    }

    $dirCache   = dirname(__DIR__) . '/cache';
    $berkasCache = $dirCache . '/cuaca_' . $id . '.json';
    $ttl        = (int) env_cuaca_ttl();

    // 1) Cache masih segar -> langsung kirim
    if (is_file($berkasCache) && (time() - filemtime($berkasCache)) < $ttl) {
        $data = json_decode(file_get_contents($berkasCache), true);
        if (is_array($data)) {
            $data['dari_cache'] = true;
            kirim(['status' => 'sukses', 'pesan' => 'Data cuaca dari cache', 'data' => $data]);
        }
    }

    // 2) Panggil API pihak ketiga dari server
    $url = 'https://' . CUACA_HOST . '/v1/forecast?' . http_build_query([
        'latitude'      => (float) $trayek['lat_tujuan'],
        'longitude'     => (float) $trayek['lng_tujuan'],
        'daily'         => 'temperature_2m_max,temperature_2m_min,precipitation_probability_max',
        'timezone'      => 'Asia/Jakarta',
        'forecast_days' => 3,
    ]);

    $mulai = microtime(true);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => CUACA_TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT      => 'api-trayek-bus-praktikum/1.0',
    ]);
    $body   = curl_exec($ch);
    $errno  = curl_errno($ch);
    $kodeHttp = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $pesanCurl = $errno ? curl_error($ch) : '';
    curl_close($ch);

    $durasi = (int) round((microtime(true) - $mulai) * 1000);

    $json = ($errno === 0 && $kodeHttp === 200 && $body !== false) ? json_decode($body, true) : null;

    // 3) Gagal -> log, lalu fallback ke cache lama atau 503
    if (!is_array($json) || !isset($json['daily'])) {
        $alasan = $errno ? 'GAGAL: ' . $pesanCurl : 'GAGAL: HTTP ' . $kodeHttp;
        catat_panggilan_luar(CUACA_HOST . '/v1/forecast', $errno || $kodeHttp === 0 ? 503 : $kodeHttp, $alasan, $durasi);

        if (is_file($berkasCache)) {
            $data = json_decode(file_get_contents($berkasCache), true);
            if (is_array($data)) {
                $data['dari_cache']  = true;
                $data['peringatan']  = 'Layanan cuaca sedang gangguan. Menampilkan data terakhir yang tersimpan.';
                kirim(['status' => 'sukses', 'pesan' => 'Data cuaca dari cache (layanan gangguan)', 'data' => $data]);
            }
        }

        kirim(['status' => 'error', 'pesan' => 'Layanan cuaca sedang tidak tersedia. Coba lagi nanti.'], 503);
    }

    // 4) Olah respons: ubah ke bentuk yang mudah dipakai client
    $daily = $json['daily'];
    $ringkasan = [];
    foreach (($daily['time'] ?? []) as $i => $tanggal) {
        $peluang = (int) ($daily['precipitation_probability_max'][$i] ?? 0);
        $ringkasan[] = [
            'tanggal'            => $tanggal,
            'suhu_min_c'         => round((float) ($daily['temperature_2m_min'][$i] ?? 0), 1),
            'suhu_maks_c'        => round((float) ($daily['temperature_2m_max'][$i] ?? 0), 1),
            'peluang_hujan_persen' => $peluang,
            'keterangan'         => $peluang >= 60 ? 'Kemungkinan hujan tinggi, bawa payung'
                                  : ($peluang >= 30 ? 'Berpotensi hujan ringan' : 'Umumnya cerah atau berawan'),
        ];
    }

    $data = [
        'trayek'     => $trayek['kode_trayek'],
        'tujuan'     => $trayek['tujuan'],
        'koordinat'  => ['lat' => (float) $trayek['lat_tujuan'], 'lng' => (float) $trayek['lng_tujuan']],
        'ringkasan'  => $ringkasan,
        'sumber'     => CUACA_SUMBER,
        'sumber_url' => CUACA_SUMBER_URL,
        'diambil_pada' => date('c'),
        'dari_cache' => false,
    ];

    // Simpan cache (data cadangan untuk saat layanan gangguan)
    if (!is_dir($dirCache)) {
        @mkdir($dirCache, 0775, true);
    }
    @file_put_contents($berkasCache, json_encode($data, JSON_UNESCAPED_UNICODE));

    catat_panggilan_luar(CUACA_HOST . '/v1/forecast', 200, 'Berhasil', $durasi);

    kirim(['status' => 'sukses', 'pesan' => 'Data cuaca berhasil diambil', 'data' => $data]);
}

function env_cuaca_ttl()
{
    return env('CUACA_CACHE_DETIK', 1800);
}
