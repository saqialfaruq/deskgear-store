<?php
require_once 'config/koneksi.php';

// Cek apakah user baru saja menyelesaikan checkout (tampilkan halaman sukses)
if (isset($_GET['sukses']) && !empty($_SESSION['checkout_sukses'])) {
    $data_sukses = $_SESSION['checkout_sukses'];
    unset($_SESSION['checkout_sukses']); // Hapus agar hanya tampil sekali

    $page_title = 'Pesanan Berhasil';
    include 'includes/header.php';
    ?>
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-7 col-lg-6">
                <div class="card border-0 shadow-sm text-center p-4">
                    <div class="card-body">
                        <div class="text-success mb-3">
                            <i class="bi bi-check-circle-fill display-3"></i>
                        </div>
                        <h2 class="h4 fw-bold mb-2">Pesanan Berhasil Dibuat!</h2>
                        <p class="text-muted small mb-4">
                            Terima kasih, <strong><?= e($data_sukses['nama_penerima']); ?></strong>. Bukti transfer kamu sudah kami terima dan sedang menunggu verifikasi admin.
                        </p>

                        <div class="bg-light rounded p-3 mb-4 border">
                            <div class="small text-muted mb-1">Kode Invoice Kamu (Simpan untuk melacak pesanan):</div>
                            <div class="fs-4 fw-bold text-primary user-select-all"><?= e($data_sukses['kode_invoice']); ?></div>
                            <hr class="my-2">
                            <div class="small text-muted">Total Pembayaran: <strong><?= format_rupiah($data_sukses['total_bayar']); ?></strong></div>
                        </div>

                        <div class="d-grid gap-2 d-sm-flex justify-content-sm-center">
                            <a href="lacak.php?invoice=<?= urlencode($data_sukses['kode_invoice']); ?>" class="btn btn-dark">
                                <i class="bi bi-truck me-1"></i>Lacak Status Pesanan
                            </a>
                            <a href="index.php" class="btn btn-outline-secondary">
                                <i class="bi bi-grid me-1"></i>Kembali ke Katalog
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
    include 'includes/footer.php';
    exit;
}

// Jika keranjang kosong, arahkan kembali ke halaman keranjang
if (empty($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
    $_SESSION['flash_pesan'] = 'Keranjang masih kosong. Silakan pilih produk terlebih dahulu.';
    $_SESSION['flash_tipe']  = 'warning';
    header('Location: keranjang.php');
    exit;
}

// Ambil detail produk di keranjang dari database untuk perhitungan total yang valid
$ids          = array_keys($_SESSION['keranjang']);
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$types        = str_repeat('i', count($ids));

$sql  = "SELECT id, nama_produk, harga, stok FROM products WHERE id IN ($placeholders)";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$ids);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$items_checkout = [];
$total_bayar    = 0;

while ($row = mysqli_fetch_assoc($result)) {
    $pid = (int)$row['id'];
    $qty = (int)($_SESSION['keranjang'][$pid] ?? 0);
    if ($qty <= 0 || (int)$row['stok'] <= 0) {
        continue;
    }
    $subtotal     = (int)$row['harga'] * $qty;
    $total_bayar += $subtotal;

    $row['qty']      = $qty;
    $row['subtotal'] = $subtotal;
    $items_checkout[] = $row;
}
mysqli_stmt_close($stmt);

if (empty($items_checkout)) {
    $_SESSION['keranjang'] = [];
    header('Location: keranjang.php');
    exit;
}

$errors        = [];
$nama_penerima = '';
$no_wa         = '';
$alamat        = '';

