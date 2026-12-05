<?php
require_once __DIR__ . '/config.php';
require_login();

// User menekan "Cancel" / ditolak di halaman Google
if (isset($_GET['error'])) {
    flash('Otorisasi dibatalkan: ' . $_GET['error'] . ($_GET['error'] === 'access_denied' ? ' (pastikan email Anda terdaftar sebagai Test user, lihat README Langkah 4).' : ''), 'danger');
    redirect('setup.php');
}

if (!isset($_GET['code'])) {
    redirect('setup.php');
}

// Cegah CSRF pada OAuth
$state = $_GET['state'] ?? '';
$expected = $_SESSION['oauth_state'] ?? '';
unset($_SESSION['oauth_state']);
if ($expected === '' || !hash_equals($expected, (string)$state)) {
    flash('State OAuth tidak cocok. Ulangi klik "Hubungkan Akun Google".', 'danger');
    redirect('setup.php');
}

try {
    $client = google_client($conn, false);
    $token = $client->fetchAccessTokenWithAuthCode($_GET['code']);

    if (isset($token['error'])) {
        throw new Exception($token['error_description'] ?? $token['error']);
    }
    if (empty($token['refresh_token'])) {
        throw new Exception('Google tidak mengirim refresh token. Buka https://myaccount.google.com/permissions, hapus akses aplikasi ini, lalu hubungkan ulang.');
    }

    save_setting($conn, 'gdrive_refresh_token', $token['refresh_token']);
    $_SESSION['gdrive_access_token'] = $client->getAccessToken();

    // Simpan email akun (informasi saja)
    try {
        $about = (new Google\Service\Drive($client))->about->get(['fields' => 'user(emailAddress)']);
        save_setting($conn, 'gdrive_account_email', $about->getUser()->getEmailAddress());
    } catch (Throwable $t) {
    }

    flash('Berhasil terhubung ke Google Drive.');
} catch (Throwable $t) {
    flash('Gagal otorisasi: ' . $t->getMessage(), 'danger');
}

redirect('setup.php');
