# Label Inspection — Frontend (Laravel)

Aplikasi frontend **Label Inspection System**: platform inspeksi mutu label garmen otomatis berbasis kamera beresolusi tinggi (Native Sensor FHD/4K), **Auto-Detect & Auto-Deskew OpenCV (Opsi C)** untuk pemotongan otomatis 2 label per sisi (*FRONT* + *BACK*), ekstraksi teks OCR paralel via layanan eksternal FastAPI, komparasi hasil Check terhadap Reference (RapidFuzz / Gemini Flash AI), serta **Manajemen User & Role RBAC (Admin / Operator QC)**.

> Repo ini hanya berisi **kode aplikasi**. Dokumen perencanaan internal
> (`planning/*.md`, roadmap checkpoint) sengaja tidak di-push — pelacakan
> tugas berjalan lewat **GitHub Issues** di repo ini.

---

## 1. Tech Stack

| Lapisan | Teknologi (terverifikasi dari kode) |
|---|---|
| Backend | Laravel `^8.75`, PHP `^7.3\|^8.0` (standar produksi: **PHP 8.1**), Guzzle 7 |
| Auth & RBAC | Laravel Sanctum `^2.11`, token Bearer di `sessionStorage`, Role `admin` & `operator` + status `is_active` |
| Database | MySQL 8.0 / MariaDB 10.4+, database `label_inspection` |
| Frontend | Blade templates + Tailwind CSS via CDN + **Vanilla JS only** |
| Kamera & Visi | WebRTC Native Sensor Resolution (hingga 4K UHD), Freeze Frame Canvas, Rotasi Manual (0°, 90°, 180°, 270°) |
| JS runtime | `public/js/*.js` dimuat langsung via `<script>` (bukan Mix) |
| Asset build | Laravel Mix 6 (opsional, lihat peringatan §8) |
| OCR/AI | Layanan eksternal FastAPI di `127.0.0.1:9000` (OpenCV Auto-Detect, Multi-Model OCR, Similarity Engine) |
| Env lokal | Laragon (Windows), `php artisan serve` → `http://localhost:8000` |

Aturan arsitektur yang dijaga: **tanpa framework JS** (no React/Vue/Alpine/jQuery),
**tanpa CSS framework selain Tailwind CDN**, semua interaksi kamera, preview, dan
render hasil berjalan **client-side** secara ringan untuk mendukung mini-PC industri pabrik.

---

## 2. Alur, Halaman & Role RBAC

### 2.1 Daftar Halaman

| Route | Halaman | Akses Role | Fungsi |
|---|---|---|---|
| `/` | Landing | Publik | Halaman publik pengenalan sistem |
| `/login` | Sign In | Publik | Login **NIK Karyawan 9 digit** (tanpa password), validasi status aktif (`is_active`), tema biru `#0284C7` |
| `/dashboard` | Dashboard | Admin & Operator | Kartu menu: **Reference**, **Checking**, dan **Manajemen User** (khusus Admin) |
| `/reference` | Reference | Admin & Operator (Hapus: khusus Admin) | Pemilihan kamera native, capture FRONT → BACK, rotasi manual, **OpenCV Auto-Detect & Deskew (Opsi C)** → review kotak hijau (*bounding box*) + crop Label 1 & 2 → OCR paralel (~2–4 dtk) → simpan instan tanpa re-OCR → kelola Choose/Library |
| `/check` | Check Label | Admin & Operator | 2 sesi pemotretan (Sesi 1 FRONT → Slot 1 & 2, Sesi 2 BACK → Slot 3 & 4) dengan Auto-Detect OpenCV (`template_id: 'AUTO'`), eksekusi paralel multi-worker (~4–6 dtk), compare-similarity & Gemini visual diff, serta tombol **Cek Ulang Status Hasil** (*One-Click Status Recovery*) |
| `/users` | Manajemen User | **Khusus Admin QC** | CRUD akun karyawan (NIK 9 digit, Nama, Role `admin`/`operator`), fast-toggle status aktif/nonaktif, filter role, pencarian real-time, dan pencabutan token Sanctum instan saat akun dinonaktifkan |

