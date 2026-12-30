# Proyek Akhir — API Trayek Bus (RouteFlow)

**Nama:** Lip  **NIM:** GANTI-NIM-ANDA
**Mata kuliah:** Pemrograman Web — Proyek Akhir
**Teknologi:** PHP 8 (PDO, cURL), MySQL/MariaDB, JWT HS256 (tanpa library tambahan), OpenAPI 3, Postman, HTML/CSS/JavaScript murni.

Aplikasi ini menyediakan API untuk pengelolaan trayek bus dan pemesanan tiket dengan tiga role (admin, operator, penumpang), serta client web responsif yang memakai API tersebut.

---

## 1. Struktur folder

```
api-trayek-bus/
├── server/        kode API (PHP)
│   ├── index.php          routing utama
│   ├── koneksi.php        koneksi database + pengaturan dari .env
│   ├── env.php            pembaca file .env
│   ├── jwt.php            pembuatan & pemeriksaan token JWT
│   ├── fungsi.php         logging, respons, autentikasi, otorisasi, paging, validasi
│   ├── rute/              auth, users, trayek, pemesanan, logs, cuaca
│   ├── .htaccess          rewrite URL (Apache)
│   ├── router.php         dipakai saat menjalankan `php -S` tanpa Apache
│   └── cache/             cache data cuaca (dibuat otomatis)
├── client/        client web (index.html)
├── database/      trayek.sql (struktur + data awal + akun uji)
├── docs/          openapi.yaml + index.html (Swagger UI)
├── postman/       koleksi Postman (.json, 31 request)
├── latihan/       contoh praktikum (JWT dan rate limit) — tidak dipakai aplikasi
├── .env.example   contoh pengaturan tanpa rahasia asli
├── docker-compose.yml, Dockerfile   (bonus Docker)
└── README.md
```

---

## 2. Cara menjalankan

### A. XAMPP / Laragon (cara utama)

Prasyarat: PHP 8.x dengan ekstensi **pdo_mysql**, **curl**, dan **mbstring** (ketiganya aktif secara default di XAMPP).

1. Ekstrak folder `api-trayek-bus` ke `C:\xampp\htdocs\` (atau `C:\laragon\www\`).
2. Jalankan **Apache** dan **MySQL** lewat XAMPP/Laragon.
3. Buat file `.env`: salin `.env.example` menjadi `.env` di folder `api-trayek-bus`, lalu isi `JWT_SECRET`. Untuk membuat secret acak:
   ```
   php -r "echo bin2hex(random_bytes(32));"
   ```
   Tempel hasilnya sebagai nilai `JWT_SECRET`. Jika `DB_PASS` di XAMPP kosong, biarkan kosong.
4. Buka **phpMyAdmin** → tab **Import** → pilih `database/trayek.sql` → **Go**.
5. Buka aplikasi:
   - Client: `http://localhost/api-trayek-bus/client/`
   - API (beranda): `http://localhost/api-trayek-bus/server/`
   - Dokumentasi Swagger: `http://localhost/api-trayek-bus/docs/`

> Client harus dibuka lewat Apache (`http://localhost/...`), bukan dengan membuka file `index.html` langsung, karena browser memblokir request dari file lokal.

### B. Docker (bonus)

```
cp .env.example .env        # isi JWT_SECRET dan DB_PASS
docker compose up -d --build
```

- API: `http://localhost:8080/api-trayek-bus/server/`
- Client: `http://localhost:8080/api-trayek-bus/client/`
- Swagger: `http://localhost:8080/api-trayek-bus/docs/`

Database diisi otomatis dari `database/trayek.sql` saat container pertama kali dibuat. Di dalam Docker, host database otomatis `db`.

### C. Tanpa Apache (uji cepat)

Dari folder `server/`, jalankan `php -S localhost:8000 router.php`. Pengaturan `.env` tetap diperlukan. Catatan: pada mode ini URL menjadi `http://localhost:8000/...` dan client perlu diarahkan ke alamat tersebut.

---

## 3. Akun uji

| Username | Password | Role |
|---|---|---|
| `admin` | `admin123` | admin |
| `operator` | `operator123` | operator |
| `budi` | `budi123` | penumpang |

Pendaftaran baru (`POST /auth/register`) selalu menghasilkan role **penumpang**. Role tidak dapat dipilih oleh klien.

Catatan keamanan: password akun uji hanya untuk praktikum. Password di database disimpan sebagai hash (`password_hash`), bukan teks asli.

---

## 4. Matriks akses

