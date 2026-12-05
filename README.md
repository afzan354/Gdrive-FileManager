# DocsDrive — Minimal PHP File Manager dengan Penyimpanan Google Drive

**DocsDrive** adalah paket kode minimal (*standalone*) untuk menyimpan, mengunduh, mengganti nama, dan menghapus file langsung di **Google Drive** menggunakan **PHP 8+**, **MySQL**, dan library resmi **`google/apiclient`** — lengkap dengan halaman pengaturan kredensial (`credentials.json`), otorisasi OAuth 2.0 (Refresh Token otomatis), manajemen folder, *resumable upload* untuk file besar, dan streaming download hemat RAM.

---

## Daftar Link Penting (Quick Links)

| Keperluan | Link Langsung |
| --- | --- |
| Google Cloud Console (Dashboard) | https://console.cloud.google.com/ |
| Buat Project Baru Google Cloud | https://console.cloud.google.com/projectcreate |
| Aktifkan Google Drive API | https://console.cloud.google.com/apis/library/drive.googleapis.com |
| OAuth Consent Screen (Google Auth Platform) | https://console.cloud.google.com/auth/overview |
| Audience — Test Users & Publish App | https://console.cloud.google.com/auth/audience |
| OAuth Clients / Credentials | https://console.cloud.google.com/apis/credentials |
| Google Drive (cek folder & file) | https://drive.google.com/ |
| Cabut / Reset Izin Aplikasi Google | https://myaccount.google.com/permissions |
| Download Composer | https://getcomposer.org/download/ |
| Dokumentasi Resmi Google Drive API (PHP) | https://developers.google.com/drive/api/quickstart/php |

---

## Struktur Folder `docsdrive`

```text
docsdrive/
├── composer.json        # Daftar library (google/apiclient + pembersihan otomatis agar vendor ramping)
├── config.php           # Pengaturan DB, BASE_URL, login, enkripsi, CSRF, dan helper google_client()
├── database.sql         # 3 tabel minimal: settings, gdrive_folders, user_files
├── setup.php            # Halaman Pengaturan: upload credentials.json, OAuth Connect/Disconnect, CRUD Folder
├── oauth_callback.php   # Penerima callback dari Google OAuth untuk menyimpan refresh_token ke DB
├── index.php            # File Manager: daftar folder, upload multi-file (resumable), pencarian, pagination
├── download.php         # Streaming download & preview inline aman dari Google Drive
├── rename.php           # Ganti nama file di Google Drive + sinkron ke database
├── delete.php           # Hapus file dari Google Drive + database
├── login.php            # Halaman login sederhana
├── logout.php           # Logout
├── includes/
│   ├── header.php       # Layout atas + Bootstrap 5 CDN + flash message
│   └── footer.php       # Layout bawah
├── .htaccess            # Melindungi composer.json, database.sql, dan README.md dari akses browser
├── .gitignore           # Mengecualikan vendor/ dan credentials*.json dari Git
├── vendor/              # Hasil `composer install` (library Google API)
└── README.md            # Dokumentasi lengkap ini
```

> **Kenapa memakai OAuth 2.0 (bukan Service Account)?**
> Akun Google pribadi (`@gmail.com`) gratis tidak menyediakan kuota penyimpanan untuk Service Account (Service Account hanya bisa meng-upload ke *Shared Drive* milik Google Workspace berbayar). Dengan **OAuth 2.0 Web Application + Refresh Token**, file tersimpan langsung di kuota Google Drive akun Anda (15 GB / Google One) dan aplikasi bisa terus berjalan otomatis di latar belakang tanpa login ulang setiap kali upload/download.

---

## Prasyarat & Library yang Dibutuhkan

### 1. Lingkungan Server
- **PHP >= 8.0** (sudah diuji di PHP 8.1 dan kompatibel PHP 8.4)
- **Ekstensi PHP aktif:** `mysqli`, `openssl`, `curl`, `fileinfo`, `mbstring`, `json`
- **MySQL 5.7+ / MariaDB 10.3+**
- **Composer** (hanya diperlukan di komputer lokal saat install library; untuk shared hosting tanpa SSH, folder `vendor/` hasil lokal bisa langsung di-upload)

