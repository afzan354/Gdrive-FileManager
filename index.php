<?php
require_once __DIR__ . '/config.php';
require_login();

const CHUNK_SIZE = 5 * 1024 * 1024; // harus kelipatan 256 KB

/** Baca tepat $size byte (atau sampai EOF) agar setiap chunk resumable upload pas ukurannya. */
function read_chunk($handle, $size)
{
    $buf = '';
    while (strlen($buf) < $size && !feof($handle)) {
        $part = fread($handle, $size - strlen($buf));
        if ($part === false) break;
        $buf .= $part;
    }
    return $buf;
}

/** Upload 1 file ke Google Drive memakai resumable upload (aman untuk file besar). */
function upload_to_drive(Google\Client $client, Google\Service\Drive $drive, $tmp_path, $name, $mime, $parent_id)
{
    $meta = new Google\Service\Drive\DriveFile(['name' => $name, 'parents' => [$parent_id]]);

    $client->setDefer(true);
    try {
        $request = $drive->files->create($meta, [
            'fields' => 'id, name, size, mimeType, webViewLink',
            'supportsAllDrives' => true,
        ]);
        $media = new Google\Http\MediaFileUpload($client, $request, $mime, null, true, CHUNK_SIZE);
        $media->setFileSize(filesize($tmp_path));

        $status = false;
        $handle = fopen($tmp_path, 'rb');
        while ($status === false && !feof($handle)) {
            $status = $media->nextChunk(read_chunk($handle, CHUNK_SIZE));
        }
        fclose($handle);
    } finally {
        $client->setDefer(false);
    }

    if (!$status instanceof Google\Service\Drive\DriveFile) {
        throw new Exception('Upload "' . $name . '" tidak selesai.');
    }
    return $status;
}

function clean_file_name($name)
{
    $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', (string)$name);
    return trim(mb_substr($name, 0, 200)) ?: 'file';
}

// =====================================================================
// DATA FOLDER AKTIF
// =====================================================================
$folder = null;
$folder_enc = $_GET['folder'] ?? '';
if ($folder_enc !== '') {
    $fid = (int)decrypt_id($folder_enc);
    $stmt = $conn->prepare('SELECT * FROM gdrive_folders WHERE id = ?');
    $stmt->bind_param('i', $fid);
    $stmt->execute();
    $folder = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$folder) {
        flash('Folder tidak ditemukan.', 'danger');
        redirect('index.php');
    }
}

// =====================================================================
// PROSES UPLOAD
// =====================================================================
if ($folder && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Jika file melebihi post_max_size, PHP mengosongkan $_POST & $_FILES
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran upload melebihi batas post_max_size di php.ini (' . ini_get('post_max_size') . ').', 'danger');
        redirect('index.php?folder=' . urlencode($folder_enc));
    }
    verify_csrf();

    $files = $_FILES['files'] ?? null;
    $custom = trim($_POST['custom_name'] ?? '');
    $ok = 0;
    $errors = [];

    if (!$files || !is_array($files['name']) || $files['name'][0] === '') {
        flash('Pilih minimal 1 file.', 'danger');
        redirect('index.php?folder=' . urlencode($folder_enc));
    }

    try {
        $client = google_client($conn);
        $drive = new Google\Service\Drive($client);
        $total = count($files['name']);

        for ($i = 0; $i < $total; $i++) {
            $orig = $files['name'][$i];
            if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                $errors[] = $orig . ' (kode error upload PHP ' . $files['error'][$i] . ')';
                continue;
            }
            if ($files['size'][$i] > MAX_UPLOAD_BYTES) {
                $errors[] = $orig . ' (melebihi ' . format_bytes(MAX_UPLOAD_BYTES) . ')';
                continue;
            }

            $tmp = $files['tmp_name'][$i];
            $name = $orig;
            if ($total === 1 && $custom !== '') {
                $ext = pathinfo($orig, PATHINFO_EXTENSION);
                $name = $custom . ($ext !== '' ? '.' . $ext : '');
            }
            $name = clean_file_name($name);
            $mime = (function_exists('mime_content_type') ? mime_content_type($tmp) : '') ?: ($files['type'][$i] ?: 'application/octet-stream');

            try {
                $df = upload_to_drive($client, $drive, $tmp, $name, $mime, $folder['gdrive_folder_id']);
                $size = (int)($df->size ?? $files['size'][$i]);
                $stmt = $conn->prepare('INSERT INTO user_files (folder_id, gdrive_file_id, file_name, file_mime_type, file_size_bytes, gdrive_webview_link) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('isssis', $folder['id'], $df->id, $df->name, $mime, $size, $df->webViewLink);
                $stmt->execute();
                $stmt->close();
                $ok++;
            } catch (Throwable $t) {
                $errors[] = $orig . ' (' . $t->getMessage() . ')';
            }
        }
    } catch (Throwable $t) {
        $errors[] = $t->getMessage();
    }

    if ($errors) {
        flash("Berhasil $ok file. Gagal: " . implode('; ', $errors), $ok ? 'warning' : 'danger');
    } else {
        flash("Berhasil upload $ok file.");
    }
    redirect('index.php?folder=' . urlencode($folder_enc));
}

