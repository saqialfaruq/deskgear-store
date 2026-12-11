<?php
require_once 'config/koneksi.php';

$page_title = 'Katalog Produk';

// Daftar kategori resmi toko (dipakai untuk tombol filter & validasi input)
$daftar_kategori = ['Mousepad', 'Keycaps', 'Stand Laptop', 'Audio & Kabel'];

// Ambil parameter filter kategori dan kata kunci pencarian dari URL (method GET)
$kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
$cari     = isset($_GET['cari']) ? trim($_GET['cari']) : '';

// Bangun query dinamis yang aman menggunakan Prepared Statement (mencegah SQL Injection)
$sql    = "SELECT id, kategori, nama_produk, harga, stok, deskripsi, gambar FROM products WHERE 1=1";
$params = [];
$types  = "";

// Jika kategori valid dipilih, tambahkan kondisi filter kategori
if ($kategori !== '' && in_array($kategori, $daftar_kategori, true)) {
    $sql     .= " AND kategori = ?";
    $params[] = $kategori;
    $types   .= "s";
} else {
    $kategori = ''; // Reset jika input kategori di URL tidak valid
}

// Jika ada kata kunci pencarian, cari di nama produk maupun deskripsi
if ($cari !== '') {
    $sql     .= " AND (nama_produk LIKE ? OR deskripsi LIKE ?)";
    $keyword  = "%" . $cari . "%";
    $params[] = $keyword;
    $params[] = $keyword;
    $types   .= "ss";
}

$sql .= " ORDER BY id DESC";

