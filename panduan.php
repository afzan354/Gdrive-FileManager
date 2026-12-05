<?php
require_once __DIR__ . '/config.php';
require_login();

$redirect_uri = BASE_URL . '/oauth_callback.php';
$has_cred = (bool)get_setting($conn, 'gdrive_credentials_json');
$has_token = (bool)get_setting($conn, 'gdrive_refresh_token');

$page_title = 'Panduan Credentials Google Drive';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1"><i class="bi bi-book text-primary"></i> Panduan Lengkap Setup Google Drive</h1>
        <p class="text-muted small mb-0">Ikuti urutan langkah di bawah ini dari awal sampai dapat <code>credentials.json</code> dan terhubung ke Google Drive.</p>
    </div>
    <a href="setup.php" class="btn btn-primary btn-sm"><i class="bi bi-gear"></i> Kembali ke Pengaturan</a>
</div>

<!-- AKSES CEPAT LINK GOOGLE CLOUD -->
<div class="card shadow-sm mb-4 border-primary-subtle">
    <div class="card-header bg-white fw-semibold small text-uppercase text-muted">Link Cepat (Klik Langsung)</div>
    <div class="card-body d-flex flex-wrap gap-2">
        <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-circle"></i> 1. Buat Project</a>
        <a href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="bi bi-toggle-on"></i> 2. Enable Drive API</a>
        <a href="https://console.cloud.google.com/auth/overview" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="bi bi-shield-check"></i> 3. OAuth Consent Screen</a>
        <a href="https://console.cloud.google.com/auth/audience" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="bi bi-people"></i> 4. Audience / Publish App</a>
        <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="bi bi-key"></i> 5. Buat Credentials JSON</a>
        <a href="https://drive.google.com/" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success"><i class="bi bi-google"></i> Buka Google Drive</a>
        <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i> Reset Izin Akun</a>
    </div>
</div>

<!-- STATUS SAAT INI -->
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="alert <?= $has_cred ? 'alert-success' : 'alert-warning' ?> mb-0 py-2 d-flex justify-content-between align-items-center">
            <span><i class="bi <?= $has_cred ? 'bi-check-circle-fill' : 'bi-exclamation-circle' ?>"></i> <strong>credentials.json:</strong> <?= $has_cred ? 'Sudah di-upload' : 'Belum di-upload' ?></span>
            <?php if (!$has_cred): ?><a href="setup.php" class="btn btn-sm btn-warning">Upload Sekarang</a><?php endif; ?>
        </div>
    </div>
    <div class="col-md-6">
        <div class="alert <?= $has_token ? 'alert-success' : 'alert-warning' ?> mb-0 py-2 d-flex justify-content-between align-items-center">
            <span><i class="bi <?= $has_token ? 'bi-check-circle-fill' : 'bi-exclamation-circle' ?>"></i> <strong>Akun Google:</strong> <?= $has_token ? 'Sudah terhubung' : 'Belum dihubungkan' ?></span>
            <?php if ($has_cred && !$has_token): ?><a href="setup.php" class="btn btn-sm btn-success">Hubungkan</a><?php endif; ?>
        </div>
    </div>
</div>

<!-- LANGKAH 1 -->
<div class="card shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <h2 class="h5 mb-0"><span class="badge bg-primary me-2">1</span> Buat Project di Google Cloud</h2>
            <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener" class="btn btn-sm btn-primary">
                Buka Create Project <i class="bi bi-box-arrow-up-right"></i>
            </a>
        </div>
        <ol class="mb-0 small">
            <li>Login memakai akun Google Anda.</li>
            <li>Isi <strong>Project name</strong>, misalnya: <code>DocsDrive Storage</code>.</li>
            <li>Pada <strong>Location / Organization</strong>, biarkan <code>No organization</code> (untuk Gmail biasa).</li>
            <li>Klik <strong>CREATE</strong>, lalu pastikan project tersebut sudah aktif di dropdown kiri atas (di sebelah logo Google Cloud).</li>
        </ol>
    </div>
</div>

<!-- LANGKAH 2 -->
<div class="card shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <h2 class="h5 mb-0"><span class="badge bg-primary me-2">2</span> Aktifkan Google Drive API</h2>
            <a href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener" class="btn btn-sm btn-primary">
                Buka Google Drive API <i class="bi bi-box-arrow-up-right"></i>
            </a>
        </div>
        <ol class="mb-0 small">
            <li>Pastikan project di kiri atas adalah project yang baru Anda buat.</li>
            <li>Klik tombol biru <strong>ENABLE</strong> (Aktifkan).</li>
            <li>Tunggu beberapa detik hingga status berubah menjadi aktif (<em>API Enabled</em>).</li>
        </ol>
    </div>
</div>