| Endpoint | Publik | Penumpang | Operator | Admin |
|---|:-:|:-:|:-:|:-:|
| `POST /auth/register` | ✔ | ✔ | ✔ | ✔ |
| `POST /auth/login` | ✔ | ✔ | ✔ | ✔ |
| `GET /auth/me` | | ✔ | ✔ | ✔ |
| `GET /users` | | 403 | 403 | ✔ |
| `PATCH /users/{id}/role` | | 403 | 403 | ✔ |
| `GET /trayek`, `GET /trayek/{id}` | | ✔ | ✔ | ✔ |
| `POST/PUT/DELETE /trayek` | | 403 | ✔ | ✔ |
| `GET /trayek/{id}/cuaca` | | ✔ | ✔ | ✔ |
| `GET /pemesanan` | | hanya miliknya | semua | semua |
| `GET /pemesanan/{id}` | | hanya miliknya | semua | semua |
| `POST /pemesanan` | | ✔ | ✔ | ✔ |
| `PUT /pemesanan/{id}` | | hanya miliknya, **tanpa** status | semua, termasuk status | semua, termasuk status |
| `DELETE /pemesanan/{id}` | | hanya miliknya | 403 | semua |
| `GET /logs` | | 403 | 403 | ✔ |

**Aturan kepemilikan data:** penumpang hanya dapat melihat dan mengubah pemesanan miliknya. Mencoba mengakses pemesanan orang lain menghasilkan 403.

**Aturan tambahan:**
- Admin tidak dapat mengubah role akunnya sendiri (403).
- Trayek yang masih memiliki pemesanan tidak dapat dihapus (409).
- Total harga pemesanan dihitung oleh server (tarif trayek × jumlah tiket). Nilai `total_bayar` dari klien diabaikan.

---

## 5. Endpoint dan kode status

Semua endpoint kecuali `POST /auth/register`, `POST /auth/login`, dan `GET /` membutuhkan header:

```
Authorization: Bearer <token>
```

**Ringkasan endpoint**

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/auth/register` | Daftar akun (201) |
| POST | `/auth/login` | Login, menerima JWT (200) |
| GET | `/auth/me` | Profil dari token |
| GET | `/users` | Daftar pengguna, paging, cari, sort (admin) |
| PATCH | `/users/{id}/role` | Ubah role (admin) |
| GET | `/trayek` | Daftar trayek: `?page=&limit=&q=&sort=` |
| GET | `/trayek/{id}` | Detail trayek |
| POST | `/trayek` | Tambah trayek (admin, operator) |
| PUT | `/trayek/{id}` | Ubah trayek (admin, operator) |
| DELETE | `/trayek/{id}` | Hapus trayek (admin, operator) |
| GET | `/trayek/{id}/cuaca` | Prakiraan cuaca kota tujuan (pihak ketiga) |
| GET | `/pemesanan` | Daftar pemesanan: `?page=&limit=&q=&sort=` |
| GET | `/pemesanan/{id}` | Detail pemesanan |
| POST | `/pemesanan` | Buat pemesanan |
| PUT | `/pemesanan/{id}` | Ubah pemesanan |
| DELETE | `/pemesanan/{id}` | Hapus pemesanan |
| GET | `/logs` | Riwayat request (admin): `?status=&username=&page=&limit=` |

**Parameter daftar:** `page` (mulai 1), `limit` (1–100, default 10), `q` (pencarian), `sort` (nama kolom; awali dengan `-` untuk menurun, mis. `sort=-tarif`).

**Kode status yang dipakai**

| Kode | Arti |
|---|---|
| 200 | Berhasil membaca, mengubah, atau menghapus |
| 201 | Berhasil membuat data |
| 400 | ID tidak valid atau body bukan JSON |
| 401 | Token tidak ada, rusak, atau kedaluwarsa; atau login gagal |
| 403 | Role tidak memiliki izin, atau data milik orang lain |
| 404 | Data atau endpoint tidak ditemukan |
| 409 | Data kembar (username, email, kode trayek) atau trayek masih dipakai pemesanan |
| 422 | Validasi input gagal |
| 429 | Rate limit terlampaui (lihat header `Retry-After`) |
| 503 | Layanan pihak ketiga gangguan dan tidak ada data cadangan |

---

## 6. Keamanan

- **Rahasia di `.env`:** password database dan `JWT_SECRET` dibaca dari `.env` (atau environment variable). Tidak ada rahasia di dalam kode. Aplikasi menolak berjalan jika `JWT_SECRET` belum diganti.
- **Password:** disimpan dengan `password_hash()` dan diperiksa dengan `password_verify()`.
- **Token JWT (HS256):** berisi `sub`, `username`, `role`, `iat`, `exp`. Masa berlaku maksimal 1 jam. Tanda tangan dan masa berlaku diperiksa di setiap request. Token yang role-nya diubah secara manual akan ditolak.
- **Pesan login seragam:** username tidak ada dan password salah menghasilkan pesan yang sama.
- **Rate limit:**
  - Login: 5 kali gagal per username per menit (429).
  - Umum: 120 request per IP per menit (429).
- **Prepared statement** di semua query yang menerima input pengguna. Kolom `sort` memakai daftar putih.
- **Logging:** setiap request dicatat di `log_api` beserta waktu, method, path, status, IP, username, dan durasi. Password dan token tidak pernah dicatat.
- **Penyimpanan token di client:** `sessionStorage`, dikirim di header `Authorization`. Token hilang saat tab ditutup.

---

## 7. API pihak ketiga

**Open-Meteo** (`api.open-meteo.com`), endpoint `GET /trayek/{id}/cuaca`.

- Server memanggil API dengan **PHP cURL**, bukan dari browser.
- **Timeout:** 5 detik (`CURLOPT_TIMEOUT`), koneksi 3 detik.
- **Pengolahan:** respons mentah diubah menjadi ringkasan 3 hari (suhu minimum dan maksimum, peluang hujan, dan keterangan).
- **Cache:** hasil disimpan 30 menit di `server/cache/` (dapat diatur lewat `CUACA_CACHE_DETIK`).
- **Penanganan gagal:** jika layanan gagal dan ada cache lama, data cache dikirim dengan `dari_cache: true` dan `peringatan`. Jika tidak ada cache, respons 503 dengan pesan yang jelas.
- **Logging:** setiap panggilan, berhasil atau gagal, dicatat di `log_api` dengan path `PIHAK-KETIGA api.open-meteo.com/...`.
- **API key:** tidak diperlukan oleh Open-Meteo. Tidak ada kunci di kode maupun di client.
- **Sumber dan lisensi:** data dicantumkan di setiap respons (`sumber`, `sumber_url`) dan di client. Open-Meteo menyediakan data dengan lisensi CC BY 4.0 dan gratis untuk penggunaan non-komersial. Proyek ini adalah tugas kuliah dan tidak dikomersialkan.

Layanan publik dapat berubah atau berhenti. Jika suatu saat tidak aktif, ganti dengan API lain dan catat di bagian ini.

---

## 8. Pengujian

**Postman:** impor `postman/api-trayek-bus.postman_collection.json`. Atur variabel `baseUrl` (default: `http://localhost/api-trayek-bus/server`), lalu jalankan dengan **Collection Runner** secara berurutan. Koleksi memiliki 31 request dengan test. Token disimpan otomatis ke variabel `token`, `tokenAdmin`, dan `tokenBudi` setelah login.

