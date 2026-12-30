<?php
// =====================================================================
// env.php  --  Membaca pengaturan rahasia dari file .env (di root proyek)
//
// Urutan pencarian nilai:
//   1) environment variable sistem (dipakai Docker / server produksi)
//   2) file ../.env  (format: KUNCI=nilai, baris # adalah komentar)
//   3) nilai default
//
// Dengan begitu password database dan JWT_SECRET TIDAK ditulis di kode.
// =====================================================================

function env($kunci, $default = null)
{
    static $isiFile = null;

    $dariSistem = getenv($kunci);
    if ($dariSistem !== false && $dariSistem !== '') {
        return $dariSistem;
    }

    if ($isiFile === null) {
        $isiFile = [];
        $berkas  = dirname(__DIR__) . '/.env';
        if (is_readable($berkas)) {
            foreach (file($berkas, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $baris) {
                $baris = trim($baris);
                if ($baris === '' || $baris[0] === '#' || strpos($baris, '=') === false) {
                    continue;
                }
                list($k, $v) = explode('=', $baris, 2);
                $isiFile[trim($k)] = trim($v, " \t\"'");
            }
        }
    }

    return $isiFile[$kunci] ?? $default;
}
