<?php
require_once 'config/koneksi.php';

// Inisialisasi array keranjang di session jika belum ada
// Format penyimpanan: $_SESSION['keranjang'][product_id] = qty
if (!isset($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
    $_SESSION['keranjang'] = [];
}

/**
 * Helper lokal untuk menyimpan pesan notifikasi sementara (Flash Message)
 */
function set_flash($pesan, $tipe = 'success') {
    $_SESSION['flash_pesan'] = $pesan;
    $_SESSION['flash_tipe']  = $tipe;
}

// =========================================================================
// 1. PROSES AKSI KERANJANG (POST: Tambah / Update | GET: Hapus / Kosongkan)
// =========================================================================

// A. Aksi via POST (Tambah produk dari katalog atau Update jumlah di keranjang)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $product_id = (int)($_POST['product_id'] ?? 0);
        $qty        = max(1, (int)($_POST['qty'] ?? 1));

        // Ambil data stok terbaru dari database menggunakan Prepared Statement
        $stmt = mysqli_prepare($conn, "SELECT id, nama_produk, stok FROM products WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $product_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $produk = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$produk) {
            set_flash('Produk tidak ditemukan.', 'danger');
            header('Location: index.php');
            exit;
        }

        if ((int)$produk['stok'] <= 0) {
            set_flash('Maaf, stok "' . $produk['nama_produk'] . '" sedang habis.', 'warning');
            header('Location: index.php');
            exit;
        }

        // Hitung jumlah baru dan pastikan tidak melebihi stok yang tersedia
        $qty_lama = $_SESSION['keranjang'][$product_id] ?? 0;
        $qty_baru = $qty_lama + $qty;

        if ($qty_baru > (int)$produk['stok']) {
            $_SESSION['keranjang'][$product_id] = (int)$produk['stok'];
            set_flash('Jumlah "' . $produk['nama_produk'] . '" disesuaikan ke maksimal stok (' . (int)$produk['stok'] . ').', 'warning');
        } else {
            $_SESSION['keranjang'][$product_id] = $qty_baru;
            set_flash('"' . $produk['nama_produk'] . '" berhasil ditambahkan ke keranjang.', 'success');
        }

        header('Location: keranjang.php');
        exit;
    }

    if ($aksi === 'update' && isset($_POST['qty']) && is_array($_POST['qty'])) {
        $ada_penyesuaian_stok = false;

        foreach ($_POST['qty'] as $id => $jumlah) {
            $product_id = (int)$id;
            $qty_input  = (int)$jumlah;

            // Jika jumlah diubah menjadi 0 atau kurang, hapus item dari keranjang
            if ($qty_input <= 0) {
                unset($_SESSION['keranjang'][$product_id]);
                continue;
            }

            // Cek stok terkini di database sebelum menyimpan jumlah baru
            $stmt = mysqli_prepare($conn, "SELECT stok FROM products WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $product_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $produk = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if (!$produk || (int)$produk['stok'] <= 0) {
                unset($_SESSION['keranjang'][$product_id]);
                $ada_penyesuaian_stok = true;
            } elseif ($qty_input > (int)$produk['stok']) {
                $_SESSION['keranjang'][$product_id] = (int)$produk['stok'];
                $ada_penyesuaian_stok = true;
            } else {
                $_SESSION['keranjang'][$product_id] = $qty_input;
            }
        }

        if ($ada_penyesuaian_stok) {
            set_flash('Keranjang diperbarui, sebagian jumlah disesuaikan dengan batas stok tersedia.', 'warning');
        } else {
            set_flash('Jumlah keranjang berhasil diperbarui.', 'success');
        }

        header('Location: keranjang.php');
        exit;
    }
}

// B. Aksi via GET (Hapus satu item atau kosongkan seluruh keranjang)
if (isset($_GET['hapus'])) {
    $hapus_id = (int)$_GET['hapus'];
    if (isset($_SESSION['keranjang'][$hapus_id])) {
        unset($_SESSION['keranjang'][$hapus_id]);
        set_flash('Produk berhasil dihapus dari keranjang.', 'info');
    }
    header('Location: keranjang.php');
    exit;
}

if (isset($_GET['kosongkan'])) {
    $_SESSION['keranjang'] = [];
    set_flash('Keranjang belanja telah dikosongkan.', 'info');
    header('Location: keranjang.php');
    exit;
}

// =========================================================================
// 2. AMBIL DETAIL PRODUK DI KERANJANG DARI DATABASE
// =========================================================================
$items_keranjang = [];
$grand_total     = 0;
$total_qty       = 0;

if (!empty($_SESSION['keranjang'])) {
    // Ambil semua product_id yang ada di session
    $ids          = array_keys($_SESSION['keranjang']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types        = str_repeat('i', count($ids));

    // Query semua produk sekaligus menggunakan Prepared Statement IN (?, ?, ...)
    $sql  = "SELECT id, kategori, nama_produk, harga, stok, gambar FROM products WHERE id IN ($placeholders)";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$ids);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $pid = (int)$row['id'];
        $qty = (int)($_SESSION['keranjang'][$pid] ?? 0);

        // Pastikan qty tidak melebihi stok terbaru di database
        if ((int)$row['stok'] <= 0) {
            unset($_SESSION['keranjang'][$pid]);
            continue;
        }
        if ($qty > (int)$row['stok']) {
            $qty = (int)$row['stok'];
            $_SESSION['keranjang'][$pid] = $qty;
        }

        $subtotal     = (int)$row['harga'] * $qty;
        $grand_total += $subtotal;
        $total_qty   += $qty;

        $row['qty']      = $qty;
        $row['subtotal'] = $subtotal;
        $items_keranjang[] = $row;
    }
    mysqli_stmt_close($stmt);
}

