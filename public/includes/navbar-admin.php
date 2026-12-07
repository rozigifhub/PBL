<?php
// Navbar halaman admin (urutan menu mengikuti desain UI/UX).
//
// Pemakaian di halaman admin:
//   $adminActive = "dashboard";   // dashboard | pesanan | kategori | produk | withdraw | laporan | log | akun
//   $adminNavRingkas = true;      // (opsional) hanya menu + ikon akun, tanpa ikon Cari & Pesanan
//   require __DIR__ . "/../includes/navbar-admin.php";
//
// Ubah teks / URL menu di array $adminLinks di bawah.
// Path memakai awalan "/" (absolut dari root web), sama seperti includes/navbar.php.
//
// LAYAR HP / TABLET (<= 900px): menu dan akun dipindah ke panel BURGER (<details>, sama seperti navbar.php milik mahasiswa,
// jadi tetap bisa dibuka/ditutup tanpa JS). Di bar tersisa: logo + (bila tidak ringkas) ikon Pesanan + ikon burger.
// Elemen yang hanya tampil di desktop diberi class navbar__lg-only, yang hanya tampil di HP/tablet diberi navbar__sm-only
// (CSS: bagian "MENU BURGER" di assets/css/admin-dashboard.css). assets/js/navbar.js menutup panel saat klik di luar / tekan Esc.
$adminActive     = $adminActive ?? "";
$adminNavRingkas = $adminNavRingkas ?? false;   // desain Kelola Pesanan hanya memakai ikon akun

$isSuperAdmin = (($_SESSION["role"] ?? "") === "Super Admin");

$adminLinks = [
    "dashboard" => ["DASHBOARD",       "/admin/dashboard.php"],
    "pesanan"   => ["PESANAN",  "/admin/pesanan.php"],
    "kategori"  => ["KATEGORI", "/admin/kategori.php"],
    "produk"    => ["PRODUK",   "/admin/merchandise.php"],
    "withdraw"  => ["WITHDRAW", "/admin/withdraw.php"],
    "laporan"   => ["LAPORAN",  "/admin/laporan.php"],
    "log"       => ["LOG",      "/admin/log.php"],
];
if ($isSuperAdmin) {
    $adminLinks["akun"] = ["ADMIN", "/admin/akun-admin.php"];
}
?>
<header class="navbar navbar--admin">
    <a class="navbar__brand" href="/admin/dashboard.php">
        <img src="/assets/img/logo-navbar.webp" alt="JTI Merch - Technology for a Brighter Future">
    </a>

    <nav class="navbar__menu" aria-label="Menu admin">
        <?php foreach ($adminLinks as $kunci => [$teks, $url]): ?>
            <a class="navbar__link" href="<?= htmlspecialchars($url) ?>"<?= $kunci === $adminActive ? ' aria-current="page"' : "" ?>><?= htmlspecialchars($teks) ?></a>
        <?php endforeach; ?>
    </nav>

    <div class="navbar__tools">
        <?php if (!$adminNavRingkas): ?>
        <!-- Cari: sama seperti navbar publik, masih placeholder (belum ada halaman pencarian). Di HP ikon ini tidak tampil. -->
        <a class="navbar__icon navbar__lg-only" href="#" aria-label="Cari"><img src="/assets/img/icon-search.png" alt=""></a>

        <!-- Keranjang pada desain diarahkan ke Kelola Pesanan: keranjang.php khusus mahasiswa
             (admin yang membukanya akan dilempar ke halaman login). Di HP ikon ini tetap di bar. -->
        <a class="navbar__icon" href="/admin/pesanan.php" aria-label="Pesanan"><img src="/assets/img/icon-cart.png" alt=""></a>
        <?php endif; ?>

        <!-- Akun (desktop): menu kecil berisi nama admin + Logout (tanpa JS pun tetap bisa dibuka/ditutup).
             Di HP menu ini pindah ke panel burger di bawah. -->
        <details class="navbar__account navbar__lg-only">
            <summary class="navbar__icon" aria-label="Akun admin">
                <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="24" cy="24" r="21"/>
                    <circle cx="24" cy="19" r="6.5"/>
                    <path d="M11.5 38c1.8-6.2 6.7-9.5 12.5-9.5S34.7 31.8 36.5 38"/>
                </svg>
            </summary>
            <div class="navbar__pop">
                <p class="navbar__who">Masuk sebagai <b><?= htmlspecialchars((string)($_SESSION["username"] ?? "")) ?></b><?= $isSuperAdmin ? " <small>(Super Admin)</small>" : "" ?></p>
                <a class="navbar__logout" href="/logout.php">Logout</a>
            </div>
        </details>
    </div>

    <!-- HP / tablet (<= 900px): burger + panel menu. Disembunyikan di desktop lewat CSS. -->
    <details class="navbar__burger navbar__sm-only">
        <summary aria-label="Menu">
            <span class="navbar__bars" aria-hidden="true"><span></span><span></span><span></span></span>
        </summary>
        <div class="navbar__panel">
            <nav class="navbar__plist" aria-label="Menu admin">
                <?php foreach ($adminLinks as $kunci => [$teks, $url]): ?>
                    <a class="navbar__plink" href="<?= htmlspecialchars($url) ?>"<?= $kunci === $adminActive ? ' aria-current="page"' : "" ?>><?= htmlspecialchars($teks) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="navbar__pacct">
                <p class="navbar__pwho">Masuk sebagai <b><?= htmlspecialchars((string)($_SESSION["username"] ?? "")) ?></b><?= $isSuperAdmin ? " <small>(Super Admin)</small>" : "" ?></p>
                <a class="navbar__pbtn navbar__pbtn--out" href="/logout.php">Logout</a>
            </div>
        </div>
    </details>
</header>
<script src="/assets/js/navbar.js?v=<?= @filemtime(__DIR__ . "/../assets/js/navbar.js") ?>" defer></script>
