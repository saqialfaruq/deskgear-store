<?php
require_once 'config/koneksi.php';

$page_title   = 'Lacak Pesanan';
$kode_invoice = isset($_GET['invoice']) ? strtoupper(trim($_GET['invoice'])) : '';
$pesanan      = null;
$item_pesanan = [];
$dicari       = ($kode_invoice !== '');

if ($dicari) {
    // 1. Cari data pesanan berdasarkan kode_invoice menggunakan Prepared Statement
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, kode_invoice, nama_penerima, no_wa, alamat, total_bayar, status, no_resi, tanggal
         FROM orders
         WHERE kode_invoice = ?
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, "s", $kode_invoice);
    mysqli_stmt_execute($stmt);
    $result  = mysqli_stmt_get_result($stmt);
    $pesanan = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    // 2. Jika pesanan ditemukan, ambil daftar produknya lewat JOIN order_items & products
    if ($pesanan) {
        $stmt_items = mysqli_prepare(
            $conn,
            "SELECT oi.qty, oi.harga_satuan, p.nama_produk, p.kategori
             FROM order_items oi
             JOIN products p ON oi.product_id = p.id
             WHERE oi.order_id = ?"
        );
        $order_id = (int)$pesanan['id'];
        mysqli_stmt_bind_param($stmt_items, "i", $order_id);
        mysqli_stmt_execute($stmt_items);
        $res_items    = mysqli_stmt_get_result($stmt_items);
        $item_pesanan = mysqli_fetch_all($res_items, MYSQLI_ASSOC);
        mysqli_stmt_close($stmt_items);
    }
}

// Pemetaan warna badge & persentase progress bar berdasarkan status pesanan
$badge_status = [
    'Menunggu Verifikasi' => 'bg-warning text-dark',
    'Diproses'            => 'bg-info text-dark',
    'Dikirim'             => 'bg-primary',
    'Selesai'             => 'bg-success',
    'Dibatalkan'          => 'bg-danger',
];

$progress_status = [
    'Menunggu Verifikasi' => 25,
    'Diproses'            => 50,
    'Dikirim'             => 75,
    'Selesai'             => 100,
    'Dibatalkan'          => 100,
];

