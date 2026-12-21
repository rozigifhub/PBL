<?php

/**
 * Riwayat pesanan mahasiswa (terbaru dulu).
 * Tiap baris menuju detail: pesanan.php?id=...
 *
 * Tampilan mengikuti desain UI/UX (kartu krem, kolom pencarian, tombol filter "Semua" + dropdown status,
 * checkbox "Pilih Semua", tabel bergaya kartu); auth, query, dan variabel looping tetap dari tim backend.
 * Pencarian & filter status menyaring baris di browser (assets/js/pesanan-tools.js), jadi tidak ada query tambahan.
 */

require_once __DIR__ . "/../../config/functions.php";
app_session_start();
require_once __DIR__ . "/../../config/database.php";
// Tamu (belum login) dilempar ke login.php (ini target menu PESANAN di navbar).
require_mahasiswa();

$idAkun = (int)$_SESSION["id_akun"];
$error  = "";

// "Hapus" di sini = sembunyikan dari riwayat milik mahasiswa sendiri; data pesanan TIDAK disentuh
// dan tetap utuh di sisi admin. Hanya pesanan Selesai/Dibatalkan yang boleh disembunyikan.
$tampilTersembunyi = isset($_GET["tersembunyi"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_validate()) {
        $error = "Sesi tidak valid. Silakan coba lagi.";
    } else {
        $action = $_POST["action"] ?? "";
        if ($action === "sembunyikan_terpilih" || $action === "pulihkan_terpilih") {
            $sembunyikan = $action === "sembunyikan_terpilih";
            $ids = array_values(array_unique(array_filter(
                array_map("intval", (array)($_POST["ids"] ?? [])),
                static fn($v) => $v > 0
            )));

            if (!$ids) {
                set_flash("gagal", "Belum ada pesanan yang dipilih.");
            } else {
                try {
                    // TRUE/FALSE ditulis literal (bukan parameter) agar aman untuk kolom boolean lewat PDO pgsql.
                    $placeholder  = implode(",", array_fill(0, count($ids), "?"));
                    $valBaru      = $sembunyikan ? "TRUE" : "FALSE";
                    $valLama      = $sembunyikan ? "FALSE" : "TRUE";
                    $syaratStatus = $sembunyikan ? " AND status_pesanan IN ('Selesai', 'Dibatalkan')" : "";
                    $stmt = $pdo->prepare("
                        UPDATE pesanan
                        SET disembunyikan_mahasiswa = {$valBaru}
                        WHERE id_pesanan IN ($placeholder) AND id_akun = ? AND disembunyikan_mahasiswa = {$valLama}{$syaratStatus}
                        RETURNING id_pesanan
                    ");
                    $stmt->execute([...$ids, $idAkun]);
                    $terkena = $stmt->fetchAll(PDO::FETCH_COLUMN);

                    set_flash("sukses", count($terkena) . " pesanan " . ($sembunyikan ? "disembunyikan dari riwayat." : "dipulihkan."));
                } catch (PDOException $e) {
                    error_log("Sembunyikan pesanan gagal: " . $e->getMessage());
                    set_flash("gagal", "Terjadi kesalahan database. Coba lagi.");
                }
            }
            redirect("riwayat.php" . ($sembunyikan ? "" : "?tersembunyi=1"));
        }
    }
}

// [TAMBAHAN UI] Dua kolom baru di query ini (nama_produk, jenis_produk) hanya untuk kolom
// "Nama Produk" di desain. Kolom, WHERE, dan ORDER BY lainnya TIDAK diubah.
//   nama_produk  = nama produk pertama di pesanan (urut abjad)
//   jenis_produk = jumlah jenis produk di pesanan (untuk teks "+N lainnya")
$stmt = $pdo->prepare("
    SELECT p.id_pesanan, p.tanggal_pesanan, p.total_harga, p.status_pesanan, p.tipe_pesanan,
           (SELECT COALESCE(SUM(d.jumlah), 0)
            FROM detail_pesanan d
            WHERE d.id_pesanan = p.id_pesanan) AS total_item,
           (SELECT m.nama_merchandise
            FROM detail_pesanan d
            JOIN merchandise m ON m.id_merchandise = d.id_merchandise
            WHERE d.id_pesanan = p.id_pesanan
            ORDER BY m.nama_merchandise
            LIMIT 1) AS nama_produk,
           (SELECT COUNT(*)
            FROM detail_pesanan d
            WHERE d.id_pesanan = p.id_pesanan) AS jenis_produk,
           (SELECT pb.status_bayar
            FROM pembayaran pb
            WHERE pb.id_pesanan = p.id_pesanan
            ORDER BY pb.id_pembayaran DESC
            LIMIT 1) AS status_bayar
    FROM pesanan p
    WHERE p.id_akun = :id_akun AND p.disembunyikan_mahasiswa = " . ($tampilTersembunyi ? "TRUE" : "FALSE") . "
    ORDER BY p.id_pesanan DESC
");
$stmt->execute([":id_akun" => $idAkun]);
$pesanan = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM pesanan WHERE id_akun = :id_akun AND disembunyikan_mahasiswa = TRUE");
$stmt->execute([":id_akun" => $idAkun]);
$jumlahTersembunyi = (int)$stmt->fetchColumn();

$flash = take_flash();

// ---------- Tampilan saja (tidak memengaruhi data) ----------

// Opsi dropdown filter: kunci => [label, daftar status_pesanan yang ditampilkan untuk opsi itu].
// Daftar kosong = semua pesanan. Pesanan "Dibatalkan" hanya muncul di opsi "Semua" (desain tidak punya opsinya).
$opsiFilter = [
    "semua"               => ["Semua",               []],
    "menunggu-pembayaran" => ["Menunggu Pembayaran", ["Menunggu Pembayaran", "Menunggu Pelunasan"]],
    "menunggu-dp"         => ["Menunggu DP",         ["Menunggu DP"]],
    "lunas"               => ["Lunas",               ["DP Lunas", "Lunas"]],
    "diproses"            => ["Diproses",            ["Diproses"]],
    "siap-diambil"        => ["Siap Diambil",        ["Siap Diambil"]],
    "selesai"             => ["Selesai",             ["Selesai"]],
];

// Warna badge status: status => kelas CSS (.rw-badge--* di riwayat.css). Status yang tidak dikenal tampil abu-abu.
$kelasBadge = [
    "Menunggu Pembayaran" => "wait",
    "Menunggu DP"         => "wait",
    "Menunggu Pelunasan"  => "wait",
    "DP Lunas"            => "done",
    "Lunas"               => "done",
    "Diproses"            => "process",
    "Siap Diambil"         => "ship",
    "Selesai"             => "done",
    "Dibatalkan"          => "off",
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . "/../includes/favicon.php"; ?>
    <title>Riwayat Pesanan - Merchandise Kampus</title>
    <link rel="preload" href="/assets/fonts/roboto-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/css/style.css?v=<?= @filemtime(__DIR__ . "/../assets/css/style.css") ?>">
    <link rel="stylesheet" href="/assets/css/modal-konfirmasi.css?v=<?= @filemtime(__DIR__ . "/../assets/css/modal-konfirmasi.css") ?>">
    <script src="/assets/js/modal-konfirmasi.js?v=<?= @filemtime(__DIR__ . "/../assets/js/modal-konfirmasi.js") ?>" defer></script>
    <link rel="stylesheet" href="/assets/css/navbar-mahasiswa.css?v=<?= @filemtime(__DIR__ . "/../assets/css/navbar-mahasiswa.css") ?>">
    <link rel="stylesheet" href="/assets/css/dashboard.css?v=<?= @filemtime(__DIR__ . "/../assets/css/dashboard.css") ?>">
    <link rel="stylesheet" href="/assets/css/pesanan-tools.css?v=<?= @filemtime(__DIR__ . "/../assets/css/pesanan-tools.css") ?>">
    <link rel="stylesheet" href="/assets/css/riwayat.css?v=<?= @filemtime(__DIR__ . "/../assets/css/riwayat.css") ?>">
    <link rel="stylesheet" href="/assets/css/footer.css?v=<?= @filemtime(__DIR__ . "/../assets/css/footer.css") ?>">
    <!-- Tanpa JS dropdown tidak bisa dibuka; tampilkan menunya terus supaya filter tetap terjangkau -->
    <noscript><style>.pt-menu { position: static; opacity: 1; visibility: visible; transform: none; margin-top: .8rem; }</style></noscript>
    <script src="/assets/js/pesanan-tools.js?v=<?= @filemtime(__DIR__ . "/../assets/js/pesanan-tools.js") ?>" defer></script>
    <script src="/assets/js/riwayat.js?v=<?= @filemtime(__DIR__ . "/../assets/js/riwayat.js") ?>" defer></script>
</head>
<body class="page-dashboard bg-mhs">
<?php
$mhsActive = "pesanan";
require __DIR__ . "/../includes/navbar.php";
?>

<!-- Ikon tombol Detail (dipakai berulang lewat <use>) -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <symbol id="ic-detail" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="3"/>
        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
    </symbol>
</svg>

<main class="dash dash-riwayat">
    <div class="rw">

        <!-- Kepala halaman: breadcrumb + ikon toga + judul -->
        <header class="rw-head">
            <nav class="rw-crumb" aria-label="Breadcrumb">
                <a class="rw-crumb__home" href="/mahasiswa/dashboard.php" aria-label="Dashboard"><img src="/assets/img/icon-home.png" alt="" width="43" height="43"></a>
                <span><a href="/mahasiswa/dashboard.php">Dashboard</a> / <a href="/mahasiswa/riwayat.php" aria-current="page">Pesanan</a></span>
            </nav>
            <div class="rw-title">
                <span class="rw-title__icon" aria-hidden="true">
                    <svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M32 12 3 25.5 32 39 61 25.5z"/>
                        <path d="M15 33v12c0 4.2 7.6 8 17 8s17-3.8 17-8V33"/>
                        <path d="M56 28v14"/>
                    </svg>
                </span>
                <div>
                    <h1><?= $tampilTersembunyi ? "Pesanan Disembunyikan" : "Riwayat Pesanan" ?></h1>
                    <p><?= $tampilTersembunyi ? "Pesanan yang Anda sembunyikan dari riwayat; bisa dipulihkan kapan saja." : "List pesanan Anda" ?></p>
                </div>
            </div>
        </header>

        <section class="rw-card" aria-label="Daftar pesanan">

            <?php if ($flash): ?>
                <div class="alert <?= ($flash["type"] ?? "") === "sukses" ? "alert--success" : "alert--error" ?>" role="<?= ($flash["type"] ?? "") === "sukses" ? "status" : "alert" ?>">
                    <?= e($flash["msg"]) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>
                <div class="alert alert--error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <p class="rw-toggle">
                <?php if ($tampilTersembunyi): ?>
                    <a href="/mahasiswa/riwayat.php">&larr; Kembali ke riwayat</a>
                <?php elseif ($jumlahTersembunyi > 0): ?>
                    <a href="/mahasiswa/riwayat.php?tersembunyi=1">Lihat yang Disembunyikan (<?= $jumlahTersembunyi ?>)</a>
                <?php endif; ?>
            </p>

            <?php if (!$pesanan): ?>

                <!-- Belum ada pesanan sama sekali (logika asli dipertahankan) -->
                <div class="dash-empty rw-empty rw-empty--first">
                    <?php if ($tampilTersembunyi): ?>
                        <p>Belum ada pesanan yang disembunyikan.</p>
                    <?php else: ?>
                        <p>Belum ada pesanan.</p>
                        <p><a href="/mahasiswa/katalog.php"><b>Mulai Belanja &rarr;</b></a></p>
                    <?php endif; ?>
                </div>

            <?php else: ?>

                <div class="pt" data-pt data-pt-mode="client">

                    <!-- Toolbar: pencarian nama pesanan (kiri) + tombol filter "Semua" dengan dropdown status (kanan).
                         Tiap opsi membawa daftar status (data-filter) yang dicocokkan JS dengan data-status pada baris tabel. -->
                    <div class="pt-toolbar">
                        <div class="pt-search">
                            <label class="pt-search__label" for="pt-cari">Nama Pesanan</label>
                            <span class="pt-search__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="100%" height="100%" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/></svg></span>
                            <input class="pt-search__input" type="search" id="pt-cari" name="cari" placeholder="Masukkan nama pesanan.." autocomplete="off" data-pt-search>
                        </div>

                        <div class="pt-filter" data-pt-dropdown>
                            <button type="button" class="pt-filter__btn" id="pt-filter-btn" aria-haspopup="menu" aria-expanded="false" aria-controls="pt-filter-menu" data-pt-trigger>
                                <img src="/assets/img/icon-filter.png" alt="" width="48" height="48">
                                <span data-pt-filter-label>Semua</span>
                                <svg class="pt-filter__caret" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m3 6 5 5 5-5"/></svg>
                            </button>
                            <div class="pt-menu" id="pt-filter-menu" role="menu" aria-labelledby="pt-filter-btn" data-pt-menu>
                                <?php foreach ($opsiFilter as $kunci => [$label, $daftarStatus]): ?>
                                    <?php $pertama = ($kunci === "semua"); ?>
                                    <button type="button" class="pt-menu__item" role="menuitemradio" aria-checked="<?= $pertama ? "true" : "false" ?>"
                                            data-key="<?= e($kunci) ?>" data-filter="<?= e(implode("|", $daftarStatus)) ?>" data-label="<?= e($label) ?>"><?= e($label) ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Pilih Semua (jumlah baris yang tampil) + Hapus Yang Dipilih -->
                    <div class="pt-bar">
                        <label class="pt-select">
                            <input class="pt-check" type="checkbox" data-pt-all>
                            <span>Pilih Semua (<span data-pt-count><?= count($pesanan) ?></span>)</span>
                        </label>
                        <button type="submit" form="form-pt-bulk" class="pt-bulk" data-pt-bulk disabled>
                            <img src="/assets/img/icon-trash.png" alt="" width="40" height="40">
                            <span><?= $tampilTersembunyi ? "Pulihkan" : "Hapus" ?><span class="rw-extra"> Yang Dipilih</span></span>
                        </button>
                    </div>
                    <p class="pt-note" data-pt-note role="status" hidden></p>

                    <p class="rw-sr" data-pt-info role="status"></p>

                    <div class="rw-table-wrap" data-pt-wrap>
                        <table class="rw-table pt-table" data-pt-table>
                            <caption class="rw-sr">Daftar pesanan Anda</caption>
                            <colgroup><col><col><col><col><col><col><col></colgroup>
                            <thead>
                                <tr>
                                    <th scope="col" class="pt-th-check"><span class="pt-sr">Pilih</span></th>
                                    <th scope="col">No. Pesanan</th>
                                    <th scope="col">Tanggal</th>
                                    <th scope="col">Nama Produk</th>
                                    <th scope="col">Harga</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>

                                <!-- ============ MULAI LOOPING PHP ============
                                     Ini looping asli dari backend: foreach ($pesanan as $p).
                                     Satu iterasi = satu <tr>. Kalau looping-mu diganti (while / nama variabel lain),
                                     ganti baris foreach dan endforeach saja; isi <tr> di bawah memakai $p["..."] yang sama
                                     seperti kode lama (id_pesanan, tanggal_pesanan, total_harga, status_pesanan, status_bayar).
                                     data-status WAJIB tetap ada di <tr>: dipakai filter status. data-search = teks yang dicari kolom pencarian,
                                     data-id + checkbox = pilihan "Pilih Semua" / "Hapus Yang Dipilih". -->
                                <?php foreach ($pesanan as $p): ?>
                                    <?php
                                    // Variabel bantu tampilan untuk baris ini
                                    $idPesanan = (int)$p["id_pesanan"];
                                    $urlDetail = "/mahasiswa/pesanan.php?id=" . $idPesanan;   // endpoint detail pesanan (sama dengan kode lama)
                                    $kelas     = $kelasBadge[$p["status_pesanan"]] ?? "off";
                                    $totalItem = (int)$p["total_item"];
                                    $lainnya   = max(0, (int)$p["jenis_produk"] - 1);
                                    // Hanya pesanan Selesai/Dibatalkan yang boleh disembunyikan (lihat sembunyikan_pesanan_mahasiswa.sql).
                                    $bisaSembunyi = $tampilTersembunyi || in_array($p["status_pesanan"], ["Selesai", "Dibatalkan"], true);
                                    ?>
                                    <tr data-href="<?= e($urlDetail) ?>" data-status="<?= e($p["status_pesanan"]) ?>" data-id="<?= $idPesanan ?>" data-search="<?= e(($p["nama_produk"] ?? "") . " #" . $idPesanan) ?>">

                                        <!-- Checkbox pilih baris (kolom paling kiri). Nonaktif bila belum Selesai/Dibatalkan:
                                             pesanan yang masih berjalan tidak boleh disembunyikan dari riwayat. -->
                                        <td class="pt-td-check">
                                            <input class="pt-check" type="checkbox" name="ids[]" form="form-pt-bulk" value="<?= $idPesanan ?>" data-pt-row-check
                                                   aria-label="Pilih pesanan #<?= $idPesanan ?>"<?= $bisaSembunyi ? "" : " disabled title=\"Hanya pesanan Selesai/Dibatalkan yang bisa disembunyikan\"" ?>>
                                        </td>

                                        <!-- No. Pesanan: ID pesanan, tautan ke detail -->
                                        <td data-label="No. Pesanan">
                                            <a class="rw-no" href="<?= e($urlDetail) ?>">#<?= $idPesanan ?></a>
                                        </td>

                                        <!-- Tanggal -->
                                        <td data-label="Tanggal" class="is-num"><?= e(substr($p["tanggal_pesanan"], 0, 16)) ?></td>

                                        <!-- Nama Produk (dulu kolom "Item"): nama produk pertama + "+N lainnya"; jumlah barang tampil kecil bila lebih dari 1 -->
                                        <td data-label="Nama Produk">
                                            <span class="rw-prod">
                                                <?= e($p["nama_produk"] ?? "-") ?>
                                                <?php if ($lainnya > 0): ?><span class="rw-more">+<?= $lainnya ?> lainnya</span><?php endif; ?>
                                                <?php if ($totalItem > 1): ?><small><?= $totalItem ?> item</small><?php endif; ?>
                                            </span>
                                        </td>

                                        <!-- Harga (dulu kolom "Total"): format Rupiah sama dengan kode lama -->
                                        <td data-label="Harga" class="is-num"><span class="rw-price">Rp <?= number_format((float)$p["total_harga"], 0, ",", ".") ?></span></td>

                                        <!-- Status: badge pil berwarna + keterangan status pembayaran (dari status_bayar) -->
                                        <td data-label="Status">
                                            <div class="rw-state">
                                                <span class="rw-badge rw-badge--<?= $kelas ?>"><?= e($p["status_pesanan"]) ?></span>
                                                <?php if (!empty($p["status_bayar"])): ?>
                                                    <small class="rw-pay">Pembayaran: <?= e($p["status_bayar"]) ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <!-- Aksi (kolom baru): tombol Detail ke pesanan.php?id=... -->
                                        <td data-label="Aksi">
                                            <a class="rw-btn" href="<?= e($urlDetail) ?>" aria-label="Lihat detail pesanan #<?= $idPesanan ?>">
                                                <svg aria-hidden="true" focusable="false"><use href="#ic-detail"/></svg>
                                                Detail
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <!-- ============ AKHIR LOOPING PHP ============ -->

                            </tbody>
                        </table>
                    </div>

                    <!-- Muncul (diatur JS) bila pencarian/filter tidak menemukan pesanan -->
                    <div class="dash-empty rw-empty" data-pt-empty hidden>
                        <p data-pt-empty-text>Tidak ada pesanan.</p>
                        <p><button type="button" class="rw-link" data-pt-reset>Tampilkan semua pesanan</button></p>
                    </div>

                    <!-- Checkbox baris memakai atribut form="form-pt-bulk"; "Hapus"/"Pulihkan Yang Dipilih" mengirim form ini. -->
                    <?php
                    $konfirmBulkRw = $tampilTersembunyi
                        ? "Pulihkan pesanan yang dipilih ke riwayat?"
                        : "Sembunyikan pesanan yang dipilih dari riwayat? Bisa dipulihkan lagi kapan saja.";
                    ?>
                    <form id="form-pt-bulk" method="POST" hidden data-konfirmasi="<?= e($konfirmBulkRw) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="<?= $tampilTersembunyi ? "pulihkan_terpilih" : "sembunyikan_terpilih" ?>">
                    </form>
                </div>

            <?php endif; ?>

        </section>
    </div>
</main>

<?php require __DIR__ . "/../includes/footer.php"; ?>

<?php require __DIR__ . "/../includes/modal-konfirmasi.php"; ?>
</body>
</html>