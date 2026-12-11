<?php
require_once '../config/koneksi.php';

// Proteksi Halaman: wajib login sebagai admin
if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login.php?status=harus_login');
    exit;
}

$daftar_status = ['Menunggu Verifikasi', 'Diproses', 'Dikirim', 'Selesai', 'Dibatalkan'];

// =========================================================================
// 1. PROSES UPDATE STATUS PESANAN & INPUT NOMOR RESI (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order_id    = (int)($_POST['order_id'] ?? 0);
    $status_baru = trim($_POST['status'] ?? '');
    $no_resi     = trim($_POST['no_resi'] ?? '');

    if ($order_id > 0 && in_array($status_baru, $daftar_status, true)) {
        // Ambil status lama pesanan untuk mengecek apakah perlu mengembalikan stok
        $stmt_cek = mysqli_prepare($conn, "SELECT kode_invoice, status FROM orders WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_cek, "i", $order_id);
        mysqli_stmt_execute($stmt_cek);
        $res_cek    = mysqli_stmt_get_result($stmt_cek);
        $order_lama = mysqli_fetch_assoc($res_cek);
        mysqli_stmt_close($stmt_cek);

        if ($order_lama) {
            $status_lama = $order_lama['status'];
            mysqli_begin_transaction($conn);

            try {
                // Update status & nomor resi pada tabel orders
                $stmt_upd = mysqli_prepare($conn, "UPDATE orders SET status = ?, no_resi = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt_upd, "ssi", $status_baru, $no_resi, $order_id);
                mysqli_stmt_execute($stmt_upd);
                mysqli_stmt_close($stmt_upd);

                // Jika pesanan baru saja dibatalkan, kembalikan stok produk ke tabel products
                if ($status_lama !== 'Dibatalkan' && $status_baru === 'Dibatalkan') {
                    $stmt_items = mysqli_prepare($conn, "SELECT product_id, qty FROM order_items WHERE order_id = ?");
                    mysqli_stmt_bind_param($stmt_items, "i", $order_id);
                    mysqli_stmt_execute($stmt_items);
                    $res_items = mysqli_stmt_get_result($stmt_items);

                    $stmt_stok = mysqli_prepare($conn, "UPDATE products SET stok = stok + ? WHERE id = ?");
                    while ($it = mysqli_fetch_assoc($res_items)) {
                        $qty_kembali = (int)$it['qty'];
                        $pid_kembali = (int)$it['product_id'];
                        mysqli_stmt_bind_param($stmt_stok, "ii", $qty_kembali, $pid_kembali);
                        mysqli_stmt_execute($stmt_stok);
                    }
                    mysqli_stmt_close($stmt_stok);
                    mysqli_stmt_close($stmt_items);
                }

                mysqli_commit($conn);
                $_SESSION['flash_admin_pesan'] = 'Pesanan ' . $order_lama['kode_invoice'] . ' diperbarui menjadi "' . $status_baru . '".';
                $_SESSION['flash_admin_tipe']  = 'success';
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $_SESSION['flash_admin_pesan'] = 'Gagal memperbarui status pesanan.';
                $_SESSION['flash_admin_tipe']  = 'danger';
            }
        }
    }

    header('Location: index.php');
    exit;
}

// =========================================================================
// 2. RINGKASAN STATISTIK DASHBOARD
// =========================================================================
$stat_order      = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM orders"))['total'] ?? 0;
$stat_verifikasi = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM orders WHERE status = 'Menunggu Verifikasi'"))['total'] ?? 0;
$stat_omzet      = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(total_bayar), 0) AS omzet FROM orders WHERE status != 'Dibatalkan'"))['omzet'] ?? 0;
$stat_produk     = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM products"))['total'] ?? 0;

// =========================================================================
// 3. AMBIL DAFTAR PESANAN (DENGAN FILTER STATUS OPSIONAL)
// =========================================================================
$filter_status = isset($_GET['status']) ? trim($_GET['status']) : '';

if ($filter_status !== '' && in_array($filter_status, $daftar_status, true)) {
    $stmt_orders = mysqli_prepare($conn, "SELECT * FROM orders WHERE status = ? ORDER BY id DESC");
    mysqli_stmt_bind_param($stmt_orders, "s", $filter_status);
} else {
    $filter_status = '';
    $stmt_orders   = mysqli_prepare($conn, "SELECT * FROM orders ORDER BY id DESC");
}

mysqli_stmt_execute($stmt_orders);
$res_orders = mysqli_stmt_get_result($stmt_orders);
$orders     = mysqli_fetch_all($res_orders, MYSQLI_ASSOC);
mysqli_stmt_close($stmt_orders);