<!-- LANGKAH 3 -->
<div class="card shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <h2 class="h5 mb-0"><span class="badge bg-primary me-2">3</span> Atur OAuth Consent Screen (Google Auth Platform)</h2>
            <div class="d-flex gap-1">
                <a href="https://console.cloud.google.com/auth/overview" target="_blank" rel="noopener" class="btn btn-sm btn-primary">
                    Buka Auth Overview <i class="bi bi-box-arrow-up-right"></i>
                </a>
                <a href="https://console.cloud.google.com/apis/credentials/consent" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                    Tampilan Lama <i class="bi bi-box-arrow-up-right"></i>
                </a>
            </div>
        </div>
        <ol class="mb-0 small">
            <li>Klik tombol <strong>Get started</strong>.</li>
            <li>Isi <strong>App name</strong> (misal <code>DocsDrive</code>) dan pilih <strong>User support email</strong> → klik <strong>Next</strong>.</li>
            <li>Pada <strong>Audience</strong>, pilih <strong>External</strong> → klik <strong>Next</strong>.</li>
            <li>Pada <strong>Contact Information</strong>, masukkan email Anda → klik <strong>Next</strong>.</li>
            <li>Centang persetujuan kebijakan Google → klik <strong>Continue</strong> → klik <strong>Create</strong>.</li>
        </ol>
    </div>
</div>

<!-- LANGKAH 4 -->
<div class="card shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <h2 class="h5 mb-0"><span class="badge bg-primary me-2">4</span> Tambah Test Users &amp; Publish App</h2>
            <a href="https://console.cloud.google.com/auth/audience" target="_blank" rel="noopener" class="btn btn-sm btn-primary">
                Buka Audience <i class="bi bi-box-arrow-up-right"></i>
            </a>
        </div>
        <ol class="small mb-2">
            <li>Di bagian <strong>Test users</strong>, klik <strong>+ ADD USERS</strong>, masukkan email Google yang Drive-nya akan dipakai menyimpan file, lalu klik <strong>Save</strong>.</li>
            <li>Agar koneksi <strong>tidak putus tiap 7 hari</strong>, di bagian <strong>Publishing status</strong> klik tombol <strong>PUBLISH APP</strong> → <strong>Confirm</strong> (status berubah dari <em>Testing</em> menjadi <em>In production</em>).</li>
        </ol>
        <div class="alert alert-warning small py-2 mb-0">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <strong>Penting:</strong> Jika tetap di mode <em>Testing</em>, Google otomatis memutus refresh token setiap 7 hari (<code>invalid_grant</code>). Setelah di-<em>Publish</em>, Anda <strong>tidak perlu</strong> mengajukan verifikasi publik Google untuk pemakaian internal.
        </div>
    </div>
</div>