// =========================================================================
// PROSES FORM CHECKOUT (SAAT TOMBOL KONFIRMASI PESANAN DIKLIK)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_penerima = trim($_POST['nama_penerima'] ?? '');
    $no_wa         = trim($_POST['no_wa'] ?? '');
    $alamat        = trim($_POST['alamat'] ?? '');

    // 1. Validasi input teks
    if ($nama_penerima === '') {
        $errors[] = 'Nama penerima wajib diisi.';
    }
    if ($no_wa === '' || !preg_match('/^[0-9+\-\s]{8,20}$/', $no_wa)) {
        $errors[] = 'Nomor WhatsApp tidak valid (minimal 8 digit angka).';
    }
    if ($alamat === '') {
        $errors[] = 'Alamat pengiriman lengkap wajib diisi.';
    }

    // 2. Validasi file upload bukti transfer
    $nama_file_bukti = '';
    $path_upload     = '';

    if (!isset($_FILES['bukti_transfer']) || $_FILES['bukti_transfer']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Bukti transfer wajib diunggah.';
    } else {
        $file_tmp  = $_FILES['bukti_transfer']['tmp_name'];
        $file_name = $_FILES['bukti_transfer']['name'];
        $file_size = $_FILES['bukti_transfer']['size'];
        $ext       = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        $ekstensi_izinkan = ['jpg', 'jpeg', 'png', 'webp'];
        $maks_ukuran      = 2 * 1024 * 1024; // 2 MB

        if (!in_array($ext, $ekstensi_izinkan, true)) {
            $errors[] = 'Format bukti transfer harus JPG, JPEG, PNG, atau WEBP.';
        } elseif ($file_size > $maks_ukuran) {
            $errors[] = 'Ukuran file bukti transfer maksimal 2 MB.';
        } elseif (@getimagesize($file_tmp) === false) {
            // Memastikan file benar-benar gambar asli, bukan file berbahaya yang diubah ekstensinya
            $errors[] = 'File yang diunggah bukan gambar yang valid.';
        } else {
            // Pastikan folder tujuan tersedia
            $folder_tujuan = __DIR__ . '/assets/img/';
            if (!is_dir($folder_tujuan)) {
                mkdir($folder_tujuan, 0755, true);
            }

            // Buat nama file unik agar tidak menimpa file lama
            $nama_file_bukti = 'bukti_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            $path_upload     = $folder_tujuan . $nama_file_bukti;
        }
    }

    // 3. Jika validasi lolos, pindahkan file & jalankan Transaksi Database
    if (empty($errors)) {
        if (!move_uploaded_file($_FILES['bukti_transfer']['tmp_name'], $path_upload)) {
            $errors[] = 'Gagal menyimpan file bukti transfer ke server.';
        } else {
            // Mulai transaksi MySQL: semua query sukses bersama, atau dibatalkan bersama (Rollback)
            mysqli_begin_transaction($conn);

            try {
                $total_server = 0;
                $item_valid   = [];

                // A. Kunci baris produk (FOR UPDATE) dan cek ulang stok serta harga terbaru
                $stmt_cek = mysqli_prepare($conn, "SELECT id, nama_produk, harga, stok FROM products WHERE id = ? FOR UPDATE");
                foreach ($items_checkout as $item) {
                    $pid = (int)$item['id'];
                    $qty = (int)$item['qty'];

                    mysqli_stmt_bind_param($stmt_cek, "i", $pid);
                    mysqli_stmt_execute($stmt_cek);
                    $res_cek = mysqli_stmt_get_result($stmt_cek);
                    $prod_db = mysqli_fetch_assoc($res_cek);

                    if (!$prod_db || (int)$prod_db['stok'] < $qty) {
                        $nama_prod = $prod_db['nama_produk'] ?? $item['nama_produk'];
                        throw new Exception("Stok produk \"$nama_prod\" tidak mencukupi.");
                    }

                    $harga_satuan  = (int)$prod_db['harga'];
                    $total_server += ($harga_satuan * $qty);
                    $item_valid[]  = [
                        'product_id'   => $pid,
                        'qty'          => $qty,
                        'harga_satuan' => $harga_satuan,
                    ];
                }
                mysqli_stmt_close($stmt_cek);

                // B. Buat kode invoice unik, contoh: INV-20261209-A1B2C
                $kode_invoice = 'INV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2))) . rand(0, 9);
                $status_awal  = 'Menunggu Verifikasi';

                // C. Simpan data pesanan utama ke tabel orders
                $stmt_order = mysqli_prepare(
                    $conn,
                    "INSERT INTO orders (kode_invoice, nama_penerima, no_wa, alamat, total_bayar, bukti_transfer, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param(
                    $stmt_order,
                    "ssssiss",
                    $kode_invoice,
                    $nama_penerima,
                    $no_wa,
                    $alamat,
                    $total_server,
                    $nama_file_bukti,
                    $status_awal
                );
                if (!mysqli_stmt_execute($stmt_order)) {
                    throw new Exception('Gagal menyimpan data pesanan.');
                }
                $order_id = mysqli_insert_id($conn);
                mysqli_stmt_close($stmt_order);

                // D. Simpan rincian ke order_items & kurangi stok produk di tabel products
                $stmt_item = mysqli_prepare(
                    $conn,
                    "INSERT INTO order_items (order_id, product_id, qty, harga_satuan) VALUES (?, ?, ?, ?)"
                );
                $stmt_stok = mysqli_prepare(
                    $conn,
                    "UPDATE products SET stok = stok - ? WHERE id = ? AND stok >= ?"
                );

                foreach ($item_valid as $iv) {
                    mysqli_stmt_bind_param($stmt_item, "iiii", $order_id, $iv['product_id'], $iv['qty'], $iv['harga_satuan']);
                    if (!mysqli_stmt_execute($stmt_item)) {
                        throw new Exception('Gagal menyimpan rincian item pesanan.');
                    }

                    mysqli_stmt_bind_param($stmt_stok, "iii", $iv['qty'], $iv['product_id'], $iv['qty']);
                    mysqli_stmt_execute($stmt_stok);
                    if (mysqli_stmt_affected_rows($stmt_stok) <= 0) {
                        throw new Exception('Gagal mengurangi stok produk.');
                    }
                }
                mysqli_stmt_close($stmt_item);
                mysqli_stmt_close($stmt_stok);

                // Semua berhasil -> Commit permanen ke database
                mysqli_commit($conn);

                // Kosongkan keranjang & simpan info invoice untuk ditampilkan di halaman sukses
                $_SESSION['keranjang'] = [];
                $_SESSION['checkout_sukses'] = [
                    'kode_invoice'  => $kode_invoice,
                    'nama_penerima' => $nama_penerima,
                    'total_bayar'   => $total_server,
                ];

                header('Location: checkout.php?sukses=1');
                exit;
            } catch (Exception $ex) {
                // Jika ada satu saja langkah gagal, batalkan semua perubahan DB & hapus file upload
                mysqli_rollback($conn);
                if (file_exists($path_upload)) {
                    @unlink($path_upload);
                }
                $errors[] = $ex->getMessage();
            }
        }
    }
}

