<?php
require_once __DIR__ . '/config.php';

if (is_logged_in()) redirect('index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $user = (string)($_POST['username'] ?? '');
    $pass = (string)($_POST['password'] ?? '');

    // Jeda kecil untuk memperlambat percobaan tebak password
    usleep(300000);

    if (hash_equals(APP_USERNAME, $user) && hash_equals(APP_PASSWORD, $pass)) {
        session_regenerate_id(true);
        $_SESSION['docsdrive_login'] = true;
        redirect('index.php');
    }
    $error = 'Username atau password salah.';
}

$page_title = 'Login';
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center mt-5">
    <div class="col-sm-8 col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-4 text-center"><i class="bi bi-hdd-network text-primary"></i> DocsDrive</h1>
                <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button class="btn btn-primary w-100">Masuk</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