// =====================================================================
// TAMPILAN
// =====================================================================
$page_title = $folder ? $folder['folder_name'] : 'File';
require __DIR__ . '/includes/header.php';

$has_token = (bool)get_setting($conn, 'gdrive_refresh_token');
if (!$has_token): ?>
    <div class="alert alert-warning">Google Drive belum terhubung. Selesaikan dulu di <a href="setup.php">Pengaturan</a>.</div>
<?php endif;

// ---------------------------------------------------------------------
// A. DAFTAR FOLDER
// ---------------------------------------------------------------------
if (!$folder):
    $folders = $conn->query('SELECT f.*, COUNT(u.id) AS total_file, COALESCE(SUM(u.file_size_bytes),0) AS total_size FROM gdrive_folders f LEFT JOIN user_files u ON u.folder_id = f.id GROUP BY f.id ORDER BY f.folder_name')->fetch_all(MYSQLI_ASSOC);
?>
    <h1 class="h3 mb-4">Folder</h1>
    <?php if (!$folders): ?>
        <div class="text-center text-muted py-5">Belum ada folder. Tambahkan di <a href="setup.php">Pengaturan</a>.</div>
    <?php endif; ?>
    <div class="row g-3">
        <?php foreach ($folders as $f): ?>
            <div class="col-sm-6 col-lg-4">
                <a href="index.php?folder=<?= urlencode(encrypt_id($f['id'])) ?>" class="card shadow-sm h-100 text-decoration-none text-dark">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="bi bi-folder-fill text-warning fs-1"></i>
                        <div class="text-truncate">
                            <div class="fw-semibold text-truncate"><?= e($f['folder_name']) ?></div>
                            <small class="text-muted"><?= (int)$f['total_file'] ?> file · <?= format_bytes($f['total_size']) ?></small>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php
// ---------------------------------------------------------------------
// B. ISI FOLDER
// ---------------------------------------------------------------------
else:
    $q = trim($_GET['q'] ?? '');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = 20;
    $offset = ($page - 1) * $limit;
    $like = '%' . $q . '%';

    $stmt = $conn->prepare('SELECT COUNT(*) AS c FROM user_files WHERE folder_id = ? AND file_name LIKE ?');
    $stmt->bind_param('is', $folder['id'], $like);
    $stmt->execute();
    $total = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    $pages = max(1, (int)ceil($total / $limit));

    $stmt = $conn->prepare('SELECT * FROM user_files WHERE folder_id = ? AND file_name LIKE ? ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?');
    $stmt->bind_param('isii', $folder['id'], $like, $limit, $offset);
    $stmt->execute();
    $files = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $base_q = 'index.php?folder=' . urlencode($folder_enc) . ($q !== '' ? '&q=' . urlencode($q) : '');
