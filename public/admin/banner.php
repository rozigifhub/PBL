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
    <link rel="stylesheet" href="/assets/css/dashboard.css?v=<?= @filemtime(__DIR__ . "/../assets/css/dashboard.css") ?>">
    <link rel="stylesheet" href="/assets/css/admin-dashboard.css?v=<?= @filemtime(__DIR__ . "/../assets/css/admin-dashboard.css") ?>">
    <link rel="stylesheet" href="/assets/css/admin-kategori.css?v=<?= @filemtime(__DIR__ . "/../assets/css/admin-kategori.css") ?>">
    <style>
        .bn-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(290px, 100%), 1fr)); gap: 18px; margin-top: 16px; }
        .bn-item { background: #fffdf8; border: 1px solid #eadcc6; border-radius: 14px; padding: 16px; display: flex; flex-direction: column; gap: 10px; }
        .bn-item--full { grid-column: 1 / -1; }
        .bn-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
        .bn-head h2 { margin: 0; font-size: 1rem; color: #14264d; }
        .bn-badge { font-size: 0.78rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; }
        .bn-badge--custom { background: #e3f7eb; color: #166534; }
        .bn-badge--default { background: #f1f5f9; color: #475569; }
        .bn-ket { margin: 0; font-size: 0.86rem; color: #5b6478; line-height: 1.45; }
        .bn-preview { background: #f8f2e6; border: 1px dashed #d6c5aa; border-radius: 10px; min-height: 150px; display: flex; align-items: center; justify-content: center; overflow: hidden; padding: 10px; }
        .bn-item--full .bn-preview { min-height: 180px; }
        .bn-preview img { max-width: 100%; max-height: 220px; object-fit: contain; display: block; border-radius: 6px; }
        .bn-preview--kosong { color: #7b8499; font-size: 0.88rem; text-align: center; }
        .bn-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: auto; }
        .bn-actions input[type="file"] { flex: 1 1 180px; font-size: 0.85rem; }
        .bn-note { margin: 0 0 12px; padding: 10px 14px; border-radius: 10px; background: #fff8e6; border: 1px solid #f0d799; color: #6e4e00; font-size: 0.88rem; }
    </style>
</head>
<body class="page-dashboard bg-admin">
<?php
$adminActive     = "dashboard";
$adminNavRingkas = true;
require __DIR__ . "/../includes/navbar-admin.php";
?>

<main class="dash dash-kategori">
    <div class="kt">

        <header class="kt-head">
            <nav class="kt-crumb" aria-label="Breadcrumb">
                <span><a href="/admin/dashboard.php">Dashboard</a> / <a href="/admin/banner.php" aria-current="page">Foto Beranda</a></span>
            </nav>
            <div class="kt-title">
                <div>
                    <h1>Kelola Foto Beranda</h1>
                    <p>Ganti banner penuh atau 3 foto produk di halaman utama (<a href="/" target="_blank" rel="noopener">lihat beranda</a>)</p>
                </div>
            </div>
        </header>

        <section class="kt-card" aria-label="Pengaturan foto beranda">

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
                    $konfirmReset = json_encode("Kembalikan \"" . $slot["judul"] . "\" ke tampilan default?", JSON_UNESCAPED_UNICODE);
                    ?>
                    <article class="bn-item<?= $kunci === "banner" ? " bn-item--full" : "" ?>">
                        <div class="bn-head">
                            <h2><?= e($slot["judul"]) ?></h2>
                            <span class="bn-badge <?= $adaCustom ? "bn-badge--custom" : "bn-badge--default" ?>">
                                <?= $adaCustom ? "Custom Aktif" : "Default" ?>
                            </span>
                        </div>
                        <p class="bn-ket"><?= e($slot["ket"]) ?></p>

                        <div class="bn-preview">
                            <?php if ($srcPreview !== ""): ?>
                                <img src="<?= e($srcPreview) ?>" alt="<?= e($slot["judul"]) ?>" loading="lazy">
                            <?php else: ?>
                                <span class="bn-preview--kosong">Belum ada Banner Penuh — beranda menggunakan banner HTML bawaan.</span>
                            <?php endif; ?>
                        </div>

                        <form class="bn-actions" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="upload">
                            <input type="hidden" name="slot" value="<?= e($kunci) ?>">
                            <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" required aria-label="Pilih foto <?= e($slot["judul"]) ?>">
                            <button class="kt-btn kt-btn--edit" type="submit">Simpan Foto</button>
                        </form>

                        <?php if ($adaCustom): ?>
                            <form method="POST" onsubmit="return confirm(<?= e($konfirmReset) ?>)">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="reset">
                                <input type="hidden" name="slot" value="<?= e($kunci) ?>">
                                <button class="kt-btn kt-btn--hapus" type="submit">Reset ke Default</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>

        </section>
    </div>
</main>

</body>
</html>
