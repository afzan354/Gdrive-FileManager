<?php
// =====================================================================
// DOCSDRIVE - KONFIGURASI UTAMA
// Ubah bagian bertanda [WAJIB DIUBAH] sebelum dipakai.
// =====================================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

// 1. DATABASE [WAJIB DIUBAH]
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'docsdrive');

// 2. BASE URL tanpa garis miring di akhir [WAJIB DIUBAH]
// Harus SAMA PERSIS dengan "Authorized redirect URIs" di Google Cloud
// (tanpa bagian /oauth_callback.php).
define('BASE_URL', 'http://localhost/production/docsdrive');

// 3. LOGIN ADMIN SEDERHANA [WAJIB DIUBAH SEBELUM HOSTING]
// Default lokal -> Username: admin | Password: admin123
define('APP_USERNAME', 'admin');
define('APP_PASSWORD', 'admin123');

// 4. KUNCI ENKRIPSI ID (bebas, minimal 32 karakter) [WAJIB DIUBAH]
define('ENCRYPTION_KEY', 'GantiDenganKunciAcak32KarakterLebih!!');
define('ENCRYPTION_METHOD', 'AES-256-CBC');

// 5. BATAS UPLOAD (byte). Pastikan php.ini upload_max_filesize & post_max_size >= nilai ini.
define('MAX_UPLOAD_BYTES', 100 * 1024 * 1024); // 100 MB

$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    die('Folder vendor belum ada. Jalankan "composer install" di folder docsdrive (lihat README.md).');
}
require_once $autoload;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    die('Koneksi database gagal: ' . htmlspecialchars($e->getMessage()));
}

// =====================================================================
// HELPER UMUM
// =====================================================================
function e($string)
{
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

function encrypt_id($id)
{
    $iv = random_bytes(openssl_cipher_iv_length(ENCRYPTION_METHOD));
    $encrypted = openssl_encrypt((string)$id, ENCRYPTION_METHOD, ENCRYPTION_KEY, 0, $iv);
    return strtr(base64_encode($encrypted . '::' . $iv), '+/', '-_');
}

function decrypt_id($encrypted_id)
{
    $decoded = base64_decode(strtr((string)$encrypted_id, '-_', '+/'), true);
    if ($decoded === false) return false;
    $parts = explode('::', $decoded, 2);
    if (count($parts) !== 2 || strlen($parts[1]) !== openssl_cipher_iv_length(ENCRYPTION_METHOD)) return false;
    $plain = openssl_decrypt($parts[0], ENCRYPTION_METHOD, ENCRYPTION_KEY, 0, $parts[1]);
    return ($plain === false) ? false : $plain;
}

function format_bytes($bytes, $precision = 2)
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max((float)$bytes, 0);
    $pow = min((int)floor(($bytes ? log($bytes) : 0) / log(1024)), count($units) - 1);
    return round($bytes / pow(1024, $pow), $precision) . ' ' . $units[$pow];
}

function flash($msg = null, $type = 'success')
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function redirect($path)
{
    header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
    exit;
}

// =====================================================================
// LOGIN & CSRF
// =====================================================================
function is_logged_in()
{
    return !empty($_SESSION['docsdrive_login']);
}

function require_login()
{
    if (!is_logged_in()) redirect('login.php');
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf()
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        die('Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

// =====================================================================
// PENGATURAN (tabel settings)
// =====================================================================
function get_setting($conn, $key)
{
    $stmt = $conn->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row['setting_value'] ?? null;
}

function save_setting($conn, $key, $value)
{
    $stmt = $conn->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $stmt->bind_param('ss', $key, $value);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function delete_setting($conn, $key)
{
    $stmt = $conn->prepare('DELETE FROM settings WHERE setting_key = ?');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $stmt->close();
}

// =====================================================================
// GOOGLE CLIENT
// =====================================================================

/**
 * Membuat Google Client dari credentials.json yang tersimpan di database.
 * Jika $withToken = true, otomatis memakai refresh token yang tersimpan.
 * Melempar Exception dengan pesan jelas jika gagal.
 */
function google_client($conn, $withToken = true)
{
    $json = get_setting($conn, 'gdrive_credentials_json');
    if (empty($json)) {
        throw new Exception('credentials.json belum di-upload. Buka halaman Pengaturan.');
    }
    $config = json_decode($json, true);
    if (!is_array($config)) {
        throw new Exception('credentials.json di database rusak. Upload ulang.');
    }

    $client = new Google\Client();
    $client->setAuthConfig($config);
    $client->setRedirectUri(BASE_URL . '/oauth_callback.php');
    $client->addScope(Google\Service\Drive::DRIVE);
    $client->setAccessType('offline');   // agar dapat refresh token
    $client->setPrompt('consent');       // paksa Google selalu kirim refresh token baru
    $client->setIncludeGrantedScopes(true);

    if (!$withToken) return $client;

    $refresh = get_setting($conn, 'gdrive_refresh_token');
    if (empty($refresh)) {
        throw new Exception('Akun Google Drive belum dihubungkan. Buka halaman Pengaturan lalu klik "Hubungkan Akun Google".');
    }

    // Pakai ulang access token yang masih berlaku (hemat request ke Google)
    $cached = $_SESSION['gdrive_access_token'] ?? null;
    if (is_array($cached)) {
        $client->setAccessToken($cached);
    }
    if (!is_array($cached) || $client->isAccessTokenExpired()) {
        $token = $client->fetchAccessTokenWithRefreshToken($refresh);
        if (isset($token['error'])) {
            unset($_SESSION['gdrive_access_token']);
            $detail = $token['error_description'] ?? $token['error'];
            if ($token['error'] === 'invalid_grant') {
                $detail .= ' — Refresh token kedaluwarsa/dicabut. Hubungkan ulang akun di halaman Pengaturan (lihat README bagian Troubleshooting).';
            }
            throw new Exception('Gagal memperbarui token Google: ' . $detail);
        }
        // Google kadang mengirim refresh token baru, simpan jika ada
        if (!empty($token['refresh_token']) && $token['refresh_token'] !== $refresh) {
            save_setting($conn, 'gdrive_refresh_token', $token['refresh_token']);
        }
        $_SESSION['gdrive_access_token'] = $client->getAccessToken();
    }
    return $client;
}

function drive_service($conn)
{
    return new Google\Service\Drive(google_client($conn));
}