?>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="index.php">Folder</a></li>
            <li class="breadcrumb-item active"><?= e($folder['folder_name']) ?></li>
        </ol>
    </nav>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" id="uploadForm">
                <?= csrf_field() ?>
                <div class="row g-2 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Pilih file (bisa banyak, maks <?= format_bytes(MAX_UPLOAD_BYTES) ?>/file)</label>
                        <input type="file" name="files[]" class="form-control" multiple required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Nama kustom (opsional, 1 file)</label>
                        <input type="text" name="custom_name" class="form-control" placeholder="Tanpa ekstensi">
                    </div>
                    <div class="col-md-2 d-grid">
                        <button class="btn btn-primary" id="uploadBtn"><i class="bi bi-cloud-upload"></i> Upload</button>
                    </div>
                </div>
                <div class="progress mt-3 d-none" id="uploadProgress" style="height: 22px;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" style="width:0%">0%</div>
                </div>
            </form>
        </div>
    </div>

    <form method="GET" class="mb-3">
        <input type="hidden" name="folder" value="<?= e($folder_enc) ?>">
        <div class="input-group">
            <input type="search" name="q" class="form-control" placeholder="Cari nama file..." value="<?= e($q) ?>">
            <button class="btn btn-outline-secondary"><i class="bi bi-search"></i></button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Nama File</th><th class="d-none d-md-table-cell">Ukuran</th><th class="d-none d-md-table-cell">Tanggal</th><th class="text-end">Aksi</th></tr>
                </thead>
                <tbody>
                <?php if (!$files): ?>
                    <tr><td colspan="4" class="text-center text-muted py-4"><?= $q !== '' ? 'Tidak ada file cocok.' : 'Folder masih kosong.' ?></td></tr>
                <?php endif; ?>
                <?php foreach ($files as $row):
                    $enc = encrypt_id($row['id']);
                    $mime = (string)$row['file_mime_type'];
                    $icon = str_starts_with($mime, 'image/') ? 'bi-file-earmark-image text-success'
                        : (str_starts_with($mime, 'video/') ? 'bi-file-earmark-play text-danger'
                        : (str_contains($mime, 'pdf') ? 'bi-file-earmark-pdf text-danger'
                        : (str_contains($mime, 'zip') || str_contains($mime, 'rar') ? 'bi-file-earmark-zip text-warning' : 'bi-file-earmark-text text-secondary')));
                    $base_name = pathinfo($row['file_name'], PATHINFO_FILENAME);
                ?>
                    <tr>
                        <td class="text-break">
                            <i class="bi <?= $icon ?> me-1"></i>
                            <a href="download.php?id=<?= urlencode($enc) ?>&inline=1" target="_blank" class="text-decoration-none"><?= e($row['file_name']) ?></a>
                        </td>
                        <td class="d-none d-md-table-cell text-nowrap"><?= format_bytes($row['file_size_bytes']) ?></td>
                        <td class="d-none d-md-table-cell text-nowrap small text-muted"><?= date('d M Y H:i', strtotime($row['created_at'])) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="download.php?id=<?= urlencode($enc) ?>" class="btn btn-sm btn-success" title="Download"><i class="bi bi-download"></i></a>
                            <?php if ($row['gdrive_webview_link']): ?>
                                <a href="<?= e($row['gdrive_webview_link']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary" title="Buka di Google Drive"><i class="bi bi-google"></i></a>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-warning" title="Ganti nama"
                                data-bs-toggle="modal" data-bs-target="#renameModal"
                                data-id="<?= e($enc) ?>" data-name="<?= e($base_name) ?>"><i class="bi bi-pencil"></i></button>
                            <form action="delete.php" method="POST" class="d-inline" onsubmit="return confirm('Hapus file ini dari Google Drive?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= e($enc) ?>">
                                <button class="btn btn-sm btn-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="mt-3">
            <ul class="pagination justify-content-center flex-wrap">
                <?php for ($p = 1; $p <= $pages; $p++): ?>
                    <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e($base_q . '&page=' . $p) ?>"><?= $p ?></a></li>
                <?php endfor; ?>
            </ul>
        </nav>
    <?php endif; ?>

    <!-- MODAL RENAME -->
    <div class="modal fade" id="renameModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form action="rename.php" method="POST" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="id" id="renameId">
                <div class="modal-header"><h5 class="modal-title">Ganti Nama File</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <input type="text" name="new_name" id="renameName" class="form-control" required>
                    <div class="form-text">Ekstensi file tetap dipertahankan.</div>
                </div>
                <div class="modal-footer"><button class="btn btn-primary">Simpan</button></div>
            </form>
        </div>
    </div>

    <script>
    document.getElementById('renameModal').addEventListener('show.bs.modal', function (ev) {
        const btn = ev.relatedTarget;
        document.getElementById('renameId').value = btn.dataset.id;
        document.getElementById('renameName').value = btn.dataset.name;
    });

    // Progress bar upload (bagian browser -> server). Setelah 100%, server lanjut mengirim ke Google Drive.
    document.getElementById('uploadForm').addEventListener('submit', function (ev) {
        ev.preventDefault();
        const form = this, wrap = document.getElementById('uploadProgress'), bar = wrap.firstElementChild, btn = document.getElementById('uploadBtn');
        const xhr = new XMLHttpRequest();
        btn.disabled = true;
        wrap.classList.remove('d-none');
        xhr.upload.addEventListener('progress', function (e) {
            if (!e.lengthComputable) return;
            const pct = Math.round(e.loaded / e.total * 100);
            bar.style.width = pct + '%';
            bar.textContent = pct < 100 ? pct + '%' : 'Mengirim ke Google Drive...';
        });
        xhr.addEventListener('loadend', function () { window.location.href = window.location.href; });
        xhr.open('POST', window.location.href);
        xhr.send(new FormData(form));
    });
    </script>
<?php endif;

require __DIR__ . '/includes/footer.php';
