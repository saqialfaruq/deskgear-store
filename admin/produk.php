<?php
require_once '../config/koneksi.php';

// Proteksi Halaman: wajib login sebagai admin
if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login.php?status=harus_login');
    exit;
}

$daftar_kategori = ['Mousepad', 'Keycaps', 'Stand Laptop', 'Audio & Kabel'];

/**
 * Helper lokal: Flash message untuk notifikasi hasil aksi CRUD
 */
function set_flash_admin($pesan, $tipe = 'success') {
    $_SESSION['flash_admin_pesan'] = $pesan;
    $_SESSION['flash_admin_tipe']  = $tipe;
}

/**
 * Helper lokal: Validasi dan simpan file gambar produk ke folder assets/img/
 */
function proses_upload_gambar($file, $gambar_lama = '') {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => $gambar_lama];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Terjadi kesalahan saat mengunggah gambar.'];
    }

    $ext              = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $ekstensi_izinkan = ['jpg', 'jpeg', 'png', 'webp'];
    $maks_ukuran      = 2 * 1024 * 1024; // 2 MB

    if (!in_array($ext, $ekstensi_izinkan, true)) {
        return ['ok' => false, 'error' => 'Format gambar harus JPG, JPEG, PNG, atau WEBP.'];
    }
    if ($file['size'] > $maks_ukuran) {
        return ['ok' => false, 'error' => 'Ukuran gambar maksimal 2 MB.'];
    }
    if (@getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'File yang diunggah bukan gambar valid.'];
    }

    $folder_tujuan = dirname(__DIR__) . '/assets/img/';
    if (!is_dir($folder_tujuan)) {
        mkdir($folder_tujuan, 0755, true);
    }

    $nama_baru   = 'prod_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    $path_simpan = $folder_tujuan . $nama_baru;

    if (!move_uploaded_file($file['tmp_name'], $path_simpan)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file gambar ke server.'];
    }

    // Hapus file gambar produk lama jika diganti gambar baru
    if ($gambar_lama !== '' && strpos($gambar_lama, 'prod_') === 0) {
        $path_lama = $folder_tujuan . $gambar_lama;
        if (file_exists($path_lama)) {
            @unlink($path_lama);
        }
    }

    return ['ok' => true, 'filename' => $nama_baru];
}