$page_title = 'Checkout';
include 'includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1"><i class="bi bi-bag-check me-2 text-info"></i>Checkout Pesanan</h1>
            <p class="text-muted small mb-0">Lengkapi data pengiriman dan unggah bukti pembayaran Anda.</p>
        </div>
        <a href="keranjang.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Keranjang
        </a>
    </div>

    <!-- Tampilkan Error Validasi Jika Ada -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>Periksa kembali data Anda:</strong>
            <ul class="mb-0 mt-1">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Form Pengiriman & Pembayaran -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-person-lines-fill me-2 text-info"></i>Data Penerima &amp; Pembayaran
                </div>
                <div class="card-body">
                    <form action="checkout.php" method="POST" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="nama_penerima" class="form-label fw-semibold">Nama Lengkap Penerima</label>
                            <input type="text"
                                   class="form-control"
                                   id="nama_penerima"
                                   name="nama_penerima"
                                   value="<?= e($nama_penerima); ?>"
                                   placeholder="Contoh: Budi Santoso"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label for="no_wa" class="form-label fw-semibold">Nomor WhatsApp Aktif</label>
                            <input type="text"
                                   class="form-control"
                                   id="no_wa"
                                   name="no_wa"
                                   value="<?= e($no_wa); ?>"
                                   placeholder="Contoh: 081234567890"
                                   required>
                            <div class="form-text">Digunakan untuk konfirmasi pengiriman atau kendala pesanan.</div>
                        </div>

                        <div class="mb-3">
                            <label for="alamat" class="form-label fw-semibold">Alamat Pengiriman Lengkap</label>
                            <textarea class="form-control"
                                      id="alamat"
                                      name="alamat"
                                      rows="3"
                                      placeholder="Nama jalan, nomor rumah, RT/RW, kecamatan, kota, kode pos"
                                      required><?= e($alamat); ?></textarea>
                        </div>

                        <!-- Pilihan Metode Pembayaran (QRIS & Transfer Bank) -->
                        <div class="border rounded p-3 bg-light mb-3">
                            <div class="fw-bold mb-2"><i class="bi bi-wallet2 me-1 text-info"></i>Pilih Metode Pembayaran</div>

                            <ul class="nav nav-pills nav-fill mb-3" id="tabPembayaran" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active btn-sm fw-semibold" id="tab-qris-btn" data-bs-toggle="pill" data-bs-target="#tab-qris" type="button" role="tab">
                                        <i class="bi bi-qr-code-scan me-1"></i>QRIS (Instan)
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link btn-sm fw-semibold" id="tab-bank-btn" data-bs-toggle="pill" data-bs-target="#tab-bank" type="button" role="tab">
                                        <i class="bi bi-bank me-1"></i>Transfer Bank
                                    </button>
                                </li>
                            </ul>

                            <div class="tab-content">
                                <!-- Tab QRIS -->
                                <div class="tab-pane fade show active text-center" id="tab-qris" role="tabpanel">
                                    <p class="small text-muted mb-2">
                                        Scan kode QRIS di bawah ini dan masukkan nominal tepat sebesar
                                        <strong class="text-primary"><?= format_rupiah($total_bayar); ?></strong>:
                                    </p>
                                    <img src="assets/img/qris-deskgear.svg"
                                         alt="QRIS DeskGear Store"
                                         class="img-fluid rounded shadow-sm mb-2"
                                         style="max-width: 220px;">
                                    <div class="small text-muted">
                                        Mendukung GoPay, OVO, DANA, ShopeePay, BCA Mobile, Livin', BRImo, dll.
                                    </div>
                                </div>

                                <!-- Tab Transfer Bank -->
                                <div class="tab-pane fade" id="tab-bank" role="tabpanel">
                                    <div class="alert alert-info border-0 mb-0 small">
                                        Silakan transfer sebesar <strong><?= format_rupiah($total_bayar); ?></strong> ke rekening berikut:<br>
                                        &bull; <strong>BCA:</strong> 1234-5678-90 a.n. <strong>DeskGear Store</strong><br>
                                        &bull; <strong>Mandiri:</strong> 0987-6543-21 a.n. <strong>DeskGear Store</strong>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="bukti_transfer" class="form-label fw-semibold">Upload Bukti Pembayaran (QRIS / Transfer)</label>
                            <input type="file"
                                   class="form-control"
                                   id="bukti_transfer"
                                   name="bukti_transfer"
                                   accept=".jpg,.jpeg,.png,.webp"
                                   required>
                            <div class="form-text">Unggah screenshot bukti bayar QRIS atau struk transfer. Format: JPG, JPEG, PNG, WEBP (maks. 2 MB).</div>
                        </div>

                        <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold">
                            <i class="bi bi-lock-fill me-1"></i>Konfirmasi &amp; Buat Pesanan
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Ringkasan Item Pesanan -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-light fw-semibold py-3">
                    <i class="bi bi-bag me-2 text-info"></i>Ringkasan Pesanan
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush mb-3">
                        <?php foreach ($items_checkout as $item): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-start">
                                <div class="me-2">
                                    <div class="fw-semibold small"><?= e($item['nama_produk']); ?></div>
                                    <small class="text-muted"><?= (int)$item['qty']; ?> x <?= format_rupiah($item['harga']); ?></small>
                                </div>
                                <span class="fw-semibold small text-nowrap"><?= format_rupiah($item['subtotal']); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="fw-bold">Total Pembayaran</span>
                        <span class="fs-5 fw-bold text-primary"><?= format_rupiah($total_bayar); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
