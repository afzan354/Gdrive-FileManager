<?php
require_once __DIR__ . '/config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
verify_csrf();

$id = (int)decrypt_id($_POST['id'] ?? '');
if (!$id) {
    flash('ID file tidak valid.', 'danger');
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
    $drive = drive_service($conn);
    try {
        $drive->files->delete($file['gdrive_file_id'], ['supportsAllDrives' => true]);
    } catch (Google\Service\Exception $ge) {
        // Jika 404 (file sudah dihapus manual di Google Drive), tetap bersihkan record di DB
        if ((int)$ge->getCode() !== 404) {
            throw $ge;
        }
    }

    $del = $conn->prepare('DELETE FROM user_files WHERE id = ?');
    $del->bind_param('i', $id);
    $del->execute();
    $del->close();

    flash('File "' . $file['file_name'] . '" berhasil dihapus.');
} catch (Throwable $t) {
    flash('Gagal menghapus file: ' . $t->getMessage(), 'danger');
}

redirect($back);