// =========================================================================
// 1. PROSES TAMBAH / EDIT PRODUK (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi        = $_POST['aksi'] ?? '';
    $id          = (int)($_POST['id'] ?? 0);
    $kategori    = trim($_POST['kategori'] ?? '');
    $nama_produk = trim($_POST['nama_produk'] ?? '');
    $harga       = (int)($_POST['harga'] ?? 0);
    $stok        = (int)($_POST['stok'] ?? 0);
    $deskripsi   = trim($_POST['deskripsi'] ?? '');

    // Validasi input dasar
    if (!in_array($kategori, $daftar_kategori, true)) {
        set_flash_admin('Kategori produk tidak valid.', 'danger');
        header('Location: produk.php');
        exit;
    }
    if ($nama_produk === '' || $harga < 0 || $stok < 0) {
        set_flash_admin('Nama produk wajib diisi, harga dan stok tidak boleh negatif.', 'danger');
        header('Location: produk.php' . ($aksi === 'edit' ? '?edit=' . $id : ''));
        exit;
    }

    if ($aksi === 'tambah') {
        $upload = proses_upload_gambar($_FILES['gambar'] ?? null);
        if (!$upload['ok']) {
            set_flash_admin($upload['error'], 'danger');
            header('Location: produk.php');
            exit;
        }

        $gambar = $upload['filename'];
        $stmt   = mysqli_prepare(
            $conn,
            "INSERT INTO products (kategori, nama_produk, harga, stok, deskripsi, gambar) VALUES (?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "ssiiss", $kategori, $nama_produk, $harga, $stok, $deskripsi, $gambar);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        set_flash_admin('Produk "' . $nama_produk . '" berhasil ditambahkan.', 'success');
        header('Location: produk.php');
        exit;
    }

    if ($aksi === 'edit' && $id > 0) {
        // Ambil nama gambar lama dari database
        $stmt_lama = mysqli_prepare($conn, "SELECT gambar FROM products WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_lama, "i", $id);
        mysqli_stmt_execute($stmt_lama);
        $res_lama = mysqli_stmt_get_result($stmt_lama);
        $row_lama = mysqli_fetch_assoc($res_lama);
        mysqli_stmt_close($stmt_lama);

        if (!$row_lama) {
            set_flash_admin('Produk yang akan diedit tidak ditemukan.', 'danger');
            header('Location: produk.php');
            exit;
        }

        $upload = proses_upload_gambar($_FILES['gambar'] ?? null, $row_lama['gambar'] ?? '');
        if (!$upload['ok']) {
            set_flash_admin($upload['error'], 'danger');
            header('Location: produk.php?edit=' . $id);
            exit;
        }

        $gambar = $upload['filename'];
        $stmt   = mysqli_prepare(
            $conn,
            "UPDATE products SET kategori = ?, nama_produk = ?, harga = ?, stok = ?, deskripsi = ?, gambar = ? WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssiissi", $kategori, $nama_produk, $harga, $stok, $deskripsi, $gambar, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        set_flash_admin('Produk "' . $nama_produk . '" berhasil diperbarui.', 'success');
        header('Location: produk.php');
        exit;
    }
}

// =========================================================================
// 2. PROSES HAPUS PRODUK (GET ?hapus=ID)
// =========================================================================
if (isset($_GET['hapus'])) {
    $hapus_id = (int)$_GET['hapus'];

    $stmt_cek = mysqli_prepare($conn, "SELECT nama_produk, gambar FROM products WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_cek, "i", $hapus_id);
    mysqli_stmt_execute($stmt_cek);
    $res_cek  = mysqli_stmt_get_result($stmt_cek);
    $prod_del = mysqli_fetch_assoc($res_cek);
    mysqli_stmt_close($stmt_cek);

    if ($prod_del) {
        try {
            $stmt_del = mysqli_prepare($conn, "DELETE FROM products WHERE id = ?");
            mysqli_stmt_bind_param($stmt_del, "i", $hapus_id);
            $berhasil = mysqli_stmt_execute($stmt_del);
            mysqli_stmt_close($stmt_del);

            if ($berhasil) {
                // Hapus file gambar fisik jika ada
                if (!empty($prod_del['gambar'])) {
                    $path_file = dirname(__DIR__) . '/assets/img/' . $prod_del['gambar'];
                    if (file_exists($path_file)) {
                        @unlink($path_file);
                    }
                }
                set_flash_admin('Produk "' . $prod_del['nama_produk'] . '" berhasil dihapus.', 'info');
            } else {
                set_flash_admin('Produk gagal dihapus karena sudah memiliki riwayat pesanan.', 'warning');
            }
        } catch (Throwable $e) {
            // Tangkap error Foreign Key Constraint (PHP 8.1+ melempar mysqli_sql_exception)
            set_flash_admin('Produk tidak dapat dihapus karena sudah tercatat pada riwayat pesanan pelanggan.', 'warning');
        }
    }

    header('Location: produk.php');
    exit;
}

// =========================================================================
// 3. AMBIL DATA UNTUK FORM EDIT (JIKA ?edit=ID) & DAFTAR SEMUA PRODUK
// =========================================================================
$mode_edit   = false;
$produk_edit = [
    'id'          => 0,
    'kategori'    => 'Mousepad',
    'nama_produk' => '',
    'harga'       => '',
    'stok'        => '',
    'deskripsi'   => '',
    'gambar'      => '',
];

if (isset($_GET['edit'])) {
    $edit_id   = (int)$_GET['edit'];
    $stmt_edit = mysqli_prepare($conn, "SELECT * FROM products WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_edit, "i", $edit_id);
    mysqli_stmt_execute($stmt_edit);
    $res_edit = mysqli_stmt_get_result($stmt_edit);
    $data     = mysqli_fetch_assoc($res_edit);
    mysqli_stmt_close($stmt_edit);

    if ($data) {
        $mode_edit   = true;
        $produk_edit = $data;
    }
}

$res_all     = mysqli_query($conn, "SELECT * FROM products ORDER BY id DESC");
$daftar_prod = mysqli_fetch_all($res_all, MYSQLI_ASSOC);

$base_path  = '../';
$page_title = 'Kelola Produk (Admin)';
include '../includes/header.php';
?>

<div class="container py-4">
    <!-- Bar Navigasi Panel Admin -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 pb-3 border-bottom">
        <div>
            <h1 class="h3 fw-bold mb-0"><i class="bi bi-box-seam me-2 text-info"></i>Kelola Produk</h1>
            <small class="text-muted">Halo, <strong><?= e($_SESSION['admin_nama'] ?? 'Admin'); ?></strong></small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-receipt me-1"></i>Verifikasi Pesanan
            </a>
            <a href="produk.php" class="btn btn-dark btn-sm">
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

    <div class="row g-4">
        <!-- Kolom Kiri: Form Tambah / Edit Produk -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-light fw-semibold py-3">
                    <i class="bi <?= $mode_edit ? 'bi-pencil-square' : 'bi-plus-circle'; ?> me-2 text-info"></i>
                    <?= $mode_edit ? 'Edit Produk #' . (int)$produk_edit['id'] : 'Tambah Produk Baru'; ?>
                </div>
                <div class="card-body">
                    <form action="produk.php" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="aksi" value="<?= $mode_edit ? 'edit' : 'tambah'; ?>">
                        <?php if ($mode_edit): ?>
                            <input type="hidden" name="id" value="<?= (int)$produk_edit['id']; ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="kategori" class="form-label fw-semibold">Kategori</label>
                            <select name="kategori" id="kategori" class="form-select" required>
                                <?php foreach ($daftar_kategori as $kat): ?>
                                    <option value="<?= e($kat); ?>" <?= $produk_edit['kategori'] === $kat ? 'selected' : ''; ?>>
                                        <?= e($kat); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="nama_produk" class="form-label fw-semibold">Nama Produk</label>
                            <input type="text"
                                   class="form-control"
                                   id="nama_produk"
                                   name="nama_produk"
                                   value="<?= e($produk_edit['nama_produk']); ?>"
                                   placeholder="Contoh: Deskmat Wool Felt 80x30"
                                   required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label for="harga" class="form-label fw-semibold">Harga (Rp)</label>
                                <input type="number"
                                       class="form-control"
                                       id="harga"
                                       name="harga"
                                       min="0"
                                       value="<?= e($produk_edit['harga']); ?>"
                                       required>
                            </div>
                            <div class="col-5">
                                <label for="stok" class="form-label fw-semibold">Stok</label>
                                <input type="number"
                                       class="form-control"
                                       id="stok"
                                       name="stok"
                                       min="0"
                                       value="<?= e($produk_edit['stok']); ?>"
                                       required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="deskripsi" class="form-label fw-semibold">Deskripsi</label>
                            <textarea class="form-control"
                                      id="deskripsi"
                                      name="deskripsi"
                                      rows="3"
                                      placeholder="Spesifikasi singkat produk..."><?= e($produk_edit['deskripsi']); ?></textarea>
                        </div>

                        <div class="mb-4">
                            <label for="gambar" class="form-label fw-semibold">Foto Produk (Opsional)</label>
                            <?php if ($mode_edit && !empty($produk_edit['gambar']) && file_exists('../assets/img/' . $produk_edit['gambar'])): ?>
                                <div class="mb-2">
                                    <img src="../assets/img/<?= e($produk_edit['gambar']); ?>"
                                         alt="Preview"
                                         class="rounded border object-fit-cover"
                                         style="width: 80px; height: 80px;">
                                    <div class="form-text">Kosongkan jika tidak ingin mengganti foto.</div>
                                </div>
                            <?php endif; ?>
                            <input type="file"
                                   class="form-control"
                                   id="gambar"
                                   name="gambar"
                                   accept=".jpg,.jpeg,.png,.webp">
                            <div class="form-text">Format JPG/PNG/WEBP, maks. 2 MB.</div>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-dark fw-semibold">
                                <i class="bi bi-save me-1"></i><?= $mode_edit ? 'Simpan Perubahan' : 'Tambah Produk'; ?>
                            </button>
                            <?php if ($mode_edit): ?>
                                <a href="produk.php" class="btn btn-outline-secondary btn-sm">Batal Edit</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Tabel Daftar Produk -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                    <span class="fw-bold">Daftar Produk (<?= count($daftar_prod); ?>)</span>
                    <a href="../index.php" target="_blank" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Lihat Toko
                    </a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Produk</th>
                                <th>Kategori</th>
                                <th class="text-end">Harga</th>
                                <th class="text-center">Stok</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftar_prod)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Belum ada produk.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($daftar_prod as $p): ?>
                                    <?php
                                    $path_img = '../assets/img/' . $p['gambar'];
                                    $ada_img  = !empty($p['gambar']) && file_exists($path_img);
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if ($ada_img): ?>
                                                    <img src="<?= e($path_img); ?>"
                                                         alt="<?= e($p['nama_produk']); ?>"
                                                         class="rounded object-fit-cover flex-shrink-0"
                                                         style="width: 44px; height: 44px;">
                                                <?php else: ?>
                                                    <div class="bg-secondary bg-opacity-10 rounded d-flex justify-content-center align-items-center text-secondary flex-shrink-0"
                                                         style="width: 44px; height: 44px;">
                                                        <i class="bi bi-image"></i>
                                                    </div>
                                                <?php endif; ?>
                                                <div class="fw-semibold small"><?= e($p['nama_produk']); ?></div>
                                            </div>
                                        </td>
                                        <td><span class="badge bg-info bg-opacity-25 text-dark"><?= e($p['kategori']); ?></span></td>
                                        <td class="text-end text-nowrap small"><?= format_rupiah($p['harga']); ?></td>
                                        <td class="text-center">
                                            <span class="badge <?= (int)$p['stok'] > 0 ? 'bg-secondary' : 'bg-danger'; ?>">
                                                <?= (int)$p['stok']; ?>
                                            </span>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <a href="produk.php?edit=<?= (int)$p['id']; ?>" class="btn btn-outline-primary btn-sm" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <a href="produk.php?hapus=<?= (int)$p['id']; ?>"
                                               class="btn btn-outline-danger btn-sm"
                                               title="Hapus"
                                               onclick="return confirm('Yakin ingin menghapus produk ini?');">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
