<?php
// FOOTER GLOBAL — desain 4 kolom + baris bawah. Dipasang di index.php dan semua halaman mahasiswa (mahasiswa/*.php).
//
// Pemakaian di halaman: satu baris require, SESUDAH </main> dan SEBELUM </body>.
//   require __DIR__ . "/includes/footer.php";        // dari subfolder (mahasiswa/): __DIR__ . "/../includes/footer.php"
//
// Butuh CSS di <head> halaman pemanggil: assets/css/style.css, navbar-mahasiswa.css, LALU assets/css/footer.css.
// Butuh variabel $pdo (koneksi dari config/database.php) untuk daftar kategori; tanpa $pdo footer tetap tampil,
// kolom "Kategori Produk" hanya berisi keterangan kosong.
//
// Isi footer:
//   Kolom 1  logo + tagline + 4 ikon sosial media (tab baru)
//   Kolom 2  KATEGORI PRODUK  -> dari tabel kategori_merchandise (query SAMA dengan filter di mahasiswa/katalog.php),
//                                tiap item ke /mahasiswa/katalog.php?kategori=ID (fitur filter di katalog.php sudah ada)
//                                Maksimal 5 kategori; kalau lebih, muncul tautan "Lihat semua kategori"
//   Kolom 3  TAUTAN CEPAT     -> 6 tautan tetap, semuanya halaman yang sudah ada
//   Kolom 4  HUBUNGI KAMI     -> alamat, email, telepon, jam operasional: MASIH PLACEHOLDER, isi di $ftrKontak
//   Baris bawah               -> copyright (kiri) + logo QRIS dan logo "Ambil di Kampus" (kanan)
//
// Semua ikon adalah SVG buatan sendiri (garis/outline) yang ditaruh sekali di "sprite" di bawah, lalu dipanggil
// dengan <use href="#ftr-ic-...">. Tidak ada file gambar ikon, font ikon, maupun CDN.
//
// Semua variabel di file ini berawalan "ftr" supaya tidak bertabrakan dengan variabel halaman / navbar.

// $mhsActive di-set oleh halaman pemanggil sebelum navbar (beranda | dashboard | produk | pesanan | keranjang).
// Halaman Dompet dan Kelola Akun mengisinya "" (tidak ada menu navbar-nya), jadi untuk keduanya penanda halaman aktif
// di footer diambil dari nama file. $mhsActive TIDAK diubah, supaya navbar tetap seperti semula.
$ftrAktif = $mhsActive ?? "";
if ($ftrAktif === "") {
    $ftrAktif = ["dompet.php" => "dompet", "profil.php" => "profil"][basename((string)($_SERVER["SCRIPT_NAME"] ?? ""))] ?? "";
}

// ---------- Kolom 2: kategori asli dari database ----------
$ftrKategori = [];
$ftrMaksKategori = 5; // jumlah kategori yang tampil di footer
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $ftrKategori = $pdo->query("
            SELECT id_kategori, nama_kategori
            FROM kategori_merchandise
            ORDER BY nama_kategori
        ")->fetchAll();
    } catch (PDOException $ftrError) {
        error_log("Footer: gagal membaca kategori: " . $ftrError->getMessage());
    }
}

// ---------- Kolom 3: HANYA 6 tautan ini (jangan tambah lagi) ----------
// Kunci = nilai $mhsActive yang menandai halaman aktif. "Pesanan" memakai halaman yang sama dengan menu PESANAN di navbar.
$ftrLinks = [
    "beranda"   => ["Beranda",     "/index.php"],
    "dashboard" => ["Dashboard",   "/mahasiswa/dashboard.php"],
    "produk"    => ["Produk",      "/mahasiswa/katalog.php"],
    "pesanan"   => ["Pesanan",     "/mahasiswa/riwayat.php"],
    "dompet"    => ["Dompet",      "/mahasiswa/dompet.php"],
    "profil"    => ["Kelola Akun", "/mahasiswa/profil.php"],
];

// ---------- Kolom 4: data kontak ----------
// TODO: ganti teks [isi ...] dengan data resmi dari pihak jurusan. Kolom ketiga (tautan) boleh diisi,
// misalnya "mailto:alamat@domain" atau "tel:+62...", maka barisnya otomatis jadi tautan; kosongkan bila tidak perlu.
$ftrKontak = [
    ["lokasi",  "Alamat",           "Jln. Soekarno Hatta No. 09, Malang 65141. Gedung AS",           ""],
    ["email",   "Email",            "jti@polinema.ac.id",            ""],
    ["telepon", "Telepon",          "0819-1314-4492",          ""],
    ["jam",     "Jam operasional",  "07.00 – 17.00 WIB",  ""],
];

