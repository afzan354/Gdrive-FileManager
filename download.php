<?php
require_once __DIR__ . '/config.php';
require_login();

$id = (int)decrypt_id($_GET['id'] ?? '');
if (!$id) {
    http_response_code(400);
    die('ID file tidak valid.');
}

$stmt = $conn->prepare('SELECT * FROM user_files WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$file) {
    http_response_code(404);
    die('File tidak ditemukan di database.');
}

try {
    $drive = drive_service($conn);
    $response = $drive->files->get($file['gdrive_file_id'], [
        'alt' => 'media',
        'supportsAllDrives' => true,
    ]);

    $mime = $file['file_mime_type'] ?: 'application/octet-stream';
    $safe_name = str_replace(['"', "\r", "\n"], '', $file['file_name']);
    $inline = !empty($_GET['inline']);
    // Hanya izinkan inline untuk tipe aman (gambar, PDF, teks, audio, video) — mencegah XSS dari file HTML/SVG
    $allow_inline = $inline && (
        preg_match('#^(image/(jpeg|png|gif|webp)|application/pdf|text/plain|audio/|video/)#i', $mime) === 1
    );

    // Matikan output buffering agar streaming hemat RAM
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . ($allow_inline ? 'inline' : 'attachment') . '; filename="' . $safe_name . '"; filename*=UTF-8\'\'' . rawurlencode($safe_name));
    if (!empty($file['file_size_bytes'])) {
        header('Content-Length: ' . (int)$file['file_size_bytes']);
    }
    header('Cache-Control: private, must-revalidate');

    $body = $response->getBody();
    while (!$body->eof()) {
        echo $body->read(1024 * 256); // 256 KB per chunk
        flush();
    }
    exit;
} catch (Throwable $t) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Gagal mengunduh file: ' . $t->getMessage();
    exit;
}
