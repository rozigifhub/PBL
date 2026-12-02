<?php
// Favicon situs (logo JTI Polinema). Dipasang di <head> semua halaman lewat:
//   <?php require __DIR__ . "/includes/favicon.php"; ?>        (halaman di root public/)
//   <?php require __DIR__ . "/../includes/favicon.php"; ?>     (halaman di admin/ dan mahasiswa/)
// File gambar ada di root web: favicon.svg (utama), favicon.ico (cadangan browser lama), apple-touch-icon.png (iOS).
// ?v=<waktu ubah file> memaksa browser memuat ulang bila ikon diganti (favicon di-cache sangat agresif).
$favRoot = dirname(__DIR__);
$favVer  = static fn(string $f): string => (string)(@filemtime($favRoot . "/" . $f) ?: 1);
?>
<link rel="icon" href="/favicon.svg?v=<?= $favVer("favicon.svg") ?>" type="image/svg+xml">
<link rel="icon" href="/favicon.ico?v=<?= $favVer("favicon.ico") ?>" sizes="48x48">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=<?= $favVer("apple-touch-icon.png") ?>">