// ---------- Kolom 1: sosial media (semua dibuka di tab baru) ----------
$ftrSosial = [
    ["instagram", "Instagram", "https://www.instagram.com/jtipolinema/reels/"],
    ["youtube",   "YouTube",   "https://www.youtube.com/@jtipolinema367"],
    ["tiktok",    "TikTok",    "https://www.tiktok.com/@hmtipolinema"],
    ["facebook",  "Facebook",  "https://www.facebook.com/HimpunanMahasiswaTeknologiInformasi/#"],
];

// ---------- Baris bawah: logo pembayaran & pengiriman ----------
// [file gambar, teks alternatif, kelas tambahan, lebar, tinggi (px asli, hanya untuk rasio gambar)]
// QRIS = SVG hitam, jadi di footer diberi "chip" putih (lihat .site-footer__badge--qris di footer.css).
$ftrBadge = [
    ["/assets/img/logo-qris.svg",             "Pembayaran QRIS",                   "qris",   174, 66],
    ["/assets/img/logo-ambil-di-kampus.webp", "Pengambilan barang: Ambil di Kampus", "kampus", 600, 217],
];
?>
<footer class="site-footer">

    <!-- SPRITE IKON (SVG garis buatan sendiri, 24x24, warna & tebal garis diatur dari footer.css). Tidak tampil, hanya gudang bentuk. -->
    <svg class="site-footer__sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
        <symbol id="ftr-ic-instagram" viewBox="0 0 24 24"><rect x="3.2" y="3.2" width="17.6" height="17.6" rx="5"/><circle cx="12" cy="12" r="4.1"/><path d="M17.3 6.7h.01"/></symbol>
        <symbol id="ftr-ic-youtube" viewBox="0 0 24 24"><rect x="2.4" y="5.2" width="19.2" height="13.6" rx="4"/><path d="M10.2 9.4v5.2l4.6-2.6z"/></symbol>
        <symbol id="ftr-ic-tiktok" viewBox="0 0 24 24"><path d="M14.6 3v11.6a4.1 4.1 0 1 1-4.1-4.1"/><path d="M14.6 3c.3 2.6 2.1 4.4 5 4.7"/></symbol>
        <symbol id="ftr-ic-facebook" viewBox="0 0 24 24"><path d="M14.4 21.5v-8.2h2.8l.5-3.6h-3.3V7.6c0-1 .4-1.7 1.8-1.7h1.6V2.7c-.3 0-1.3-.2-2.4-.2-2.5 0-4.1 1.5-4.1 4.2v3H8.4v3.6h2.9v8.2z"/></symbol>
        <symbol id="ftr-ic-lokasi" viewBox="0 0 24 24"><path d="M12 21.2s-6.6-5.6-6.6-11.1a6.6 6.6 0 0 1 13.2 0c0 5.5-6.6 11.1-6.6 11.1z"/><circle cx="12" cy="10.1" r="2.5"/></symbol>
        <symbol id="ftr-ic-email" viewBox="0 0 24 24"><rect x="2.8" y="5" width="18.4" height="14" rx="2.6"/><path d="M3.6 7.4 12 13.2l8.4-5.8"/></symbol>
        <symbol id="ftr-ic-telepon" viewBox="0 0 24 24"><path d="M5.4 3.4h2.9l1.7 4.3-2.2 1.5a12.6 12.6 0 0 0 6.1 6.1l1.5-2.2 4.3 1.7v2.9a1.9 1.9 0 0 1-2.1 1.9C10.2 19.1 4.9 13.8 3.5 5.5a1.9 1.9 0 0 1 1.9-2.1z"/></symbol>
        <symbol id="ftr-ic-jam" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.3 2"/></symbol>
        <symbol id="ftr-ic-panah" viewBox="0 0 24 24"><path d="m9 5.5 6.5 6.5L9 18.5"/></symbol>
    </svg>

    <div class="site-footer__inner">

        <!-- KOLOM 1: logo + tagline + sosial media -->
        <div class="site-footer__brand">
            <img class="site-footer__logo" src="/assets/img/logo-navbar.webp" alt="JTI Merch" width="512" height="119" loading="lazy">
            <p class="site-footer__tagline">Pusat merchandise resmi Jurusan Teknologi Informasi Politeknik Negeri Malang</p>

            <ul class="site-footer__social" aria-label="Media sosial JTI Polinema">
                <?php foreach ($ftrSosial as [$ftrIkon, $ftrNama, $ftrUrl]): ?>
                    <li>
                        <a class="site-footer__social-link" href="<?= htmlspecialchars($ftrUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= htmlspecialchars($ftrNama) ?> (buka di tab baru)">
                            <svg class="site-footer__ic" aria-hidden="true" focusable="false"><use href="#ftr-ic-<?= htmlspecialchars($ftrIkon) ?>"/></svg>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <!-- KOLOM 2: kategori produk (data asli dari tabel kategori_merchandise) -->
        <nav class="site-footer__nav" aria-labelledby="ftr-judul-kategori">
            <h2 class="site-footer__title" id="ftr-judul-kategori">KATEGORI PRODUK</h2>
            <?php if ($ftrKategori): ?>
                <ul class="site-footer__links">
                    <!-- LOOPING KATEGORI MULAI DARI SINI -->
                    <?php foreach (array_slice($ftrKategori, 0, $ftrMaksKategori) as $ftrK): ?>
                        <li>
                            <a class="site-footer__link" href="/mahasiswa/katalog.php?kategori=<?= (int)$ftrK["id_kategori"] ?>">
                                <svg class="site-footer__ic site-footer__ic--panah" aria-hidden="true" focusable="false"><use href="#ftr-ic-panah"/></svg>
                                <span><?= htmlspecialchars((string)$ftrK["nama_kategori"]) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                    <!-- LOOPING KATEGORI SELESAI DI SINI -->
                    <?php if (count($ftrKategori) > $ftrMaksKategori): ?>
                        <li>
                            <a class="site-footer__link site-footer__link--semua" href="/mahasiswa/katalog.php">Lihat semua kategori</a>
                        </li>
                    <?php endif; ?>
                </ul>
            <?php else: ?>
                <p class="site-footer__text">Belum ada kategori.</p>
            <?php endif; ?>
        </nav>

        <!-- KOLOM 3: tautan cepat (hanya 6) -->
        <nav class="site-footer__nav" aria-labelledby="ftr-judul-tautan">
            <h2 class="site-footer__title" id="ftr-judul-tautan">TAUTAN CEPAT</h2>
            <ul class="site-footer__links">
                <?php foreach ($ftrLinks as $ftrKunci => [$ftrTeks, $ftrUrl]): ?>
                    <li>
                        <a class="site-footer__link" href="<?= htmlspecialchars($ftrUrl) ?>"<?= $ftrKunci === $ftrAktif ? ' aria-current="page"' : "" ?>>
                            <svg class="site-footer__ic site-footer__ic--panah" aria-hidden="true" focusable="false"><use href="#ftr-ic-panah"/></svg>
                            <span><?= htmlspecialchars($ftrTeks) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <!-- KOLOM 4: hubungi kami (placeholder, isi lewat $ftrKontak di atas) -->
        <div class="site-footer__contact">
            <h2 class="site-footer__title">HUBUNGI KAMI</h2>
            <ul class="site-footer__list">
                <?php foreach ($ftrKontak as [$ftrIkon, $ftrLabel, $ftrIsi, $ftrHref]): ?>
                    <li class="site-footer__item">
                        <svg class="site-footer__ic" aria-hidden="true" focusable="false"><use href="#ftr-ic-<?= htmlspecialchars($ftrIkon) ?>"/></svg>
                        <span class="site-footer__sr"><?= htmlspecialchars($ftrLabel) ?>: </span>
                        <?php if ($ftrHref !== ""): ?>
                            <a class="site-footer__link site-footer__link--teks" href="<?= htmlspecialchars($ftrHref) ?>"><?= htmlspecialchars($ftrIsi) ?></a>
                        <?php else: ?>
                            <span class="site-footer__text"><?= htmlspecialchars($ftrIsi) ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

    </div>

    <!-- BARIS BAWAH: copyright (kiri) + badge pembayaran & pengiriman (kanan) -->
    <div class="site-footer__bottom">
        <p class="site-footer__copy">&copy; <?= date("Y") ?> JTI Merch - Jurusan Teknologi Informasi Politeknik Negeri Malang. All Rights Reserved.</p>
        <div class="site-footer__pay">
            <span class="site-footer__pay-label">Pembayaran &amp; Pengiriman</span>
            <ul class="site-footer__badges">
                <?php foreach ($ftrBadge as [$ftrGambar, $ftrAlt, $ftrKelas, $ftrLebar, $ftrTinggi]): ?>
                    <li class="site-footer__badge site-footer__badge--<?= htmlspecialchars($ftrKelas) ?>">
                        <img src="<?= htmlspecialchars($ftrGambar) ?>" alt="<?= htmlspecialchars($ftrAlt) ?>" width="<?= (int)$ftrLebar ?>" height="<?= (int)$ftrTinggi ?>" loading="lazy">
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</footer>