### 2. Library PHP (`composer.json`)
Hanya 1 paket utama:
- `google/apiclient: ^2.15`

Di dalam `composer.json` sudah ditambahkan konfigurasi pembersihan otomatis:
```json
"scripts": {
    "pre-autoload-dump": "Google\\Task\\Composer::cleanup"
},
"extra": {
    "google/apiclient-services": [
        "Drive"
    ]
}
```
Konfigurasi ini menghapus ratusan layanan Google lain (YouTube, Ads, Cloud, dll.) dan **hanya menyisakan Google Drive**, sehingga ukuran folder `vendor/` turun drastis dari ~80 MB menjadi hanya beberapa MB saja (cepat di-upload ke hosting).

---

## Bagian 1: Setup Google Cloud Console (Step-by-Step)

Ikuti langkah berikut secara berurutan untuk mendapatkan file **`credentials.json`**.

### Langkah 1 — Buat Project Baru di Google Cloud
1. Buka: **https://console.cloud.google.com/projectcreate**
2. Login menggunakan akun Google Anda.
3. Isi **Project name**, misalnya: `DocsDrive Storage`.
4. **Location / Organization**: biarkan `No organization` (jika memakai Gmail biasa).
5. Klik tombol **CREATE**.
6. Tunggu beberapa detik, lalu pastikan project `DocsDrive Storage` sudah terpilih di dropdown pojok kiri atas (sebelah logo Google Cloud).

### Langkah 2 — Aktifkan Google Drive API
1. Buka: **https://console.cloud.google.com/apis/library/drive.googleapis.com**
2. Pastikan project yang aktif di kiri atas adalah `DocsDrive Storage`.
3. Klik tombol biru **ENABLE** (Aktifkan).
4. Tunggu hingga muncul halaman *API/Service Details* untuk **Google Drive API**.

### Langkah 3 — Konfigurasi OAuth Consent Screen (Google Auth Platform)
1. Buka: **https://console.cloud.google.com/auth/overview** *(atau tampilan lama: https://console.cloud.google.com/apis/credentials/consent)*
2. Jika baru pertama kali, klik tombol **Get started**:
   - **App name**: `DocsDrive` (atau nama aplikasi Anda)
   - **User support email**: pilih alamat email Anda -> klik **Next**
   - **Audience**: pilih **External** -> klik **Next**
   - **Contact Information**: masukkan alamat email Anda -> klik **Next**
   - Centang persetujuan *Google API Services: User Data Policy* -> klik **Continue** -> klik **Create**.
3. Jika tampilan lama muncul: pilih **External** -> **Create**, isi **App name**, **User support email**, dan **Developer contact email**, lalu klik **Save and Continue** hingga selesai.

### Langkah 4 — Atur Test Users & Status Publish (PENTING!)
1. Buka: **https://console.cloud.google.com/auth/audience**
2. Di bagian **Test users**, klik **+ ADD USERS**.
3. Masukkan alamat email Google yang Google Drive-nya akan dijadikan penyimpanan, lalu klik **Save**.

> **PENTING — Agar Koneksi Tidak Putus Setiap 7 Hari:**
> Selama *Publishing status* masih **Testing**, Google akan otomatis memutus (*expire*) `refresh_token` setiap **7 hari sekali** dengan error `invalid_grant`.
> - Untuk pemakaian jangka panjang (hosting/production), di halaman **Audience** klik tombol **PUBLISH APP** -> **Confirm**, sehingga status berubah menjadi **In production**.
> - Anda **tidak perlu** mengajukan verifikasi publik Google (*App Verification*) jika aplikasi hanya dipakai oleh admin/internal sendiri. Saat login Google pertama kali, cukup klik **Advanced (Lanjutan)** -> **Go to DocsDrive (unsafe)** -> **Continue**.