### 2.2 Autentikasi & Matriks Hak Akses (RBAC)

- **Login:** cukup kirim NIK 9 digit ke `POST /api/login` → terima `{ token, user }`.
- Token Sanctum berlaku **60 menit**; token lama otomatis dihapus setiap login baru.
- Jika akun berstatus nonaktif (`is_active = false`), login dan request API ditolak dengan HTTP `403 Forbidden (account_inactive)`, serta seluruh token aktif langsung dicabut.
- Semua halaman privat memanggil `App.protectPage()` (cek `GET /api/user`, auto-inject badge role `Admin QC` / `Operator QC`, redirect ke `/login` bila 401/403).
- **Proteksi Hapus Reference:** Operator QC dapat membuat dan memilih Reference, namun tombol & endpoint hapus Reference (`DELETE /api/references/*`) dikunci khusus **Admin QC**.

**Akun test bawaan (seeder, DEV ONLY):**

| NIK | Nama | Role | Status |
|---|---|---|---|
| `000000001` | Admin | `admin` | Aktif |
| `000000002` | Operator QC 1 | `operator` | Aktif |
| `000000000` | Dev Operator | `operator` | Aktif |

---

## 3. Syarat (Prerequisites)

- **PHP 8.1** (direkomendasikan; hindari PHP 8.2+ karena deprecation dynamic properties pada Laravel 8) + ekstensi standar (`pdo_mysql`, `mbstring`, `openssl`, `curl`, `gd`, `fileinfo`)
- Composer 2
- MySQL/MariaDB (via Laragon atau standalone)
- Node.js + NPM **hanya bila perlu compile asset Mix** (opsional)
- Layanan FastAPI OCR & Computer Vision di `http://127.0.0.1:9000`

---

## 4. Setup Cepat (Fresh Clone)

```powershell
# 1. Clone & masuk direktori
git clone https://github.com/IlhamAjiIrawan/label-inspection-frontend.git
cd label-inspection-frontend

# 2. Install dependency PHP
composer install

# 3. Siapkan environment (JANGAN pernah commit file .env)
copy .env.example .env
php artisan key:generate

# 4. Buat database MySQL bernama label_inspection, lalu sesuaikan .env:
#    DB_HOST=127.0.0.1  DB_PORT=3306  DB_DATABASE=label_inspection
#    DB_USERNAME=root   DB_PASSWORD=(password mysql lokalmu)

# 5. Migrasi + seed akun test
php artisan migrate --seed

# 6. Jalankan server
php artisan serve --port=8000
# Buka http://localhost:8000/login lalu login dengan NIK 000000001 (Admin) atau 000000002 (Operator)
```

Akses dari HP/tablet/PC lain satu jaringan:

```powershell
php artisan serve --host=0.0.0.0 --port=8000
```

---

## 5. Konfigurasi `.env` Penting

Salin dari `.env.example`. Nilai sensitif **wajib diganti di tiap environment**
dan tidak boleh di-commit (repo ini me-ignore `.env`).

| Key | Kegunaan | Default lokal |
|---|---|---|
| `DB_DATABASE` | Nama database MySQL | `label_inspection` |
| `TEST_SIGNAL_URL` | Endpoint status & upload OCR FastAPI | `http://127.0.0.1:9000/api/test/status` |
| `OCR_CALLBACK_API_KEY` / `OCR_CALLBACK_SECRET` | Verifikasi webhook `X-API-Key` + HMAC-SHA256 | ganti dengan secret acak (sinkron FastAPI) |
| `OCR_POLL_TIMEOUT` / `OCR_POLL_INTERVAL` | Batas & jeda polling hasil OCR (detik) | `150` / `1` |
| `OCR_LONGPOLL_WAIT` | Parameter `?wait=` ke FastAPI (`0` wajib untuk `php artisan serve` single-thread agar tidak memblokir webhook callback) | `0` |
| `CHECK_EXTERNAL_URL` / `CHECK_OCR_URL` | Forward capture & trigger OCR Check ke FastAPI | port `9000` |
| `FASTAPI_REF_LIBRARY_URL` | Endpoint Reference Library & OpenCV Auto-Detect (FastAPI) | `http://127.0.0.1:9000` |
| `CHECK_CAPTURE_MAX_SIZE` | Batas upload per capture (KB) | `5120` |