// Siapkan dan eksekusi statement MySQLi
$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result      = mysqli_stmt_get_result($stmt);
$produk_list = mysqli_fetch_all($result, MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

// Pemetaan ikon Bootstrap untuk placeholder jika gambar produk belum tersedia
$ikon_kategori = [
    'Mousepad'      => 'bi-mouse',
    'Keycaps'       => 'bi-keyboard',
    'Stand Laptop'  => 'bi-laptop',
    'Audio & Kabel' => 'bi-headphones',
];

include 'includes/header.php';
?>

<!-- Hero Section -->
<section class="bg-dark text-light py-5 mb-4 border-bottom border-secondary">
    <div class="container">
        <div class="row align-items-center gy-3">
            <div class="col-lg-8">
                <span class="badge bg-info text-dark mb-2">Aksesoris Gadget &amp; Desk Setup</span>
                <h1 class="display-6 fw-bold mb-2">Upgrade Meja Kerjamu Jadi Lebih Produktif &amp; Estetik</h1>
                <p class="text-secondary mb-3">
                    Temukan mousepad presisi, keycaps custom, stand laptop ergonomis, hingga perlengkapan audio &amp; kabel berkualitas untuk setup harianmu.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="#katalog" class="btn btn-info text-dark fw-semibold">
                        <i class="bi bi-bag-check me-1"></i>Belanja Sekarang
                    </a>
                    <a href="lacak.php" class="btn btn-outline-light">
                        <i class="bi bi-truck me-1"></i>Lacak Pesanan
                    </a>
                </div>
            </div>
            <div class="col-lg-4 d-none d-lg-block text-center">
                <div class="p-4 rounded-4 bg-secondary bg-opacity-10 border border-secondary">
                    <i class="bi bi-pc-display-horizontal display-1 text-info"></i>
                    <div class="small text-secondary mt-2">Curated Desk Gear Collection</div>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="container" id="katalog">
    <!-- Notifikasi Flash (jika ada pesan dari halaman keranjang) -->
    <?php if (!empty($_SESSION['flash_pesan'])): ?>
        <div class="alert alert-<?= e($_SESSION['flash_tipe'] ?? 'success'); ?> alert-dismissible fade show" role="alert">
            <?= e($_SESSION['flash_pesan']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['flash_pesan'], $_SESSION['flash_tipe']); ?>
    <?php endif; ?>

    <!-- Filter Kategori & Pencarian -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-center">
                <!-- Tombol Filter Kategori -->
                <div class="col-lg-8">
                    <div class="d-flex flex-wrap gap-2">
                        <a href="index.php<?= $cari !== '' ? '?cari=' . urlencode($cari) : ''; ?>"
                           class="btn btn-sm <?= $kategori === '' ? 'btn-dark' : 'btn-outline-secondary'; ?>">
                            Semua
                        </a>
                        <?php foreach ($daftar_kategori as $kat): ?>
                            <?php
                            $query_link = '?kategori=' . urlencode($kat);
                            if ($cari !== '') {
                                $query_link .= '&cari=' . urlencode($cari);
                            }
                            ?>
                            <a href="index.php<?= $query_link; ?>"
                               class="btn btn-sm <?= $kategori === $kat ? 'btn-dark' : 'btn-outline-secondary'; ?>">
                                <?= e($kat); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Form Pencarian Produk -->
                <div class="col-lg-4">
                    <form action="index.php" method="GET" class="input-group input-group-sm">
                        <?php if ($kategori !== ''): ?>
                            <input type="hidden" name="kategori" value="<?= e($kategori); ?>">
                        <?php endif; ?>
                        <input type="text"
                               name="cari"
                               class="form-control"
                               placeholder="Cari mousepad, keycaps, stand..."
                               value="<?= e($cari); ?>">
                        <button class="btn btn-dark" type="submit">
                            <i class="bi bi-search"></i>
                        </button>
                        <?php if ($cari !== '' || $kategori !== ''): ?>
                            <a href="index.php" class="btn btn-outline-secondary" title="Reset Filter">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Info Hasil Filter -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0">
            <?= $kategori !== '' ? 'Kategori: ' . e($kategori) : 'Semua Produk'; ?>
            <?php if ($cari !== ''): ?>
                <small class="text-muted fw-normal">(Pencarian: "<?= e($cari); ?>")</small>
            <?php endif; ?>
        </h2>
        <span class="text-muted small">Menampilkan <?= count($produk_list); ?> produk</span>
    </div>

    <!-- Daftar Produk (Grid Bootstrap 5) -->
    <?php if (empty($produk_list)): ?>
        <div class="card border-0 shadow-sm text-center py-5">
            <div class="card-body">
                <i class="bi bi-box-seam display-4 text-secondary"></i>
                <h5 class="mt-3">Produk tidak ditemukan</h5>
                <p class="text-muted small mb-3">Coba ubah kata kunci pencarian atau pilih kategori lainnya.</p>
                <a href="index.php" class="btn btn-dark btn-sm">Lihat Semua Produk</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4">
            <?php foreach ($produk_list as $produk): ?>
                <?php
                $path_gambar = 'assets/img/' . $produk['gambar'];
                $ada_gambar  = !empty($produk['gambar']) && file_exists($path_gambar);
                $ikon        = $ikon_kategori[$produk['kategori']] ?? 'bi-box';
                $stok_habis  = ((int)$produk['stok'] <= 0);
                ?>
                <div class="col">
                    <div class="card h-100 border-0 shadow-sm card-produk">
                        <!-- Gambar Produk atau Placeholder -->
                        <?php if ($ada_gambar): ?>
                            <img src="<?= e($path_gambar); ?>"
                                 class="card-img-top object-fit-cover"
                                 alt="<?= e($produk['nama_produk']); ?>"
                                 style="height: 200px;">
                        <?php else: ?>
                            <div class="bg-secondary bg-opacity-10 d-flex flex-column justify-content-center align-items-center text-secondary"
                                 style="height: 200px;">
                                <i class="bi <?= $ikon; ?> display-4"></i>
                                <span class="small mt-1"><?= e($produk['kategori']); ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge bg-info bg-opacity-25 text-dark"><?= e($produk['kategori']); ?></span>
                                <?php if ($stok_habis): ?>
                                    <span class="badge bg-danger">Habis</span>
                                <?php else: ?>
                                    <span class="small text-muted">Stok: <?= (int)$produk['stok']; ?></span>
                                <?php endif; ?>
                            </div>

                            <h5 class="card-title h6 fw-bold mb-1"><?= e($produk['nama_produk']); ?></h5>
                            <p class="text-primary fw-bold mb-2"><?= format_rupiah($produk['harga']); ?></p>
                            <p class="card-text small text-muted flex-grow-1">
                                <?= e(mb_strimwidth($produk['deskripsi'], 0, 75, '...')); ?>
                            </p>

                            <div class="d-flex gap-2 mt-2">
                                <!-- Tombol Buka Modal Detail -->
                                <button type="button"
                                        class="btn btn-outline-secondary btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalDetail<?= (int)$produk['id']; ?>">
                                    Detail
                                </button>

                                <!-- Form Tambah Cepat ke Keranjang -->
                                <form action="keranjang.php" method="POST" class="flex-grow-1">
                                    <input type="hidden" name="aksi" value="tambah">
                                    <input type="hidden" name="product_id" value="<?= (int)$produk['id']; ?>">
                                    <input type="hidden" name="qty" value="1">
                                    <button type="submit"
                                            class="btn btn-dark btn-sm w-100"
                                            <?= $stok_habis ? 'disabled' : ''; ?>>
                                        <i class="bi bi-cart-plus me-1"></i><?= $stok_habis ? 'Stok Habis' : '+ Keranjang'; ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal Detail Produk (Bootstrap 5 Murni) -->
                <div class="modal fade" id="modalDetail<?= (int)$produk['id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold"><?= e($produk['nama_produk']); ?></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <?php if ($ada_gambar): ?>
                                    <img src="<?= e($path_gambar); ?>"
                                         class="img-fluid rounded mb-3 w-100 object-fit-cover"
                                         alt="<?= e($produk['nama_produk']); ?>"
                                         style="max-height: 250px;">
                                <?php endif; ?>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-info text-dark"><?= e($produk['kategori']); ?></span>
                                    <span class="fw-bold text-primary fs-5"><?= format_rupiah($produk['harga']); ?></span>
                                </div>
                                <p class="text-muted small mb-2">Sisa Stok: <strong><?= (int)$produk['stok']; ?></strong></p>
                                <p class="mb-0"><?= nl2br(e($produk['deskripsi'])); ?></p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                                <?php if (!$stok_habis): ?>
                                    <form action="keranjang.php" method="POST" class="d-flex align-items-center gap-2">
                                        <input type="hidden" name="aksi" value="tambah">
                                        <input type="hidden" name="product_id" value="<?= (int)$produk['id']; ?>">
                                        <input type="number"
                                               name="qty"
                                               value="1"
                                               min="1"
                                               max="<?= (int)$produk['stok']; ?>"
                                               class="form-control form-control-sm"
                                               style="width: 70px;">
                                        <button type="submit" class="btn btn-dark btn-sm">
                                            <i class="bi bi-cart-plus me-1"></i>Tambah ke Keranjang
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
