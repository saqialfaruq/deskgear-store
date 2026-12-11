<?php
require_once '../config/koneksi.php';

// Proses Logout jika ada parameter ?logout=1
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_nama']);
    session_regenerate_id(true);
    header('Location: login.php?status=logout');
    exit;
}

// Jika admin sudah login, langsung arahkan ke Dashboard Admin
if (!empty($_SESSION['admin_logged_in'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$email = '';

// Proses Form Login Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } else {
        // Ambil data user dengan role 'admin' menggunakan Prepared Statement
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, nama, email, password, role FROM users WHERE email = ? AND role = 'admin' LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $admin  = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        $login_valid = false;

        if ($admin) {
            // 1. Cek dengan password_verify() (standar bcrypt PHP)
            if (password_verify($password, $admin['password'])) {
                $login_valid = true;
            }
            // 2. Fallback untuk data seed awal SHA-256 dari db_deskgear.sql, lalu upgrade otomatis ke bcrypt
            elseif (strlen($admin['password']) === 64 && hash_equals($admin['password'], hash('sha256', $password))) {
                $login_valid = true;
                $hash_baru   = password_hash($password, PASSWORD_DEFAULT);

                $stmt_upgrade = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt_upgrade, "si", $hash_baru, $admin['id']);
                mysqli_stmt_execute($stmt_upgrade);
                mysqli_stmt_close($stmt_upgrade);
            }
        }

        if ($login_valid) {
            // Regenerasi ID session untuk mencegah serangan Session Fixation
            session_regenerate_id(true);

            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_id']        = (int)$admin['id'];
            $_SESSION['admin_nama']      = $admin['nama'];

            header('Location: index.php');
            exit;
        } else {
            $error = 'Email atau password admin tidak sesuai.';
        }
    }
}

$base_path  = '../';
$page_title = 'Login Admin';
include '../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-light text-center py-3">
                    <h1 class="h5 fw-bold mb-0">
                        <i class="bi bi-shield-lock me-2 text-info"></i>Login Admin DeskGear
                    </h1>
                </div>

                <div class="card-body p-4">
                    <?php if (isset($_GET['status']) && $_GET['status'] === 'logout'): ?>
                        <div class="alert alert-info small py-2">Anda berhasil keluar dari panel admin.</div>
                    <?php endif; ?>

                    <?php if (isset($_GET['status']) && $_GET['status'] === 'harus_login'): ?>
                        <div class="alert alert-warning small py-2">Silakan login terlebih dahulu untuk mengakses halaman admin.</div>
                    <?php endif; ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger small py-2"><?= e($error); ?></div>
                    <?php endif; ?>

                    <form action="login.php" method="POST">
                        <div class="mb-3">
                            <label for="email" class="form-label fw-semibold">Email Admin</label>
                            <input type="email"
                                   class="form-control"
                                   id="email"
                                   name="email"
                                   value="<?= e($email); ?>"
                                   placeholder="admin@deskgear.id"
                                   required
                                   autofocus>
                        </div>

                        <div class="mb-4">
                            <label for="password" class="form-label fw-semibold">Password</label>
                            <input type="password"
                                   class="form-control"
                                   id="password"
                                   name="password"
                                   placeholder="Masukkan password"
                                   required>
                        </div>

                        <button type="submit" class="btn btn-dark w-100 fw-semibold">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Masuk ke Dashboard
                        </button>
                    </form>

                    <hr class="my-4">

                    <div class="bg-light rounded p-2 small text-muted text-center">
                        <strong>Akun Demo:</strong><br>
                        Email: <code>admin@deskgear.id</code> | Pass: <code>admin123</code>
                    </div>
                </div>
            </div>

            <div class="text-center mt-3">
                <a href="../index.php" class="text-decoration-none small text-muted">
                    <i class="bi bi-arrow-left me-1"></i>Kembali ke Toko
                </a>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