> Detail tiap variabel + komentar ada di `.env.example` — itu satu-satunya
> referensi config yang di-push ke repo.

---

## 6. Struktur Proyek

```
app/Http/Controllers/Api/   Auth, UserController (CRUD RBAC), Reference,
                            CheckCapture, CheckSplitOcr, CheckOcrCallback,
                            CheckCompareCallback, OcrCallback, LabelCapture, TestSignal
app/Http/Middleware/        EnsureUserIsAdmin, CheckUserActive
app/Models/                 User (nik, role, is_active), Reference, ReferenceOcrResult,
                            CheckingSession, CheckCapture, CheckOcrResult, LabelCapture
app/Providers/              RouteServiceProvider (Named Rate Limiters anti-429)
app/Services/               Guzzle clients ke FastAPI (OCR, external, FastApiReferenceLibrary)
routes/api.php              Endpoint API (auth:sanctum; named throttles; webhook publik via HMAC)
routes/web.php              6 halaman: /, /login, /dashboard, /reference, /check, /users
resources/views/            Blade: layouts/app + landing/login/dashboard/reference/check/users
public/js/                  RUNTIME JS (app.js, login.js, dashboard.js, reference.js,
                            check.js, users.js) — dimuat langsung, BUKAN Mix
resources/js|css/           SUMBER Mix (jangan disamakan dengan public/js!)
database/migrations/        Skema: users(nik, role, is_active), references(+name/session/
                            active/library/template_id), checking_sessions, check_captures
                            (+gemini_diffs_json/critical_diff_count), check_ocr_results, dsb.
tests/                      Example suite (smoke test)
```

### API Utama & Named Rate Limiters (`RouteServiceProvider`)

Untuk mendukung eksekusi OCR paralel Label 1 & Label 2 tanpa terkena error `429 Too Many Requests`, route menggunakan **Named Rate Limiters** terpisah:

- **Auth & Profil:** `POST /api/login` (`throttle:login`, 5/mnt) · `POST /api/logout` · `GET /api/user`
- **Manajemen User (Khusus Admin):** `GET/POST /api/users`, `PUT/DELETE /api/users/{id}`, `PATCH /api/users/{id}/toggle-active`
- **Auto-Detect & OCR Preview Acuan:**
  - `POST /api/references/auto-detect-preview` (OpenCV Opsi C via FastAPI `detect-regions`)
  - `POST /api/ocr/preview` (`throttle:ocr-preview`, **60 req/mnt**)
  - `GET /api/ocr/{filename}` & `GET /api/test/ocr-status` (`throttle:ocr-status`, **180 req/mnt**)
- **References & Library:** `GET/POST /api/references` (mendukung prefill teks OCR preview tanpa re-OCR), `/latest`, `/session/{key}`, `/batch`, `/activate`, `/import`, `/references-library*` (DELETE dibatasi khusus role `admin`)
- **Split-OCR Check:** `POST /api/check/split-preview` (`throttle:split-preview`, 30/mnt) → polling `GET /api/check/split-ocr-status` (`throttle:split-status`, 120/mnt)
- **Check Sessions:** `POST /api/check/captures` (mendukung `template_id: 'AUTO'` & auto-cleanup gambar sesi lama), `GET /api/check/sessions/{id}` (`throttle:sessions-show`, 60/mnt), `.../process`, `.../compare-similarity`, `.../compare-result`
- **Webhook Publik** (tanpa Sanctum, verifikasi `X-API-Key` + HMAC-SHA256): `POST /api/ocr/callback`, `/api/check/ocr/callback`, `/api/check/compare/callback`

---

## 7. Perintah Harian

