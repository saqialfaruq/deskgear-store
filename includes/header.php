<?php
// Pastikan session tersedia jika header dipanggil sebelum koneksi.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Prefix path relatif (set $base_path = '../' jika dipanggil dari dalam folder admin/)
$base_path = isset($base_path) ? $base_path : '';

// Judul halaman dinamis (bisa diubah dari masing-masing halaman sebelum include header)
$page_title = isset($page_title) ? $page_title . ' - DeskGear Store' : 'DeskGear Store - Aksesoris Gadget & Desk Setup';

// Hitung total kuantitas barang di keranjang belanja dari $_SESSION
$total_item_keranjang = 0;
if (!empty($_SESSION['keranjang']) && is_array($_SESSION['keranjang'])) {
    $total_item_keranjang = array_sum($_SESSION['keranjang']);
}

// Deteksi nama file halaman yang sedang dibuka untuk memberi tanda menu aktif
$halaman_aktif = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?></title>

    <!-- Bootstrap 5 CSS via CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons via CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Sedikit CSS tambahan murni untuk kerapian tampilan -->
    <style>
        body {
            background-color: #f8f9fa;
        }
        .navbar-brand {
            letter-spacing: 0.3px;
        }
        .card-produk {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .card-produk:hover {
            transform: translateY(-4px);
            box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .08) !important;
        }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

<!-- Navbar Utama -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= $base_path; ?>index.php">
            <i class="bi bi-keyboard text-info"></i>
            <span>DeskGear<span class="text-info">.id</span></span>
        </a>

        <!-- Tombol Toggle untuk layar HP / Mobile -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarUtama" aria-controls="navbarUtama" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarUtama">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= ($halaman_aktif === 'index.php' && $base_path === '') ? 'active fw-semibold' : ''; ?>" href="<?= $base_path; ?>index.php">
                        <i class="bi bi-grid me-1"></i>Katalog
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= ($halaman_aktif === 'lacak.php') ? 'active fw-semibold' : ''; ?>" href="<?= $base_path; ?>lacak.php">
                        <i class="bi bi-truck me-1"></i>Lacak Pesanan
                    </a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-2">
                <!-- Tombol Keranjang dengan Badge Jumlah Item -->
                <a href="<?= $base_path; ?>keranjang.php" class="btn btn-outline-info position-relative">
                    <i class="bi bi-cart3 me-1"></i>Keranjang
                    <?php if ($total_item_keranjang > 0): ?>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                            <?= $total_item_keranjang; ?>
                        </span>
                    <?php endif; ?>
                </a>

                <!-- Link ke Halaman Admin -->
                <?php if (!empty($_SESSION['admin_logged_in'])): ?>
                    <a href="<?= $base_path; ?>admin/index.php" class="btn btn-info text-dark fw-semibold">
                        <i class="bi bi-speedometer2 me-1"></i>Dashboard
                    </a>
                <?php else: ?>
                    <a href="<?= $base_path; ?>admin/login.php" class="btn btn-outline-light btn-sm ms-1">
                        <i class="bi bi-person-lock me-1"></i>Admin
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<!-- Konten Utama Halaman (akan ditutup di footer.php) -->
<main class="flex-grow-1">
