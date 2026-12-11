<?php
// FOOTER GLOBAL (tahap uji coba: baru dipasang di index.php dan mahasiswa/dashboard.php).
//
// Pemakaian di halaman: satu baris require, SESUDAH </main> dan SEBELUM </body>.
//   require __DIR__ . "/includes/footer.php";        // dari subfolder: __DIR__ . "/../includes/footer.php"
//
// Butuh CSS di <head> halaman pemanggil: assets/css/style.css, navbar-mahasiswa.css, LALU assets/css/footer.css.
//
// Kolom tengah memakai tautan yang SAMA dengan navbar.php (tidak ada tautan baru):
//   Beranda   -> /index.php
//   Produk    -> /mahasiswa/katalog.php
//   Keranjang -> /mahasiswa/keranjang.php   (hanya mahasiswa yang sudah login; rumusnya sama dengan $navMhs di navbar.php)
//
// Semua variabel di file ini berawalan "ftr" supaya tidak bertabrakan dengan variabel halaman / navbar.
$ftrLogin = !empty($_SESSION["id_akun"]);
$ftrRole  = (string)($_SESSION["role"] ?? "");
$ftrMhs   = $ftrLogin && $ftrRole === "Mahasiswa";

// $mhsActive di-set oleh halaman pemanggil sebelum navbar (beranda | dashboard | produk | pesanan | keranjang).
$ftrAktif = $mhsActive ?? "";

$ftrLinks = [
    "beranda" => ["Beranda", "/index.php"],
    "produk"  => ["Produk",  "/mahasiswa/katalog.php"],
];
if ($ftrMhs) {
    $ftrLinks["keranjang"] = ["Keranjang", "/mahasiswa/keranjang.php"];
}
?>
<footer class="site-footer">
    <div class="site-footer__inner">

        <div class="site-footer__brand">
            <img class="site-footer__logo" src="/assets/img/logo-navbar.webp" alt="JTI Merch" width="512" height="119" loading="lazy">
            <p class="site-footer__tagline">Technology for a Brighter Future</p>
        </div>

        <nav class="site-footer__nav" aria-label="Tautan footer">
            <ul class="site-footer__links">
                <?php foreach ($ftrLinks as $ftrKunci => [$ftrTeks, $ftrUrl]): ?>
                    <li><a class="site-footer__link" href="<?= htmlspecialchars($ftrUrl) ?>"<?= $ftrKunci === $ftrAktif ? ' aria-current="page"' : "" ?>><?= htmlspecialchars($ftrTeks) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <!-- TODO: ganti [isi nanti] dengan info pengambilan barang dan kontak resmi dari pihak jurusan. -->
        <div class="site-footer__contact">
            <h2 class="site-footer__title">Hubungi Kami</h2>
            <p class="site-footer__text">Info pengambilan barang: [isi nanti]</p>
            <p class="site-footer__text">Kontak: [isi nanti]</p>
        </div>

    </div>

    <div class="site-footer__bottom">
        <p class="site-footer__copy">&copy; 2026 JTI Merch - Jurusan Teknologi Informasi</p>
    </div>
</footer>