<!-- LANGKAH 5 -->
<div class="card shadow-sm mb-3 border-primary">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <h2 class="h5 mb-0"><span class="badge bg-primary me-2">5</span> Buat OAuth 2.0 Client ID &amp; Download <code>credentials.json</code></h2>
            <div class="d-flex gap-1">
                <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener" class="btn btn-sm btn-primary">
                    Buka Credentials <i class="bi bi-box-arrow-up-right"></i>
                </a>
                <a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                    Auth Clients <i class="bi bi-box-arrow-up-right"></i>
                </a>
            </div>
        </div>
        <ol class="small mb-3">
            <li>Klik <strong>+ CREATE CREDENTIALS</strong> → pilih <strong>OAuth client ID</strong> (atau tombol <strong>Create client</strong>).</li>
            <li><strong>Application type:</strong> wajib pilih <strong><code>Web application</code></strong> <em>(jangan Desktop app dan jangan Service Account)</em>.</li>
            <li><strong>Name:</strong> misal <code>DocsDrive Web</code>.</li>
            <li>Pada bagian <strong>Authorized redirect URIs</strong>, klik <strong>+ ADD URI</strong> lalu tempel URL di bawah ini <strong>persis sama</strong>:</li>
        </ol>

        <div class="input-group input-group-sm mb-3">
            <span class="input-group-text fw-semibold">Redirect URI</span>
            <input type="text" class="form-control font-monospace" id="guideRedirectUri" value="<?= e($redirect_uri) ?>" readonly>
            <button type="button" class="btn btn-outline-primary" onclick="navigator.clipboard.writeText(document.getElementById('guideRedirectUri').value);this.innerHTML='<i class=\'bi bi-check\'></i> Tersalin';">
                <i class="bi bi-clipboard"></i> Salin
            </button>
        </div>

        <ol start="5" class="small mb-0">
            <li><em>(Opsional)</em> Jika nanti akan dipakai di hosting, boleh tambahkan juga URI hosting-nya sekalian (contoh: <code>https://domain-anda.com/docsdrive/oauth_callback.php</code>).</li>
            <li>Klik <strong>CREATE</strong> → pada pop-up yang muncul, klik tombol <strong>DOWNLOAD JSON</strong>.</li>
            <li>Simpan file JSON tersebut di komputer Anda.</li>
        </ol>
    </div>
</div>

<!-- LANGKAH 6 -->
<div class="card shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <h2 class="h5 mb-0"><span class="badge bg-success me-2">6</span> Upload JSON &amp; Hubungkan Akun di Pengaturan</h2>
            <a href="setup.php" class="btn btn-sm btn-success">Buka Halaman Pengaturan <i class="bi bi-arrow-right"></i></a>
        </div>
        <ol class="small mb-0">
            <li>Buka halaman <a href="setup.php">Pengaturan</a> → pada kartu <strong>A. Upload credentials.json</strong>, pilih file JSON dari Langkah 5 lalu klik <strong>Upload</strong>.</li>
            <li>Pada kartu <strong>B. Hubungkan Akun Google</strong>, klik tombol hijau <strong>Hubungkan Akun Google</strong>.</li>
            <li>Pilih akun Google penyimpanan. Jika muncul layar <em>"Google hasn't verified this app"</em>, klik <strong>Advanced (Lanjutan)</strong> → klik <strong>Go to DocsDrive (unsafe)</strong>.</li>
            <li>Centang izin akses Google Drive → klik <strong>Continue</strong>. Anda akan otomatis kembali ke halaman Pengaturan dengan status <strong>Terhubung</strong>.</li>
        </ol>
    </div>
</div>

<!-- LANGKAH 7 -->
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <h2 class="h5 mb-0"><span class="badge bg-success me-2">7</span> Tambahkan Folder Google Drive</h2>
            <div class="d-flex gap-1">
                <a href="https://drive.google.com/" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success">
                    Buka Google Drive <i class="bi bi-box-arrow-up-right"></i>
                </a>
                <a href="setup.php" class="btn btn-sm btn-success">Tambah di Pengaturan <i class="bi bi-arrow-right"></i></a>
            </div>
        </div>
        <ul class="small mb-0">
            <li><strong>Buat folder baru otomatis:</strong> di kartu <strong>C. Tambah Folder</strong> pada <a href="setup.php">Pengaturan</a>, isi nama folder saja lalu kosongkan kolom ID/URL → klik <strong>Simpan Folder</strong>.</li>
            <li><strong>Pakai folder yang sudah ada:</strong> buka folder di Google Drive, salin alamat URL di browser (contoh: <code>https://drive.google.com/drive/folders/1AbCdEf...</code>), lalu tempel ke kolom ID/URL Folder di <a href="setup.php">Pengaturan</a>.</li>
        </ul>
    </div>
</div>

<!-- TROUBLESHOOTING RINGKAS -->
<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-wrench-adjustable text-secondary"></i> Solusi Cepat Jika Terjadi Error</div>
    <div class="accordion accordion-flush" id="faqAcc">
        <div class="accordion-item">
            <h3 class="accordion-header">
                <button class="accordion-button collapsed small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                    Error 400: redirect_uri_mismatch
                </button>
            </h3>
            <div id="faq1" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
                <div class="accordion-body small">
                    URL Redirect URI di Google Cloud belum sama persis dengan <code><?= e($redirect_uri) ?></code>. Salin URL pada Langkah 5 di atas, tambahkan ke <strong>Authorized redirect URIs</strong> di <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Google Cloud Credentials</a>, klik <strong>Save</strong>, tunggu 1 menit lalu coba hubungkan lagi.
                </div>
            </div>
        </div>
        <div class="accordion-item">
            <h3 class="accordion-header">
                <button class="accordion-button collapsed small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                    Error 403: access_denied
                </button>
            </h3>
            <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
                <div class="accordion-body small">
                    Email yang dipakai login belum terdaftar di <strong>Test users</strong>. Buka <a href="https://console.cloud.google.com/auth/audience" target="_blank" rel="noopener">Audience</a>, tambahkan email Anda di <strong>Test users</strong> (atau klik <strong>PUBLISH APP</strong>).
                </div>
            </div>
        </div>
        <div class="accordion-item">
            <h3 class="accordion-header">
                <button class="accordion-button collapsed small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                    "Google tidak mengirim refresh token" atau error invalid_grant (putus tiap 7 hari)
                </button>
            </h3>
            <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
                <div class="accordion-body small">
                    1) Buka <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener">myaccount.google.com/permissions</a> lalu hapus akses aplikasi ini.<br>
                    2) Pastikan status aplikasi di <a href="https://console.cloud.google.com/auth/audience" target="_blank" rel="noopener">Audience</a> sudah <strong>In production (Publish App)</strong> agar tidak putus tiap 7 hari.<br>
                    3) Kembali ke <a href="setup.php">Pengaturan</a> → klik <strong>Putuskan Akun</strong> (jika masih terhubung) → klik <strong>Hubungkan Akun Google</strong> lagi.
                </div>
            </div>
        </div>
        <div class="accordion-item">
            <h3 class="accordion-header">
                <button class="accordion-button collapsed small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">
                    cURL error 60: SSL certificate problem (khusus Laragon lokal)
                </button>
            </h3>
            <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
                <div class="accordion-body small">
                    Unduh <a href="https://curl.se/ca/cacert.pem" target="_blank" rel="noopener">cacert.pem</a>, simpan di <code>D:\laragon\etc\ssl\cacert.pem</code>, lalu tambahkan di <code>php.ini</code>:<br>
                    <code>curl.cainfo = "D:\laragon\etc\ssl\cacert.pem"</code><br>
                    <code>openssl.cafile = "D:\laragon\etc\ssl\cacert.pem"</code><br>
                    Kemudian restart Apache di Laragon.
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