### Langkah 5 — Buat OAuth 2.0 Client ID & Unduh `credentials.json`
1. Buka: **https://console.cloud.google.com/apis/credentials** *(atau https://console.cloud.google.com/auth/clients)*
2. Klik **+ CREATE CREDENTIALS** di bagian atas -> pilih **OAuth client ID** *(atau klik **Create client**)*.
3. Pada **Application type**, pilih **`Web application`** *(wajib Web application — jangan Desktop app dan jangan Service Account)*.
4. Isi **Name**, misal: `DocsDrive Web Client`.
5. Gulir ke bagian **Authorized redirect URIs**, klik **+ ADD URI**, lalu masukkan URL callback aplikasi Anda secara **persis** (perhatikan `http` vs `https`, huruf besar/kecil, dan tanpa garis miring di akhir):
   - Untuk lokal (Laragon):
     ```text
     http://localhost/production/docsdrive/oauth_callback.php
     ```
   - Untuk hosting/production (bisa ditambahkan sekalian sekarang atau nanti):
     ```text
     https://domain-anda.com/docsdrive/oauth_callback.php
     ```
6. Klik **CREATE**.
7. Pop-up *OAuth client created* akan muncul — klik tombol **DOWNLOAD JSON**.
8. Simpan file tersebut di komputer Anda (misalnya ubah namanya menjadi `credentials.json`).

> **Keamanan:** Jangan pernah meng-upload `credentials.json` ke folder publik server atau meng-commit ke repository Git publik. Di DocsDrive, file ini di-upload melalui halaman `setup.php` lalu disimpan langsung ke tabel `settings` di database.

---

## Bagian 2: Instalasi & Konfigurasi Aplikasi `docsdrive`

### Langkah 6 — Install Library Composer
Jika folder `vendor/` belum ada, buka terminal (PowerShell / CMD) di dalam folder `docsdrive` lalu jalankan:

```powershell
cd D:\laragon\www\production\docsdrive
composer install
```

Jika `composer` belum ada di PATH (khusus pengguna Laragon):
```powershell
cd D:\laragon\www\production\docsdrive
& "D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe" "D:\laragon\bin\composer\composer.phar" install
```

Pastikan muncul folder `vendor/` dan file `vendor/autoload.php`.

### Langkah 7 — Buat Database & Import `database.sql`
1. Buka **phpMyAdmin** (`http://localhost/phpmyadmin`) atau HeidiSQL.
2. Buat database baru bernama `docsdrive` (collation `utf8mb4_unicode_ci`).
3. Pilih database `docsdrive` -> buka tab **Import** -> pilih file `database.sql` -> klik **Import / Go**.
4. Pastikan 3 tabel berhasil dibuat:
   - `settings`
   - `gdrive_folders`
   - `user_files`

### Langkah 8 — Edit `config.php`
Buka `config.php` dan sesuaikan 4 bagian bertanda `[WAJIB DIUBAH]`:

```php
// 1. DATABASE
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'docsdrive');

// 2. BASE URL (tanpa "/" di akhir, harus cocok dengan Authorized redirect URIs)
define('BASE_URL', 'http://localhost/production/docsdrive');

// 3. LOGIN ADMIN (Default: admin / admin123 — wajib ubah sebelum deploy ke hosting)
define('APP_USERNAME', 'admin');
define('APP_PASSWORD', 'admin123');

// 4. KUNCI ENKRIPSI ID (acak, minimal 32 karakter)
define('ENCRYPTION_KEY', 'GantiDenganKunciAcakMinimal32Karakter!');
```

*(Opsional)* Jika ingin meng-upload file berukuran besar (misal 50–100 MB), pastikan nilai di `php.ini` mencukupi:
```ini
upload_max_filesize = 128M
post_max_size = 136M
max_execution_time = 300
memory_limit = 256M
```
Lalu restart Apache/Nginx di Laragon.

### Langkah 9 — Login & Upload `credentials.json`
1. Buka di browser: `http://localhost/production/docsdrive/login.php`
2. Login menggunakan `APP_USERNAME` dan `APP_PASSWORD` yang Anda atur di `config.php`.
3. Klik menu **Pengaturan** (`setup.php`).
4. Cocokkan URL pada kotak **Authorized redirect URIs** dengan yang Anda daftarkan di Langkah 5.
5. Pada kartu **A. Upload credentials.json**, pilih file JSON yang diunduh pada Langkah 5, lalu klik **Upload**.
6. Badge di pojok kanan kartu akan berubah menjadi hijau **Tersimpan**.