// Ambil rincian item untuk semua pesanan yang tampil (dikelompokkan berdasarkan order_id)
$items_by_order = [];
if (!empty($orders)) {
    $order_ids    = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
    $types        = str_repeat('i', count($order_ids));

    $sql_items  = "SELECT oi.order_id, oi.qty, oi.harga_satuan, p.nama_produk
                   FROM order_items oi
                   JOIN products p ON oi.product_id = p.id
                   WHERE oi.order_id IN ($placeholders)";
    $stmt_items = mysqli_prepare($conn, $sql_items);
    mysqli_stmt_bind_param($stmt_items, $types, ...$order_ids);
    mysqli_stmt_execute($stmt_items);
    $res_items = mysqli_stmt_get_result($stmt_items);

    while ($row_item = mysqli_fetch_assoc($res_items)) {
        $items_by_order[(int)$row_item['order_id']][] = $row_item;
    }
    mysqli_stmt_close($stmt_items);
}

$badge_status = [
    'Menunggu Verifikasi' => 'bg-warning text-dark',
    'Diproses'            => 'bg-info text-dark',
    'Dikirim'             => 'bg-primary',
    'Selesai'             => 'bg-success',
    'Dibatalkan'          => 'bg-danger',
];

$base_path  = '../';
$page_title = 'Dashboard Admin';
include '../includes/header.php';
?>