include 'includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="text-center mb-4">
                <h1 class="h3 fw-bold mb-1"><i class="bi bi-truck me-2 text-info"></i>Lacak Status Pesanan</h1>
                <p class="text-muted small mb-0">Masukkan kode invoice untuk memantau status verifikasi, pengiriman, dan nomor resi.</p>
            </div>

            <!-- Form Pencarian Invoice -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <form action="lacak.php" method="GET" class="row g-2">
                        <div class="col-sm-9">
                            <input type="text"
                                   name="invoice"
                                   class="form-control form-control-lg"
                                   placeholder="Contoh: INV-20261209-A1B23"
                                   value="<?= e($kode_invoice); ?>"
                                   required>
                        </div>
                        <div class="col-sm-3 d-grid">
                            <button type="submit" class="btn btn-dark btn-lg">
                                <i class="bi bi-search me-1"></i>Lacak
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Hasil Pencarian -->
            <?php if ($dicari && !$pesanan): ?>
                <div class="alert alert-warning border-0 shadow-sm text-center py-4">
                    <i class="bi bi-exclamation-triangle fs-3 d-block mb-2"></i>
                    <strong>Pesanan tidak ditemukan.</strong><br>
                    <span class="small">Kode invoice <code><?= e($kode_invoice); ?></code> tidak terdaftar. Periksa kembali huruf dan angkanya.</span>
                </div>
            <?php elseif ($pesanan): ?>
                <?php
                $status      = $pesanan['status'];
                $kelas_badge = $badge_status[$status] ?? 'bg-secondary';
                $persen      = $progress_status[$status] ?? 25;
                $dibatalkan  = ($status === 'Dibatalkan');
                ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-dark text-light d-flex flex-wrap justify-content-between align-items-center py-3">
                        <div>
                            <span class="small text-secondary d-block">Kode Invoice</span>
                            <span class="fw-bold text-info fs-5"><?= e($pesanan['kode_invoice']); ?></span>
                        </div>
                        <span class="badge <?= $kelas_badge; ?> fs-6 px-3 py-2"><?= e($status); ?></span>
                    </div>

                    <div class="card-body p-4">
                        <!-- Progress Bar Tahapan Pesanan -->
                        <div class="mb-4">
                            <div class="progress mb-2" style="height: 10px;">
                                <div class="progress-bar <?= $dibatalkan ? 'bg-danger' : 'bg-info'; ?>"
                                     role="progressbar"
                                     style="width: <?= $persen; ?>%;"
                                     aria-valuenow="<?= $persen; ?>"
                                     aria-valuemin="0"
                                     aria-valuemax="100"></div>
                            </div>
                            <?php if (!$dibatalkan): ?>
                                <div class="d-flex justify-content-between small text-muted">
                                    <span class="<?= $persen >= 25 ? 'fw-bold text-dark' : ''; ?>">1. Verifikasi</span>
                                    <span class="<?= $persen >= 50 ? 'fw-bold text-dark' : ''; ?>">2. Diproses</span>
                                    <span class="<?= $persen >= 75 ? 'fw-bold text-dark' : ''; ?>">3. Dikirim</span>
                                    <span class="<?= $persen >= 100 ? 'fw-bold text-success' : ''; ?>">4. Selesai</span>
                                </div>
                            <?php else: ?>
                                <div class="small text-danger fw-semibold">Pesanan ini telah dibatalkan oleh admin.</div>
                            <?php endif; ?>
                        </div>

                        <!-- Info Penerima & Resi -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded h-100">
                                    <div class="small text-muted fw-semibold text-uppercase mb-2">Informasi Pengiriman</div>
                                    <div class="fw-bold"><?= e($pesanan['nama_penerima']); ?></div>
                                    <div class="small text-muted mb-1"><i class="bi bi-whatsapp me-1"></i><?= e($pesanan['no_wa']); ?></div>
                                    <div class="small"><?= nl2br(e($pesanan['alamat'])); ?></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded h-100">
                                    <div class="small text-muted fw-semibold text-uppercase mb-2">Detail Transaksi &amp; Resi</div>
                                    <div class="small mb-1">
                                        <span class="text-muted">Tanggal Order:</span><br>
                                        <strong><?= date('d M Y, H:i', strtotime($pesanan['tanggal'])); ?> WIB</strong>
                                    </div>
                                    <div class="small mt-2">
                                        <span class="text-muted">Nomor Resi Pengiriman:</span><br>
                                        <?php if (!empty($pesanan['no_resi'])): ?>
                                            <span class="badge bg-dark fs-6 mt-1 user-select-all"><?= e($pesanan['no_resi']); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">Belum tersedia (menunggu dikirim)</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Rincian Barang yang Dibeli -->
                        <h6 class="fw-bold mb-2">Rincian Produk</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Produk</th>
                                        <th class="text-center">Qty</th>
                                        <th class="text-end">Harga Satuan</th>
                                        <th class="text-end">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($item_pesanan as $item): ?>
                                        <?php $subtotal = (int)$item['qty'] * (int)$item['harga_satuan']; ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold small"><?= e($item['nama_produk']); ?></div>
                                                <small class="text-muted"><?= e($item['kategori']); ?></small>
                                            </td>
                                            <td class="text-center"><?= (int)$item['qty']; ?></td>
                                            <td class="text-end text-nowrap"><?= format_rupiah($item['harga_satuan']); ?></td>
                                            <td class="text-end fw-semibold text-nowrap"><?= format_rupiah($subtotal); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-light">
                                        <th colspan="3" class="text-end">Total Bayar</th>
                                        <th class="text-end text-primary"><?= format_rupiah($pesanan['total_bayar']); ?></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
