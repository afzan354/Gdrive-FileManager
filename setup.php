<?php
require_once __DIR__ . '/config.php';
require_login();

$redirect_uri = BASE_URL . '/oauth_callback.php';

/** Ambil ID folder dari input berupa ID langsung atau URL Google Drive. */
function parse_folder_id($input)
{
    $input = trim((string)$input);
    if ($input === '') return '';
    if (preg_match('~/folders/([a-zA-Z0-9_-]{10,})~', $input, $m)) return $m[1];
    if (preg_match('~[?&]id=([a-zA-Z0-9_-]{10,})~', $input, $m)) return $m[1];
    return preg_match('~^[a-zA-Z0-9_-]{10,}$~', $input) ? $input : false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    try {
        // ---------------------------------------------------------
        // 1. UPLOAD credentials.json
        // ---------------------------------------------------------
        if ($action === 'upload_json') {
            if (!isset($_FILES['credentials_json']) || $_FILES['credentials_json']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('File credentials.json gagal di-upload.');
            }
            $raw = file_get_contents($_FILES['credentials_json']['tmp_name']);
            $json = json_decode($raw, true);

            if (!is_array($json)) {
                throw new Exception('File bukan JSON yang valid.');
            }
            if (isset($json['type']) && $json['type'] === 'service_account') {
                throw new Exception('Yang di-upload adalah Service Account key. Aplikasi ini memakai OAuth Client ID tipe "Web application" (lihat README Langkah 5).');
            }
            if (isset($json['installed'])) {
                throw new Exception('Client ID bertipe "Desktop app". Buat ulang dengan tipe "Web application" (lihat README Langkah 5).');
            }
            if (!isset($json['web']['client_id'], $json['web']['client_secret'])) {
                throw new Exception('Struktur JSON tidak dikenali. Pastikan file diunduh dari Credentials > OAuth 2.0 Client IDs (tipe Web application).');
            }

            $registered = $json['web']['redirect_uris'] ?? [];
            save_setting($conn, 'gdrive_credentials_json', $raw);
            // Kredensial baru = token lama tidak berlaku lagi
            delete_setting($conn, 'gdrive_refresh_token');
            delete_setting($conn, 'gdrive_account_email');
            unset($_SESSION['gdrive_access_token']);

            if (!in_array($redirect_uri, $registered, true)) {
                flash('credentials.json tersimpan, TETAPI Redirect URI "' . $redirect_uri . '" belum terdaftar di file ini. Tambahkan di Google Cloud Console (README Langkah 5) lalu upload ulang file JSON terbaru.', 'warning');
            } else {
                flash('credentials.json tersimpan. Lanjut klik "Hubungkan Akun Google".');
            }
        }

        // ---------------------------------------------------------
        // 2. HUBUNGKAN AKUN GOOGLE (mulai OAuth)
        // ---------------------------------------------------------
        elseif ($action === 'connect') {
            $client = google_client($conn, false);
            $state = bin2hex(random_bytes(16));
            $_SESSION['oauth_state'] = $state;
            $client->setState($state);
            header('Location: ' . $client->createAuthUrl());
            exit;
        }

        // ---------------------------------------------------------
        // 3. PUTUSKAN AKUN GOOGLE
        // ---------------------------------------------------------
        elseif ($action === 'disconnect') {
            $refresh = get_setting($conn, 'gdrive_refresh_token');
            if ($refresh) {
                try {
                    google_client($conn, false)->revokeToken($refresh);
                } catch (Throwable $t) {
                    // Abaikan, token tetap dihapus dari database
                }
            }
            delete_setting($conn, 'gdrive_refresh_token');
            delete_setting($conn, 'gdrive_account_email');
            unset($_SESSION['gdrive_access_token']);
            flash('Akun Google diputuskan.');
        }

        // ---------------------------------------------------------
        // 4. TAMBAH FOLDER
        // ---------------------------------------------------------
        elseif ($action === 'add_folder') {
            $label = trim($_POST['folder_name'] ?? '');
            $folder_id = parse_folder_id($_POST['gdrive_folder_id'] ?? '');
            if ($label === '') throw new Exception('Nama folder wajib diisi.');
            if ($folder_id === false) throw new Exception('ID / URL folder Google Drive tidak valid.');

            $drive = drive_service($conn);

            if ($folder_id === '') {
                // Kosong = buat folder baru di root "My Drive"
                $meta = new Google\Service\Drive\DriveFile([
                    'name'     => $label,
                    'mimeType' => 'application/vnd.google-apps.folder',
                ]);
                $folder_id = $drive->files->create($meta, ['fields' => 'id', 'supportsAllDrives' => true])->id;
            } else {
                // Pastikan folder ada & bisa diakses akun yang terhubung
                $f = $drive->files->get($folder_id, ['fields' => 'id, mimeType, trashed', 'supportsAllDrives' => true]);
                if ($f->mimeType !== 'application/vnd.google-apps.folder') throw new Exception('ID tersebut bukan folder.');
                if ($f->trashed) throw new Exception('Folder ada di Sampah Google Drive.');
            }

            $stmt = $conn->prepare('INSERT INTO gdrive_folders (folder_name, gdrive_folder_id) VALUES (?, ?)');
            $stmt->bind_param('ss', $label, $folder_id);
            $stmt->execute();
            $stmt->close();
            flash('Folder "' . $label . '" ditambahkan.');
        }

        // ---------------------------------------------------------
        // 5. UBAH LABEL FOLDER
        // ---------------------------------------------------------
        elseif ($action === 'rename_folder') {
            $id = (int)decrypt_id($_POST['id'] ?? '');
            $label = trim($_POST['folder_name'] ?? '');
            if (!$id || $label === '') throw new Exception('Data tidak valid.');
            $stmt = $conn->prepare('UPDATE gdrive_folders SET folder_name = ? WHERE id = ?');
            $stmt->bind_param('si', $label, $id);
            $stmt->execute();
            $stmt->close();
            flash('Label folder diperbarui.');
        }

        // ---------------------------------------------------------
        // 6. HAPUS FOLDER (hanya dari database, isi di Drive tetap aman)
        // ---------------------------------------------------------
        elseif ($action === 'delete_folder') {
            $id = (int)decrypt_id($_POST['id'] ?? '');
            if (!$id) throw new Exception('Data tidak valid.');
            $stmt = $conn->prepare('DELETE FROM gdrive_folders WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
            flash('Folder dilepas dari aplikasi. File di Google Drive tidak dihapus.');
        }
    } catch (Google\Service\Exception $ge) {
        $msg = $ge->getErrors()[0]['message'] ?? $ge->getMessage();
        if ($ge->getCode() == 404) $msg = 'Folder tidak ditemukan atau akun yang terhubung tidak punya akses ke folder itu.';
        flash('Google Drive: ' . $msg, 'danger');
    } catch (mysqli_sql_exception $me) {
        flash($me->getCode() == 1062 ? 'Folder Google Drive tersebut sudah terdaftar.' : 'Database: ' . $me->getMessage(), 'danger');
    } catch (Throwable $t) {
        flash($t->getMessage(), 'danger');
    }

    redirect('setup.php');
}

// =====================================================================
// DATA UNTUK TAMPILAN
// =====================================================================
$cred_raw   = get_setting($conn, 'gdrive_credentials_json');
$cred       = $cred_raw ? json_decode($cred_raw, true) : null;
$has_cred   = isset($cred['web']['client_id']);
$has_token  = (bool)get_setting($conn, 'gdrive_refresh_token');
$email      = get_setting($conn, 'gdrive_account_email');
$folders    = $conn->query('SELECT f.*, (SELECT COUNT(*) FROM user_files u WHERE u.folder_id = f.id) AS total_file FROM gdrive_folders f ORDER BY f.folder_name')->fetch_all(MYSQLI_ASSOC);

$page_title = 'Pengaturan';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h3 mb-0">Pengaturan Google Drive</h1>
    <a href="panduan.php" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-book"></i> Panduan Lengkap Cara Dapat Credentials
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <!-- LANGKAH A -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">
                A. Upload credentials.json
                <?= $has_cred ? '<span class="badge bg-success float-end">Tersimpan</span>' : '<span class="badge bg-secondary float-end">Belum</span>' ?>
            </div>
            <div class="card-body">
                <!-- Shortcut Step-by-Step Link Google Cloud langsung di setup.php -->
                <div class="mb-3">
                    <button class="btn btn-sm btn-light border w-100 text-start d-flex justify-content-between align-items-center" type="button" data-bs-toggle="collapse" data-bs-target="#quickCredGuide" aria-expanded="<?= $has_cred ? 'false' : 'true' ?>">
                        <span><i class="bi bi-signpost-split text-primary"></i> <strong>Langkah cepat buat <code>credentials.json</code></strong></span>
                        <i class="bi bi-chevron-down small"></i>
                    </button>
                    <div class="collapse <?= $has_cred ? '' : 'show' ?> mt-2" id="quickCredGuide">
                        <div class="p-3 bg-light border rounded small">
                            <ol class="ps-3 mb-2">
                                <li class="mb-1"><a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener">Buat Project Google Cloud <i class="bi bi-box-arrow-up-right"></i></a></li>
                                <li class="mb-1"><a href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener">Aktifkan (Enable) Google Drive API <i class="bi bi-box-arrow-up-right"></i></a></li>
                                <li class="mb-1"><a href="https://console.cloud.google.com/auth/overview" target="_blank" rel="noopener">Atur OAuth Consent Screen (External) <i class="bi bi-box-arrow-up-right"></i></a></li>
                                <li class="mb-1"><a href="https://console.cloud.google.com/auth/audience" target="_blank" rel="noopener">Tambah Test User &amp; klik Publish App <i class="bi bi-box-arrow-up-right"></i></a> <span class="text-muted">(agar token tidak putus tiap 7 hari)</span></li>
                                <li><a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Buat OAuth Client ID (<strong>Web application</strong>) <i class="bi bi-box-arrow-up-right"></i></a>, tempel Redirect URI di bawah, lalu <strong>Download JSON</strong>.</li>
                            </ol>
                            <a href="panduan.php" class="text-decoration-none fw-semibold"><i class="bi bi-book"></i> Lihat detail lengkap &amp; troubleshooting →</a>
                        </div>
                    </div>
                </div>

                <p class="small text-muted mb-2">Daftarkan URL berikut di <strong>Authorized redirect URIs</strong> pada OAuth Client:</p>
                <div class="input-group input-group-sm mb-3">
                    <input type="text" class="form-control font-monospace" id="redirectUri" value="<?= e($redirect_uri) ?>" readonly>
                    <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('redirectUri').value);this.innerText='Tersalin';">Salin</button>
                </div>
                <?php if ($has_cred): ?>
                    <p class="small mb-3">Client ID: <code><?= e(substr($cred['web']['client_id'], 0, 24)) ?>…</code></p>
                <?php endif; ?>
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_json">
                    <div class="input-group">
                        <input class="form-control" type="file" name="credentials_json" accept=".json,application/json" required>
                        <button class="btn btn-primary">Upload</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- LANGKAH B -->
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">
                B. Hubungkan Akun Google
                <?= $has_token ? '<span class="badge bg-success float-end">Terhubung</span>' : '<span class="badge bg-secondary float-end">Belum</span>' ?>
            </div>
            <div class="card-body">
                <?php if (!$has_cred): ?>
                    <div class="alert alert-warning small mb-0">Upload credentials.json dulu.</div>
                <?php elseif ($has_token): ?>
                    <p class="mb-3"><i class="bi bi-check-circle-fill text-success"></i> Terhubung<?= $email ? ' sebagai <strong>' . e($email) . '</strong>' : '' ?>.</p>
                    <form method="POST" onsubmit="return confirm('Putuskan akun Google? Upload/download akan berhenti sampai dihubungkan lagi.')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="disconnect">
                        <button class="btn btn-outline-danger btn-sm">Putuskan Akun</button>
                    </form>
                <?php else: ?>
                    <p class="small text-muted">Login memakai akun Google yang Drive-nya akan dipakai sebagai penyimpanan.</p>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="connect">
                        <button class="btn btn-success"><i class="bi bi-google"></i> Hubungkan Akun Google</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <!-- LANGKAH C -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">C. Tambah Folder</div>
            <div class="card-body">
                <?php if (!$has_token): ?>
                    <div class="alert alert-warning small mb-0">Hubungkan akun Google dulu.</div>
                <?php else: ?>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_folder">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Nama Folder (label di aplikasi)</label>
                            <input type="text" name="folder_name" class="form-control" placeholder="Contoh: Dokumen Guru" maxlength="100" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">ID atau URL Folder Google Drive</label>
                            <input type="text" name="gdrive_folder_id" class="form-control font-monospace" placeholder="https://drive.google.com/drive/folders/1AbC...">
                            <div class="form-text">Kosongkan untuk membuat folder baru otomatis di My Drive.</div>
                        </div>
                        <button class="btn btn-primary">Simpan Folder</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Daftar Folder</div>
            <ul class="list-group list-group-flush">
                <?php if (!$folders): ?>
                    <li class="list-group-item text-muted small text-center py-3">Belum ada folder.</li>
                <?php endif; ?>
                <?php foreach ($folders as $f): $enc = encrypt_id($f['id']); ?>
                    <li class="list-group-item">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div class="text-truncate">
                                <i class="bi bi-folder-fill text-warning"></i> <strong><?= e($f['folder_name']) ?></strong>
                                <span class="badge bg-light text-dark border"><?= (int)$f['total_file'] ?> file</span><br>
                                <a class="small font-monospace text-muted" target="_blank" rel="noopener" href="https://drive.google.com/drive/folders/<?= e($f['gdrive_folder_id']) ?>"><?= e($f['gdrive_folder_id']) ?></a>
                            </div>
                            <div class="btn-group btn-group-sm flex-shrink-0">
                                <button class="btn btn-outline-warning" type="button" data-bs-toggle="collapse" data-bs-target="#rn<?= (int)$f['id'] ?>"><i class="bi bi-pencil"></i></button>
                                <form method="POST" onsubmit="return confirm('Lepas folder ini dari aplikasi? File di Google Drive tidak ikut terhapus.')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_folder">
                                    <input type="hidden" name="id" value="<?= e($enc) ?>">
                                    <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </div>
                        <form method="POST" class="collapse mt-2" id="rn<?= (int)$f['id'] ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="rename_folder">
                            <input type="hidden" name="id" value="<?= e($enc) ?>">
                            <div class="input-group input-group-sm">
                                <input type="text" name="folder_name" class="form-control" value="<?= e($f['folder_name']) ?>" maxlength="100" required>
                                <button class="btn btn-warning">Simpan</button>
                            </div>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