<div class="container py-4">
    <!-- Bar Navigasi Panel Admin -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 pb-3 border-bottom">
        <div>
            <h1 class="h3 fw-bold mb-0"><i class="bi bi-speedometer2 me-2 text-info"></i>Dashboard Admin</h1>
            <small class="text-muted">Halo, <strong><?= e($_SESSION['admin_nama'] ?? 'Admin'); ?></strong> &bull; Verifikasi pembayaran &amp; kelola pengiriman</small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php" class="btn btn-dark btn-sm">
                <i class="bi bi-receipt me-1"></i>Verifikasi Pesanan
            </a>
            <a href="produk.php" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-box-seam me-1"></i>Kelola Produk
            </a>
            <a href="login.php?logout=1" class="btn btn-outline-danger btn-sm" onclick="return confirm('Keluar dari akun admin?');">
                <i class="bi bi-box-arrow-right me-1"></i>Logout
            </a>
        </div>
    </div>

    <!-- Notifikasi Flash Admin -->
    <?php if (!empty($_SESSION['flash_admin_pesan'])): ?>
        <div class="alert alert-<?= e($_SESSION['flash_admin_tipe'] ?? 'info'); ?> alert-dismissible fade show" role="alert">
            <?= e($_SESSION['flash_admin_pesan']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['flash_admin_pesan'], $_SESSION['flash_admin_tipe']); ?>
    <?php endif; ?>

    <!-- Kartu Statistik Ringkas -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="small text-muted">Menunggu Verifikasi</div>
                    <div class="fs-3 fw-bold text-warning"><?= (int)$stat_verifikasi; ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="small text-muted">Total Pesanan</div>
                    <div class="fs-3 fw-bold text-dark"><?= (int)$stat_order; ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="small text-muted">Estimasi Omzet</div>
                    <div class="fs-5 fw-bold text-success mt-1"><?= format_rupiah($stat_omzet); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="small text-muted">Jumlah Produk</div>
                    <div class="fs-3 fw-bold text-primary"><?= (int)$stat_produk; ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Status Pesanan -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="index.php" class="btn btn-sm <?= $filter_status === '' ? 'btn-dark' : 'btn-outline-secondary'; ?>">Semua</a>
        <?php foreach ($daftar_status as $st): ?>
            <a href="index.php?status=<?= urlencode($st); ?>"
               class="btn btn-sm <?= $filter_status === $st ? 'btn-dark' : 'btn-outline-secondary'; ?>">
                <?= e($st); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Tabel Daftar Pesanan -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-bold py-3">
            Daftar Pesanan Masuk (<?= count($orders); ?>)
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Invoice &amp; Tanggal</th>
                        <th>Penerima</th>
                        <th class="text-end">Total Bayar</th>
                        <th>Status</th>
                        <th>No. Resi</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">Belum ada pesanan pada kategori ini.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $ord): ?>
                            <?php
                            $oid         = (int)$ord['id'];
                            $kelas_badge = $badge_status[$ord['status']] ?? 'bg-secondary';
                            $item_list   = $items_by_order[$oid] ?? [];
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-primary small"><?= e($ord['kode_invoice']); ?></div>
                                    <small class="text-muted"><?= date('d M Y, H:i', strtotime($ord['tanggal'])); ?></small>
                                </td>
                                <td>
                                    <div class="fw-semibold small"><?= e($ord['nama_penerima']); ?></div>
                                    <small class="text-muted"><?= e($ord['no_wa']); ?></small>
                                </td>
                                <td class="text-end fw-semibold text-nowrap small"><?= format_rupiah($ord['total_bayar']); ?></td>
                                <td><span class="badge <?= $kelas_badge; ?>"><?= e($ord['status']); ?></span></td>
                                <td class="small">
                                    <?= !empty($ord['no_resi']) ? '<code>' . e($ord['no_resi']) . '</code>' : '<span class="text-muted">-</span>'; ?>
                                </td>
                                <td class="text-center">
                                    <button type="button"
                                            class="btn btn-dark btn-sm"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalOrder<?= $oid; ?>">
                                        <i class="bi bi-eye me-1"></i>Verifikasi
                                    </button>
                                </td>
                            </tr>

                            <!-- Modal Detail, Bukti Bayar, Update Status & Input Resi -->
                            <div class="modal fade" id="modalOrder<?= $oid; ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header bg-dark text-light">
                                            <h5 class="modal-title fw-bold">
                                                Detail Pesanan <span class="text-info"><?= e($ord['kode_invoice']); ?></span>
                                            </h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>

                                        <form action="index.php" method="POST">
                                            <input type="hidden" name="order_id" value="<?= $oid; ?>">

                                            <div class="modal-body">
                                                <div class="row g-3">
                                                    <!-- Kolom Kiri: Info Pembeli & Produk -->
                                                    <div class="col-md-7">
                                                        <div class="p-3 bg-light rounded mb-3 small">
                                                            <div class="fw-bold mb-1">Data Pengiriman</div>
                                                            <div><strong>Nama:</strong> <?= e($ord['nama_penerima']); ?></div>
                                                            <div><strong>WhatsApp:</strong> <?= e($ord['no_wa']); ?></div>
                                                            <div><strong>Alamat:</strong> <?= nl2br(e($ord['alamat'])); ?></div>
                                                        </div>

                                                        <h6 class="fw-bold small mb-2">Produk Dipesan</h6>
                                                        <ul class="list-group list-group-flush small border rounded mb-3">
                                                            <?php foreach ($item_list as $it): ?>
                                                                <li class="list-group-item d-flex justify-content-between">
                                                                    <span><?= e($it['nama_produk']); ?> (x<?= (int)$it['qty']; ?>)</span>
                                                                    <strong><?= format_rupiah((int)$it['qty'] * (int)$it['harga_satuan']); ?></strong>
                                                                </li>
                                                            <?php endforeach; ?>
                                                            <li class="list-group-item bg-light d-flex justify-content-between fw-bold">
                                                                <span>Total Pembayaran</span>
                                                                <span class="text-primary"><?= format_rupiah($ord['total_bayar']); ?></span>
                                                            </li>
                                                        </ul>
                                                    </div>

                                                    <!-- Kolom Kanan: Bukti Transfer & Form Status/Resi -->
                                                    <div class="col-md-5">
                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold small">Bukti Pembayaran</label>
                                                            <?php
                                                            $path_bukti = '../assets/img/' . $ord['bukti_transfer'];
                                                            if (!empty($ord['bukti_transfer']) && file_exists($path_bukti)):
                                                            ?>
                                                                <a href="<?= e($path_bukti); ?>" target="_blank" title="Klik untuk perbesar">
                                                                    <img src="<?= e($path_bukti); ?>"
                                                                         alt="Bukti Transfer"
                                                                         class="img-fluid rounded border w-100 object-fit-cover"
                                                                         style="max-height: 190px;">
                                                                </a>
                                                                <div class="form-text">Klik gambar untuk melihat ukuran penuh.</div>
                                                            <?php else: ?>
                                                                <div class="alert alert-secondary small mb-0">Bukti transfer tidak ditemukan.</div>
                                                            <?php endif; ?>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label for="status_<?= $oid; ?>" class="form-label fw-bold small">Status Pesanan</label>
                                                            <select name="status" id="status_<?= $oid; ?>" class="form-select form-select-sm" required>
                                                                <?php foreach ($daftar_status as $st): ?>
                                                                    <option value="<?= e($st); ?>" <?= $ord['status'] === $st ? 'selected' : ''; ?>>
                                                                        <?= e($st); ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>

                                                        <div class="mb-2">
                                                            <label for="resi_<?= $oid; ?>" class="form-label fw-bold small">Nomor Resi Pengiriman</label>
                                                            <input type="text"
                                                                   name="no_resi"
                                                                   id="resi_<?= $oid; ?>"
                                                                   class="form-control form-control-sm"
                                                                   value="<?= e($ord['no_resi'] ?? ''); ?>"
                                                                   placeholder="Contoh: JNE-1234567890">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                                                <button type="submit" class="btn btn-dark btn-sm fw-semibold">
                                                    <i class="bi bi-check2-circle me-1"></i>Simpan Perubahan
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
