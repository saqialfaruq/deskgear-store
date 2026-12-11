</main>

<!-- Footer -->
<footer class="bg-dark text-light pt-4 pb-3 mt-5 border-top border-secondary">
    <div class="container">
        <div class="row gy-3">
            <div class="col-md-5">
                <h5 class="fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-keyboard text-info"></i>
                    <span>DeskGear<span class="text-info">.id</span></span>
                </h5>
                <p class="text-secondary small mb-0">
                    Toko online aksesoris gadget &amp; perlengkapan desk setup pilihan untuk menunjang produktivitas dan kenyamanan kerja Anda.
                </p>
            </div>

            <div class="col-md-4">
                <h6 class="fw-semibold text-uppercase small text-info">Kategori Produk</h6>
                <ul class="list-unstyled small text-secondary mb-0">
                    <li><a href="<?= $base_path ?? ''; ?>index.php?kategori=Mousepad" class="text-decoration-none text-secondary">Mousepad</a></li>
                    <li><a href="<?= $base_path ?? ''; ?>index.php?kategori=Keycaps" class="text-decoration-none text-secondary">Keycaps</a></li>
                    <li><a href="<?= $base_path ?? ''; ?>index.php?kategori=Stand+Laptop" class="text-decoration-none text-secondary">Stand Laptop</a></li>
                    <li><a href="<?= $base_path ?? ''; ?>index.php?kategori=Audio+%26+Kabel" class="text-decoration-none text-secondary">Audio &amp; Kabel</a></li>
                </ul>
            </div>

            <div class="col-md-3">
                <h6 class="fw-semibold text-uppercase small text-info">Navigasi Cepat</h6>
                <ul class="list-unstyled small mb-0">
                    <li><a href="<?= $base_path ?? ''; ?>index.php" class="text-decoration-none text-secondary">Katalog Produk</a></li>
                    <li><a href="<?= $base_path ?? ''; ?>keranjang.php" class="text-decoration-none text-secondary">Keranjang Belanja</a></li>
                    <li><a href="<?= $base_path ?? ''; ?>lacak.php" class="text-decoration-none text-secondary">Lacak Pesanan</a></li>
                </ul>
            </div>
        </div>

        <hr class="border-secondary my-3">

        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center small text-secondary">
            <span>&copy; <?= date('Y'); ?> DeskGear Store. Project Pemrograman Web.</span>
            <span>Dibangun dengan PHP Native, MySQL &amp; Bootstrap 5</span>
        </div>
    </div>
</footer>

<!-- Bootstrap 5 JS Bundle (sudah termasuk Popper) via CDN -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