### Langkah 10 — Hubungkan Akun Google (OAuth & Refresh Token)
1. Pada kartu **B. Hubungkan Akun Google**, klik tombol hijau **Hubungkan Akun Google**.
2. Pilih akun Google yang Drive-nya akan digunakan sebagai penyimpanan.
3. Jika muncul layar peringatan *"Google hasn't verified this app"* / *"Google belum memverifikasi aplikasi ini"*:
   - Klik **Advanced** *(Lanjutan)* di kiri bawah.
   - Klik **Go to DocsDrive (unsafe)** *(Buka DocsDrive (tidak aman))*.
4. Pada layar permintaan izin, **centang** izin akses Google Drive (`See, edit, create, and delete all of your Google Drive files`), lalu klik **Continue**.
5. Anda akan diarahkan kembali ke `setup.php` dengan pesan hijau **"Berhasil terhubung ke Google Drive."** dan alamat email akun Google yang terhubung.

### Langkah 11 — Tambah Folder Penyimpanan
1. Pada kartu **C. Tambah Folder** di `setup.php`:
   - **Cara 1 (Otomatis buat folder baru):** Isi **Nama Folder** (misal `Dokumen Umum`), **kosongkan** kolom ID/URL Folder, lalu klik **Simpan Folder**. Aplikasi akan otomatis membuat folder tersebut di root *My Drive* Anda.
   - **Cara 2 (Pakai folder yang sudah ada di Google Drive):**
     1. Buka https://drive.google.com/ lalu buka folder tujuan.
     2. Salin alamat URL di address bar browser, contoh:
        `https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUvWxYz`
        *(atau cukup salin ID di belakang `/folders/` saja)*.
     3. Paste ke kolom **ID atau URL Folder Google Drive**, isi nama labelnya, lalu klik **Simpan Folder**.

### Langkah 12 — Uji Coba File Manager
1. Klik menu **File** (`index.php`).
2. Klik folder yang baru ditambahkan.
3. Coba:
   - **Upload** 1 atau beberapa file sekaligus (progress bar akan berjalan, lalu dikirim ke Google Drive).
   - Klik nama file untuk **preview** (gambar/PDF/teks/audio/video) atau tombol hijau untuk **Download**.
   - Klik ikon Google untuk membuka langsung di Google Drive.
   - Klik tombol kuning untuk **Rename** (ekstensi otomatis dipertahankan).
   - Klik tombol merah untuk **Hapus** (terhapus di Google Drive & database).

---

## Bagian 3: Deploy ke Hosting / cPanel

1. **Tambahkan Redirect URI Production di Google Cloud:**
   - Buka https://console.cloud.google.com/apis/credentials -> klik OAuth Client ID Anda.
   - Tambahkan di **Authorized redirect URIs**:
     `https://domain-anda.com/docsdrive/oauth_callback.php`
   - Klik **Save**, lalu klik **Download JSON** lagi agar file JSON memuat URI terbaru.
2. **Upload file ke hosting:**
   - Upload seluruh isi folder `docsdrive/` (termasuk folder `vendor/` jika hosting tidak menyediakan terminal/Composer).
3. **Import database & edit `config.php` di hosting:**
   - Buat database di cPanel -> import `database.sql`.
   - Update `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `BASE_URL` (pakai `https://...`), `APP_PASSWORD`, dan `ENCRYPTION_KEY`.
4. **Cek PHP di cPanel:**
   - Pastikan versi PHP >= 8.0 di **Select PHP Version / MultiPHP Manager**.
   - Di **MultiPHP INI Editor**, naikkan `upload_max_filesize`, `post_max_size`, dan `max_execution_time` sesuai kebutuhan.
5. **Hubungkan akun Google di hosting:**
   - Buka `https://domain-anda.com/docsdrive/setup.php` -> upload `credentials.json` terbaru -> klik **Hubungkan Akun Google**.

---

## Bagian 4: Integrasi Ringkas ke Project PHP Lain

Jika ingin memakai penyimpanan Google Drive ini di modul PHP lain dalam project Anda, cukup `require_once 'config.php'` lalu panggil `drive_service($conn)`:

