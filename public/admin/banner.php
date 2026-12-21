<?php

/**
 * Admin & Super Admin — Kelola Foto Beranda (Landing Page / index.php).
 *
 * Mendukung dua mode tanpa tabel database tambahan (file WebP di public/uploads/beranda/):
 *   1. Banner Penuh (`banner.webp`): bila ada, menggantikan seluruh kotak banner promo di index.php.
 *   2. 3 Foto Produk Banner Default (`promo-baju.webp`, `promo-hoodie.webp`, `promo-tas.webp`):
 *      dipakai pada banner HTML bawaan bila Banner Penuh tidak aktif.
 *
 * Setiap slot dapat direset kembali ke tampilan bawaan dengan menghapus file custom-nya.
 */

require_once __DIR__ . "/../../config/functions.php";
app_session_start();
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/gambar.php";
require_admin();

$dirUpload = __DIR__ . "/../uploads/beranda";

$slotBeranda = [
    "banner" => [
        "judul"   => "Banner Penuh Beranda",
        "ket"     => "Jika diisi, menggantikan seluruh kotak banner promo di halaman utama. Rasio ideal ~2,5:1 (mis. 1600×650 px).",
        "file"    => "banner.webp",
        "default" => "",
        "sisi"    => 1600,
    ],
    "promo-baju" => [
        "judul"   => "Foto Produk 1 — Kiri (Kaos)",
        "ket"     => "Tampil di sisi kiri banner bawaan (saat Banner Penuh tidak aktif). Disarankan PNG/WebP latar transparan.",
        "file"    => "promo-baju.webp",
        "default" => "/assets/img/beranda/promo-baju.webp",
        "sisi"    => GAMBAR_SISI_UTAMA,
    ],
    "promo-hoodie" => [
        "judul"   => "Foto Produk 2 — Tengah (Hoodie)",
        "ket"     => "Tampil di posisi tengah banner bawaan (saat Banner Penuh tidak aktif). Disarankan PNG/WebP latar transparan.",
        "file"    => "promo-hoodie.webp",
        "default" => "/assets/img/beranda/promo-hoodie.webp",
        "sisi"    => GAMBAR_SISI_UTAMA,
    ],
    "promo-tas" => [
        "judul"   => "Foto Produk 3 — Kanan (Tote Bag)",
        "ket"     => "Tampil di sisi kanan banner bawaan (saat Banner Penuh tidak aktif). Disarankan PNG/WebP latar transparan.",
        "file"    => "promo-tas.webp",
        "default" => "/assets/img/beranda/promo-tas.webp",
        "sisi"    => GAMBAR_SISI_UTAMA,
    ],
];

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_validate()) {
        $error = "Sesi tidak valid. Silakan muat ulang halaman.";
    } else {
        $action = (string)($_POST["action"] ?? "");
        $kunci  = (string)($_POST["slot"] ?? "");

        if (!isset($slotBeranda[$kunci])) {
            $error = "Slot foto tidak valid.";
        } else {
            $slot   = $slotBeranda[$kunci];
            $tujuan = $dirUpload . "/" . $slot["file"];

            if ($action === "upload") {

                $berkas = $_FILES["foto"] ?? null;
                if (!is_array($berkas) || ($berkas["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    $error = "Pilih file gambar terlebih dahulu.";
                } elseif ((int)$berkas["error"] !== UPLOAD_ERR_OK) {
                    $error = "Upload file gagal (kode " . (int)$berkas["error"] . ").";
                } elseif ((int)$berkas["size"] > 5 * 1024 * 1024) {
                    $error = "Ukuran gambar maksimal 5 MB.";
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime  = (string)$finfo->file($berkas["tmp_name"]);
                    $mimeBoleh = ["image/jpeg", "image/png", "image/webp"];

                    if (!in_array($mime, $mimeBoleh, true)) {
                        $error = "Format gambar harus JPG, PNG, atau WebP.";
                    } elseif (!is_dir($dirUpload) && !@mkdir($dirUpload, 0755, true)) {
                        $error = "Folder upload beranda tidak bisa dibuat. Cek izin folder public/uploads.";
                    } elseif (!gambar_simpan_webp($berkas["tmp_name"], $mime, [$tujuan => $slot["sisi"]])) {
                        $error = "Gambar gagal diproses ke WebP (pastikan resolusi tidak terlalu besar dan ekstensi GD aktif).";
                    } else {
                        catat_log_admin($pdo, "Ubah Foto", "Beranda", null, "slot: " . $slot["judul"]);
                        set_flash("sukses", $slot["judul"] . " berhasil diperbarui.");
                        redirect("banner.php");
                    }
                }

            } elseif ($action === "reset") {

                if (is_file($tujuan)) {
                    @unlink($tujuan);
                    catat_log_admin($pdo, "Reset Foto", "Beranda", null, "slot: " . $slot["judul"]);
                    set_flash("sukses", $slot["judul"] . " dikembalikan ke default.");
                } else {
                    set_flash("sukses", $slot["judul"] . " sudah menggunakan tampilan default.");
                }
                redirect("banner.php");
            }
        }
    }
}

$flash = take_flash();
$bannerPenuhAktif = is_file($dirUpload . "/banner.webp");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . "/../includes/favicon.php"; ?>
    <title>Kelola Foto Beranda - Admin</title>
    <link rel="preload" href="/assets/fonts/roboto-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/css/style.css?v=<?= @filemtime(__DIR__ . "/../assets/css/style.css") ?>">
    <link rel="stylesheet" href="/assets/css/modal-konfirmasi.css?v=<?= @filemtime(__DIR__ . "/../assets/css/modal-konfirmasi.css") ?>">
    <script src="/assets/js/modal-konfirmasi.js?v=<?= @filemtime(__DIR__ . "/../assets/js/modal-konfirmasi.js") ?>" defer></script>
    <link rel="stylesheet" href="/assets/css/dashboard.css?v=<?= @filemtime(__DIR__ . "/../assets/css/dashboard.css") ?>">
    <link rel="stylesheet" href="/assets/css/admin-dashboard.css?v=<?= @filemtime(__DIR__ . "/../assets/css/admin-dashboard.css") ?>">
    <link rel="stylesheet" href="/assets/css/admin-banner.css?v=<?= @filemtime(__DIR__ . "/../assets/css/admin-banner.css") ?>">
</head>
<body class="page-dashboard bg-admin">
<?php
$adminActive     = "dashboard";
$adminNavRingkas = true;
require __DIR__ . "/../includes/navbar-admin.php";
?>

<!-- Ikon dipakai ulang (Choose File) -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <symbol id="bn-ic-upload" viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></symbol>
</svg>

<main class="dash dash-banner">
    <div class="bn">

        <header class="bn-head">
            <nav class="bn-crumb" aria-label="Breadcrumb">
                <img src="/assets/img/withdraw-ic-home.png" alt="" width="172" height="172">
                <span><a href="/admin/dashboard.php">Dashboard</a> / <a href="/admin/banner.php" aria-current="page">Foto Beranda</a></span>
            </nav>
            <div class="bn-title">
                <span class="bn-title__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M12 3v9M8 8.5l4 4 4-4M3.5 13.5V19a1.5 1.5 0 0 0 1.5 1.5h14a1.5 1.5 0 0 0 1.5-1.5v-5.5M3.5 13.5H8l1 2.5h6l1-2.5h4.5"/></svg>
                </span>
                <div>
                    <h1>Kelola Foto Beranda</h1>
                    <p>Ganti banner penuh atau 3 foto produk di halaman utama (<a href="/" target="_blank" rel="noopener">lihat beranda</a>)</p>
                </div>
            </div>
        </header>

        <section class="bn-card" aria-label="Pengaturan foto beranda">

            <?php if ($flash): ?>
                <div class="alert <?= ($flash["type"] ?? "") === "sukses" ? "alert--success" : "alert--error" ?>" role="<?= ($flash["type"] ?? "") === "sukses" ? "status" : "alert" ?>">
                    <?= e($flash["msg"]) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>
                <div class="alert alert--error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($bannerPenuhAktif): ?>
                <p class="bn-note">
                    <strong>Banner Penuh sedang aktif.</strong> Halaman utama menampilkan gambar Banner Penuh. Reset Banner Penuh bila ingin kembali memakai banner bawaan (3 foto produk di bawah).
                </p>
            <?php endif; ?>

            <div class="bn-grid">
                <?php foreach ($slotBeranda as $kunci => $slot): ?>
                    <?php
                    $pathCustom = $dirUpload . "/" . $slot["file"];
                    $adaCustom  = is_file($pathCustom);
                    $srcPreview = $adaCustom
                        ? "/uploads/beranda/" . $slot["file"] . "?v=" . @filemtime($pathCustom)
                        : $slot["default"];
                    $konfirmReset = "Kembalikan \"" . $slot["judul"] . "\" ke tampilan default?";
                    ?>
                    <article class="bn-item<?= $kunci === "banner" ? " bn-item--full" : "" ?>">
                        <div class="bn-item__head">
                            <h2><?= e($slot["judul"]) ?></h2>
                            <span class="bn-badge <?= $adaCustom ? "bn-badge--custom" : "bn-badge--default" ?>">
                                <?= $adaCustom ? "Custom Aktif" : "Default" ?>
                            </span>
                        </div>
                        <p class="bn-ket"><?= e($slot["ket"]) ?></p>

                        <div class="bn-preview">
                            <img src="<?= e($srcPreview) ?>" alt="<?= e($slot["judul"]) ?>" loading="lazy"<?= $srcPreview === "" ? " hidden" : "" ?>>
                            <?php if ($srcPreview === ""): ?>
                                <span class="bn-kosong">Belum ada Banner Penuh — beranda menggunakan banner HTML bawaan.</span>
                            <?php endif; ?>
                        </div>

                        <div class="bn-actions">
                            <form class="bn-file" method="POST" enctype="multipart/form-data" id="form-upload-<?= e($kunci) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="upload">
                                <input type="hidden" name="slot" value="<?= e($kunci) ?>">
                                <input type="file" id="foto-<?= e($kunci) ?>" name="foto" accept="image/jpeg,image/png,image/webp" required aria-label="Pilih foto <?= e($slot["judul"]) ?>">
                                <label class="bn-file__btn" for="foto-<?= e($kunci) ?>">
                                    <svg aria-hidden="true"><use href="#bn-ic-upload"/></svg>Choose File
                                </label>
                                <span class="bn-fname" aria-live="polite">Belum ada file dipilih</span>
                            </form>

                            <div class="bn-btns">
                                <?php if ($adaCustom): ?>
                                    <button class="bn-btn bn-btn--reset" type="submit" form="form-reset-<?= e($kunci) ?>">Reset</button>
                                <?php endif; ?>
                                <button class="bn-btn bn-btn--upload" type="submit" form="form-upload-<?= e($kunci) ?>">Upload Foto</button>
                            </div>
                        </div>

                        <?php if ($adaCustom): ?>
                            <form method="POST" id="form-reset-<?= e($kunci) ?>" data-konfirmasi="<?= e($konfirmReset) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="reset">
                                <input type="hidden" name="slot" value="<?= e($kunci) ?>">
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>

        </section>
    </div>
</main>

<script>
// Pratinjau lokal + nama file saat memilih foto (belum tersimpan sampai tombol Upload Foto ditekan).
document.querySelectorAll(".bn-item").forEach(function (item) {
    var input = item.querySelector('input[type="file"]');
    var nama  = item.querySelector(".bn-fname");
    var img   = item.querySelector(".bn-preview img");
    var kosong = item.querySelector(".bn-kosong");
    var awal  = img.getAttribute("src") || "";
    var blobUrl = null;
    if (!input || !img) { return; }

    input.addEventListener("change", function () {
        var f = input.files && input.files[0];
        if (blobUrl) { URL.revokeObjectURL(blobUrl); blobUrl = null; }
        if (!f) {
            nama.textContent = "Belum ada file dipilih";
            item.classList.remove("is-pending");
            if (awal) { img.src = awal; } else { img.hidden = true; if (kosong) { kosong.hidden = false; } }
            return;
        }
        nama.textContent = f.name;
        item.classList.add("is-pending");
        blobUrl = URL.createObjectURL(f);
        img.src = blobUrl;
        img.hidden = false;
        if (kosong) { kosong.hidden = true; }
    });
});
</script>

<?php require __DIR__ . "/../includes/modal-konfirmasi.php"; ?>
</body>
</html>
