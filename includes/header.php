<?php
// Dipanggil setelah config.php. Variabel opsional: $page_title
$page_title = $page_title ?? 'DocsDrive';
$current = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?> - DocsDrive</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php if (is_logged_in()): ?>
<nav class="navbar navbar-expand bg-white border-bottom mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/index.php"><i class="bi bi-hdd-network text-primary"></i> DocsDrive</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link <?= $current === 'index.php' ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>/index.php"><i class="bi bi-folder2"></i> File</a>
            <a class="nav-link <?= $current === 'setup.php' ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>/setup.php"><i class="bi bi-gear"></i> Pengaturan</a>
            <a class="nav-link <?= $current === 'panduan.php' ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>/panduan.php"><i class="bi bi-book"></i> Panduan</a>
            <a class="nav-link text-danger" href="<?= BASE_URL ?>/logout.php" title="Keluar"><i class="bi bi-box-arrow-right"></i></a>
        </div>
    </div>
</nav>
<?php endif; ?>
<main class="container pb-5">
<?php if ($f = flash()): ?>
    <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show">
        <?= e($f['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