```php
require_once __DIR__ . '/config.php';

$client = google_client($conn);
$drive  = new Google\Service\Drive($client);

// 1. Upload file sederhana (< 5 MB)
$meta = new Google\Service\Drive\DriveFile([
    'name'    => 'laporan.pdf',
    'parents' => ['ID_FOLDER_GOOGLE_DRIVE'],
]);
$uploaded = $drive->files->create($meta, [
    'data'       => file_get_contents('/path/to/laporan.pdf'),
    'mimeType'   => 'application/pdf',
    'uploadType' => 'multipart',
    'fields'     => 'id, name, size, webViewLink',
]);
$gdriveFileId = $uploaded->id;

// 2. Rename file
$drive->files->update($gdriveFileId, new Google\Service\Drive\DriveFile([
    'name' => 'laporan-final.pdf',
]));

// 3. Download file
$response = $drive->files->get($gdriveFileId, ['alt' => 'media']);
$bytes = $response->getBody()->getContents();

// 4. Hapus file
$drive->files->delete($gdriveFileId);
```

*(Untuk file besar di atas 5 MB, gunakan fungsi `upload_to_drive()` berbasis `Google\Http\MediaFileUpload` yang sudah tersedia di `index.php`.)*

---

## Bagian 5: Troubleshooting Error Umum

| Error / Gejala | Penyebab | Solusi |
| --- | --- | --- |
| `Error 400: redirect_uri_mismatch` | URL di `BASE_URL . '/oauth_callback.php'` berbeda dengan yang didaftarkan di Google Cloud. | Buka `setup.php`, klik **Salin** pada kotak Redirect URI, lalu paste persis sama ke **Authorized redirect URIs** di https://console.cloud.google.com/apis/credentials (tunggu 1–2 menit lalu coba lagi). |
| `Error 403: access_denied` | Aplikasi masih berstatus *Testing* dan email yang login belum masuk daftar *Test users*. | Tambahkan email tersebut di https://console.cloud.google.com/auth/audience -> **Test users** -> **+ ADD USERS**, atau klik **PUBLISH APP**. |
| `invalid_grant` / koneksi tiba-tiba putus setelah 7 hari | *Publishing status* di OAuth Consent Screen masih **Testing** (refresh token otomatis hangus tiap 7 hari), atau password akun Google diganti. | Ubah status ke **In production** (*Publish App*) di https://console.cloud.google.com/auth/audience, lalu di `setup.php` klik **Putuskan Akun** -> **Hubungkan Akun Google** lagi. |
| *"Google tidak mengirim refresh token"* | Akun Google sebelumnya sudah pernah memberi izin ke Client ID ini, sehingga Google tidak menerbitkan refresh token kedua. | Buka https://myaccount.google.com/permissions -> pilih aplikasi `DocsDrive` -> **Delete all connections / Hapus akses**, lalu klik **Hubungkan Akun Google** lagi di `setup.php`. |
| *"Yang di-upload adalah Service Account key"* atau *"Desktop app"* | Salah memilih tipe kredensial saat membuat di Google Cloud Console. | Buat ulang kredensial di **Credentials -> + CREATE CREDENTIALS -> OAuth client ID -> Web application** (Langkah 5). |
| `404 File not found` saat tambah folder | Folder ID salah, folder ada di Trash, atau folder dimiliki akun Google lain dan belum di-share ke akun yang terhubung. | Pastikan folder ada di Google Drive akun yang sama (atau share folder dengan akses **Editor** ke email yang terhubung di `setup.php`). |
| Upload file besar gagal / flash *"melebihi batas post_max_size"* | Batas `upload_max_filesize` atau `post_max_size` di `php.ini` terlalu kecil. | Naikkan kedua nilai di `php.ini` (dan `MAX_UPLOAD_BYTES` di `config.php`), lalu restart web server. |
| `cURL error 60: SSL certificate problem` (di Windows/Laragon lokal) | PHP lokal belum punya bundle CA certificate (`cacert.pem`). | Unduh `cacert.pem` dari https://curl.se/ca/cacert.pem, simpan di `D:\laragon\etc\ssl\cacert.pem`, lalu set `curl.cainfo = "D:\laragon\etc\ssl\cacert.pem"` dan `openssl.cafile = "D:\laragon\etc\ssl\cacert.pem"` di `php.ini` kemudian restart Laragon. |