$page_title = 'Keranjang Belanja';
include 'includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1"><i class="bi bi-cart3 me-2 text-info"></i>Keranjang Belanja</h1>
            <p class="text-muted small mb-0">Periksa kembali produk dan jumlah sebelum melanjutkan ke checkout.</p>
        </div>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Lanjut Belanja
        </a>
    </div>

    <!-- Notifikasi Flash -->
    <?php if (!empty($_SESSION['flash_pesan'])): ?>
        <div class="alert alert-<?= e($_SESSION['flash_tipe'] ?? 'info'); ?> alert-dismissible fade show" role="alert">
            <?= e($_SESSION['flash_pesan']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['flash_pesan'], $_SESSION['flash_tipe']); ?>
    <?php endif; ?>

    <?php if (empty($items_keranjang)): ?>
        <!-- Tampilan Jika Keranjang Kosong -->
        <div class="card border-0 shadow-sm text-center py-5">
            <div class="card-body">
                <i class="bi bi-cart-x display-3 text-secondary"></i>
                <h4 class="mt-3 fw-bold">Keranjang kamu masih kosong</h4>
                <p class="text-muted small mb-4">Yuk pilih mousepad, keycaps, stand laptop, atau aksesoris desk setup favoritmu!</p>
                <a href="index.php" class="btn btn-dark">
                    <i class="bi bi-grid me-1"></i>Lihat Katalog Produk
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <!-- Tabel Daftar Produk di Keranjang -->
            <div class="col-lg-8">
                <form action="keranjang.php" method="POST">
                    <input type="hidden" name="aksi" value="update">

                    <div class="card border-0 shadow-sm">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Produk</th>
                                        <th class="text-end">Harga</th>
                                        <th class="text-center" style="width: 110px;">Jumlah</th>
                                        <th class="text-end">Subtotal</th>
                                        <th class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($items_keranjang as $item): ?>
                                        <?php
                                        $path_gambar = 'assets/img/' . $item['gambar'];
                                        $ada_gambar  = !empty($item['gambar']) && file_exists($path_gambar);
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center gap-3">
                                                    <?php if ($ada_gambar): ?>
                                                        <img src="<?= e($path_gambar); ?>"
                                                             alt="<?= e($item['nama_produk']); ?>"
                                                             class="rounded object-fit-cover"
                                                             style="width: 56px; height: 56px;">
                                                    <?php else: ?>
                                                        <div class="bg-secondary bg-opacity-10 rounded d-flex justify-content-center align-items-center text-secondary flex-shrink-0"
                                                             style="width: 56px; height: 56px;">
                                                            <i class="bi bi-box-seam fs-4"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div>
                                                        <div class="fw-semibold"><?= e($item['nama_produk']); ?></div>
                                                        <small class="text-muted"><?= e($item['kategori']); ?> &bull; Stok: <?= (int)$item['stok']; ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-end text-nowrap"><?= format_rupiah($item['harga']); ?></td>
                                            <td>
                                                <input type="number"
                                                       name="qty[<?= (int)$item['id']; ?>]"
                                                       value="<?= (int)$item['qty']; ?>"
                                                       min="1"
                                                       max="<?= (int)$item['stok']; ?>"
                                                       class="form-control form-control-sm text-center">
                                            </td>
                                            <td class="text-end fw-semibold text-nowrap"><?= format_rupiah($item['subtotal']); ?></td>
                                            <td class="text-center">
                                                <a href="keranjang.php?hapus=<?= (int)$item['id']; ?>"
                                                   class="btn btn-outline-danger btn-sm"
                                                   title="Hapus produk"
                                                   onclick="return confirm('Hapus produk ini dari keranjang?');">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="card-footer bg-white d-flex flex-wrap justify-content-between gap-2 py-3">
                            <a href="keranjang.php?kosongkan=1"
                               class="btn btn-outline-danger btn-sm"
                               onclick="return confirm('Kosongkan seluruh keranjang?');">
                                <i class="bi bi-x-circle me-1"></i>Kosongkan Keranjang
                            </a>
                            <button type="submit" class="btn btn-outline-dark btn-sm">
                                <i class="bi bi-arrow-clockwise me-1"></i>Perbarui Jumlah
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Ringkasan Belanja -->
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-dark text-light fw-semibold">
                        <i class="bi bi-receipt me-2 text-info"></i>Ringkasan Belanja
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Total Barang</span>
                            <span class="fw-semibold"><?= $total_qty; ?> pcs</span>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <span class="fw-bold">Total Bayar</span>
                            <span class="fs-5 fw-bold text-primary"><?= format_rupiah($grand_total); ?></span>
                        </div>
                        <a href="checkout.php" class="btn btn-dark w-100 py-2 fw-semibold">
                            Lanjut ke Checkout <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