Request cuaca menerima 200 (data langsung atau cache) atau 503 (layanan pihak ketiga gangguan). Keduanya dianggap benar.

**Uji dari baris perintah** (Newman):
```
npx newman run postman/api-trayek-bus.postman_collection.json
```

**Swagger UI:** buka `/docs/`, klik **Authorize**, lalu isi token yang didapat dari `POST /auth/login` (format: `Bearer <token>`).

**Skenario demo yang disarankan:** daftar akun baru, lihat hash password di phpMyAdmin (tabel `users`), login, akses sebagai penumpang lalu coba aksi admin (403), login sebagai admin dan ubah role, panggil cuaca, dan buka halaman log.

---

## 9. Catatan pengumpulan

- Ganti `GANTI-NIM-ANDA` dan nama pada `client/index.html`, `docs/index.html`, `postman/*.json`, dan README ini.
- Pastikan file `.env` **tidak** ikut dikumpulkan. Yang dikumpulkan hanya `.env.example`.
- Nama ZIP mengikuti format `proyek-akhir-NIM`.

---

## 10. Pernyataan penggunaan AI

> *Draf — harap ditinjau dan disesuaikan dengan pengalaman Anda sendiri sebelum dikumpulkan.*

Dalam pengerjaan proyek ini saya menggunakan asisten AI (Claude) untuk membantu merancang struktur kode, menulis sebagian kode PHP dan JavaScript, menyusun dokumentasi OpenAPI, dan membuat koleksi Postman. Seluruh keputusan rancangan, konfigurasi, dan hasil akhir saya tinjau sendiri. Saya memahami alur autentikasi JWT, otorisasi berbasis role, dan logika setiap endpoint, serta dapat menjelaskan dan mengubahnya saat demo. Pengujian dilakukan dengan menjalankan API dan koleksi Postman terhadap database saya sendiri.

---

## 11. Keterbatasan yang diketahui

- Client menyimpan token di `sessionStorage`. Ini cukup untuk praktikum, tetapi aplikasi produksi sebaiknya memakai cookie `HttpOnly` dan HTTPS.
- Rate limit dihitung dari tabel `log_api`. Pada beban besar, sebaiknya memakai penyimpanan khusus (mis. Redis).
- Pengubahan status pemesanan tidak mengikuti alur bisnis yang ketat (mis. dari `dibatalkan` kembali ke `dibayar`). Hal ini disengaja untuk kesederhanaan.
