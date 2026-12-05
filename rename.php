<?php
require_once __DIR__ . '/config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
verify_csrf();

$id = (int)decrypt_id($_POST['id'] ?? '');
$new_base = trim((string)($_POST['new_name'] ?? ''));

if (!$id || $new_base === '') {
    flash('Data rename tidak valid.', 'danger');
    redirect('index.php');
}

$stmt = $conn->prepare('SELECT * FROM user_files WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$file) {
    flash('File tidak ditemukan.', 'danger');
    redirect('index.php');
}

$back = 'index.php?folder=' . urlencode(encrypt_id($file['folder_id']));

try {
    $new_base = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $new_base);
    $ext = pathinfo($file['file_name'], PATHINFO_EXTENSION);
    $new_full = trim(mb_substr($new_base, 0, 180)) . ($ext !== '' ? '.' . $ext : '');

    if ($new_full === $file['file_name']) {
        throw new Exception('Nama baru sama dengan nama lama.');
    }

    $drive = drive_service($conn);
    $meta = new Google\Service\Drive\DriveFile(['name' => $new_full]);
    $drive->files->update($file['gdrive_file_id'], $meta, [
        'fields' => 'id, name',
        'supportsAllDrives' => true,
    ]);

    $upd = $conn->prepare('UPDATE user_files SET file_name = ? WHERE id = ?');
    $upd->bind_param('si', $new_full, $id);
    $upd->execute();
    $upd->close();

    flash('Nama file diubah menjadi "' . $new_full . '".');
} catch (Throwable $t) {
    flash('Gagal mengubah nama: ' . $t->getMessage(), 'danger');
}

redirect($back);