```powershell
php artisan serve --port=8000            # server dev :8000
php artisan migrate                      # migrasi baru
php artisan migrate --seed               # migrasi + akun test
php artisan view:clear                   # wajib tiap ubah Blade/JS
php artisan route:clear                  # wajib tiap ubah routes/RouteServiceProvider
php artisan cache:clear                  # reset throttle / cache aplikasi
php artisan test --filter=Example        # smoke test (harus 2 passed)
node --check public/js/check.js          # validasi sintaks JS
node --check public/js/reference.js
node --check public/js/users.js
php -l routes/api.php                    # validasi sintaks PHP
```

Checklist tiap perubahan Blade/JS: sintaks OK → `view:clear` → smoke test
2 passed → grep pastikan ID Blade baru unik → uji manual 360/768/1280px
tanpa scroll-x.

---

## 8. ⚠️ Peringatan Penting

1. **`resources/js/app.js` ≠ `public/js/app.js`.** File sumber Mix (24 byte)
   dan file runtime auth helpers hanya kebetulan bernama sama.
   `webpack.mix.js` meng-output ke `public/js` — **jangan jalankan
   `npm run dev/prod` tanpa backup `public/js/`**, hasilnya menimpa JS runtime.
2. **Named Rate Limiters (`RouteServiceProvider.php`)**: Limiter `ocr-preview` (60/mnt) dan `ocr-status` (180/mnt) telah dikonfigurasi khusus untuk mengakomodasi OCR paralel Label 1 & Label 2 dengan interval polling `1800ms`. Jangan kembalikan ke throttle numerik gabungan `throttle:30,1` karena akan memicu HTTP 429 saat dual-label berjalan bersamaan.
3. **Single-Thread `php artisan serve` (`OCR_LONGPOLL_WAIT=0`)**: Jangan menaikkan `OCR_LONGPOLL_WAIT` di atas `0` jika menjalankan Laravel dengan `php artisan serve`, karena koneksi long-poll akan menahan worker tunggal PHP dan memblokir masuknya webhook callback dari FastAPI.
4. **Jangan ubah skema DB** tanpa migration baru + persetujuan; jangan tambah
   package Composer/NPM tanpa persetujuan.

---

## 9. Troubleshooting

| Gejala | Penyebab umum & solusi |
|---|---|
| `401` lalu dilempar ke `/login` | Token 60 menit kedaluwarsa / belum login → login ulang dengan NIK |
| `403 Akun Anda telah dinonaktifkan` | Status `is_active` user diubah menjadi nonaktif oleh Admin → hubungi Admin QC untuk mengaktifkan di `/users` |
| Pesan `"Terlalu cepat Label 1 - tunggu 60 detik"` (`429`) | Cache route/limiter lama masih aktif → jalankan `php artisan route:clear` dan `php artisan cache:clear`, serta pastikan `POST_RATE_LIMIT_REQUESTS=20` di `.env` FastAPI |
| Halaman berubah tapi tampilan lama | Cache Blade/JS → `php artisan view:clear`; JS memakai `?v=filemtime` otomatis |
| `SQLSTATE` saat migrate | Database `label_inspection` belum dibuat / kredensial `.env` salah |
| Auto-detect / OCR / compare gagal total | FastAPI `127.0.0.1:9000` belum dijalankan → nyalakan server FastAPI |
| Status Check menggantung saat jaringan sempat putus | Klik tombol **"Cek Ulang Status Hasil"** (*One-Click Status Recovery*) pada halaman `/check` tanpa perlu foto ulang |

---

## 10. Pelacakan Tugas & Keamanan

- Backlog + bug terbuka dilacak di **GitHub Issues** repo ini.
- **Tidak di-push ke repo:** `.env`, `planning/*.md`, roadmap checkpoint,
  isi `storage/` (captures/logs), `vendor/`, `node_modules/`.
- Ganti `OCR_CALLBACK_API_KEY/SECRET` di production; webhook callback
  memverifikasi `X-API-Key` + HMAC-SHA256.
- Akun NIK `000000000/1/2` hanya untuk development.

## Lisensi

Framework Laravel berlisensi [MIT](https://opensource.org/licenses/MIT).
Kode aplikasi di repo ini mengikuti lisensi yang sama kecuali dinyatakan lain.
