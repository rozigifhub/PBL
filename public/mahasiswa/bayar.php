<?php

/**
 * Bayar pesanan: buat transaksi Snap sesuai kondisi pesanan.
 *
 *  - 'Menunggu Pembayaran' + persentase_dp > 0 → bayar DP (gross = persen × total)
 *  - 'Menunggu Pembayaran' + tanpa DP          → bayar penuh
 *  - 'DP Lunas' / 'Menunggu Pelunasan'         → bayar pelunasan (gross = sisa tagihan)
 *
 * PIN DOMPET: memakai saldo dompet wajib memasukkan PIN (name="pin"); diverifikasi di server
 * oleh dompet_bayar_pesanan(). Belum punya PIN → opsi saldo dinonaktifkan + tautan buat PIN.
 */

require_once __DIR__ . "/../../config/functions.php";
app_session_start();
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/midtrans.php";
require_once __DIR__ . "/../../config/dompet.php";
require_mahasiswa();

$id = (int)($_GET["id"] ?? 0);

// Pesanan harus ada dan milik sendiri
$stmt = $pdo->prepare("
    SELECT id_pesanan, total_harga, status_pesanan, persentase_dp
    FROM pesanan
    WHERE id_pesanan = :id AND id_akun = :id_akun
");
$stmt->execute([":id" => $id, ":id_akun" => $_SESSION["id_akun"]]);
$pesanan = $stmt->fetch();

if ($pesanan === false) {
    redirect("/mahasiswa/riwayat.php");
}

$status   = $pesanan["status_pesanan"];
$total    = (float)$pesanan["total_harga"];
$persenDp = (int)$pesanan["persentase_dp"];

// Total yang sudah berhasil dibayar (attempt dengan status Berhasil)
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(jumlah_bayar), 0)
    FROM pembayaran
    WHERE id_pesanan = :id AND status_bayar = 'Berhasil'
");
$stmt->execute([":id" => $id]);
$terbayar = (float)$stmt->fetchColumn();

if ($status === "Menunggu Pembayaran" || $status === "Menunggu DP") {
    $jenis = $persenDp > 0 ? "DP" : "Full Payment";
    $gross = $persenDp > 0 ? $total * $persenDp / 100 : $total;
} elseif ($status === "DP Lunas" || $status === "Menunggu Pelunasan") {
    $jenis = "Pelunasan";
    $gross = $total - $terbayar;
} else {
    set_flash("gagal", "Pesanan ini tidak dapat dibayar (status: {$status}).");
    redirect("/mahasiswa/pesanan.php?id=" . $id);
}

if ($gross <= 0) {
    set_flash("gagal", "Tidak ada tagihan yang perlu dibayar.");
    redirect("/mahasiswa/pesanan.php?id=" . $id);
}

// 1. Otomatis kedaluwarsakan attempt 'Menunggu' yang sudah lewat 60 menit (masa berlaku Snap).
//    Trigger trg_pembayaran_kembalikan_saldo otomatis mengembalikan saldo tertahan ke dompet.
try {
    $stmt = $pdo->prepare("
        UPDATE pembayaran
        SET status_bayar = 'Kedaluwarsa'
        WHERE id_pesanan = :id
          AND status_bayar = 'Menunggu'
          AND tanggal_pembayaran < now() - INTERVAL '60 minutes'
        RETURNING order_id
    ");
    $stmt->execute([":id" => $id]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $oidExp) {
        midtrans_batalkan((string)$oidExp);
    }
} catch (PDOException $e) {
    error_log("Auto-expire pembayaran pesanan #{$id} gagal: " . $e->getMessage());
}

// 2. Aksi batalkan percobaan pembayaran yang masih 'Menunggu' (Opsi A):
//    tandai Gagal → trigger langsung mengembalikan saldo_dipakai ke dompet + tutup link Midtrans.
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "batal_pending") {
    if (!csrf_validate()) {
        set_flash("gagal", "Sesi tidak valid. Silakan coba lagi.");
        redirect("/mahasiswa/bayar.php?id=" . $id);
    }

    $orderIdsTutup = [];
    $saldoKembali  = 0.0;
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            UPDATE pembayaran
            SET status_bayar = 'Gagal'
            WHERE id_pesanan = :id AND status_bayar = 'Menunggu'
            RETURNING order_id, saldo_dipakai
        ");
        $stmt->execute([":id" => $id]);
        foreach ($stmt->fetchAll() as $rowBatal) {
            $orderIdsTutup[] = (string)$rowBatal["order_id"];
            $saldoKembali   += (float)$rowBatal["saldo_dipakai"];
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Batalkan pembayaran pending pesanan #{$id} gagal: " . $e->getMessage());
        set_flash("gagal", "Gagal membatalkan percobaan pembayaran sebelumnya. Coba lagi.");
        redirect("/mahasiswa/bayar.php?id=" . $id);
    }

    foreach ($orderIdsTutup as $oid) {
        midtrans_batalkan($oid);
    }

    if ($saldoKembali > 0) {
        set_flash(
            "sukses",
            "Percobaan pembayaran sebelumnya dibatalkan. Saldo Rp "
            . number_format($saldoKembali, 0, ",", ".")
            . " telah dikembalikan ke dompet Anda."
        );
    } else {
        set_flash("sukses", "Percobaan pembayaran sebelumnya dibatalkan. Silakan pilih metode pembayaran kembali.");
    }
    redirect("/mahasiswa/bayar.php?id=" . $id);
}

// 3. Cek apakah masih ada percobaan pembayaran 'Menunggu' yang aktif.
//    Mencegah saldo terpotong ganda dan tagihan terulang dari awal.
$stmt = $pdo->prepare("
    SELECT id_pembayaran, order_id, jumlah_bayar, saldo_dipakai,
           payment_url, jenis_pembayaran, tanggal_pembayaran
    FROM pembayaran
    WHERE id_pesanan = :id AND status_bayar = 'Menunggu'
    ORDER BY id_pembayaran DESC
    LIMIT 1
");
$stmt->execute([":id" => $id]);
$pending = $stmt->fetch();

if ($pending !== false) {
    // Tolak POST bayar baru selama attempt lama belum dilanjutkan atau dibatalkan
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        redirect("/mahasiswa/bayar.php?id=" . $id);
    }

    $pendingJumlah = (float)$pending["jumlah_bayar"];
    $pendingSaldo  = (float)$pending["saldo_dipakai"];
    $sisaMidtrans  = max(0.0, $pendingJumlah - $pendingSaldo);
    $pendingJenis  = (string)$pending["jenis_pembayaran"];
    $pendingUrl    = (string)($pending["payment_url"] ?? "");
    $flash         = take_flash();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . "/../includes/favicon.php"; ?>
    <title>Lanjutkan Pembayaran #<?= $id ?> - Merchandise Kampus</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=<?= @filemtime(__DIR__ . "/../assets/css/style.css") ?>">
    <link rel="stylesheet" href="/assets/css/navbar-mahasiswa.css?v=<?= @filemtime(__DIR__ . "/../assets/css/navbar-mahasiswa.css") ?>">
    <link rel="stylesheet" href="/assets/css/bayar.css?v=<?= @filemtime(__DIR__ . "/../assets/css/bayar.css") ?>">
    <link rel="stylesheet" href="/assets/css/footer.css?v=<?= @filemtime(__DIR__ . "/../assets/css/footer.css") ?>">
    <style>
        .by-pending-box { background: var(--by-pick); border-radius: 1.2rem; padding: 1.6rem 2rem; margin-bottom: 1.6rem; font-size: 1.35rem; line-height: 1.6; }
        .by-pending-box p { margin: 0 0 .5rem; }
        .by-pending-box p:last-child { margin-bottom: 0; }
        .by-pending-actions { display: flex; flex-wrap: wrap; gap: 1rem; justify-content: space-between; align-items: center; margin-top: 1.2rem; }
        .by-submit--link { text-decoration: none; }
        .by-cancel-btn { display: inline-flex; align-items: center; justify-content: center; height: 4.25rem; padding: 0 1.6rem; border: .14rem solid #c0392b; border-radius: .5rem; background: transparent; color: #c0392b; font: 600 1.35rem var(--font); cursor: pointer; transition: all .2s ease; }
        .by-cancel-btn:hover { background: #c0392b; color: #fff; }
        @media (max-width: 760px) { .by-cancel-btn { width: 100%; } }
    </style>
</head>
<body class="bg-mhs">
<?php
$mhsActive = "";
require __DIR__ . "/../includes/navbar.php";
?>
<main class="by">
<div class="by__inner">

    <header class="by-head">
        <nav class="by-crumb" aria-label="Breadcrumb">
            <a class="by-crumb__home" href="/mahasiswa/dashboard.php" aria-label="Dashboard"><img src="/assets/img/icon-home.png" alt="" width="43" height="43"></a>
            <span>
                <a href="/mahasiswa/dashboard.php">Dashboard</a> /
                <a href="/mahasiswa/riwayat.php">Riwayat Pesanan</a> /
                <a href="/mahasiswa/pesanan.php?id=<?= $id ?>">Detail Pesanan</a> /
                <span aria-current="page">Pembayaran Menunggu</span>
            </span>
        </nav>
        <div class="by-title">
            <span class="by-title__icon" aria-hidden="true"><img src="/assets/img/dompet-ic-wallet-white.png" alt=""></span>
            <div>
                <h1>Pesanan #<?= $id ?></h1>
                <p>Ada pembayaran yang belum diselesaikan untuk Pesanan #<?= $id ?></p>
            </div>
        </div>
    </header>

    <section class="by-card" aria-labelledby="by-t-pending">
        <h2 class="by-card__title" id="by-t-pending">
            <img src="/assets/img/dompet-ic-card-blue.png" alt="">
            Lanjutkan atau Batalkan Pembayaran
        </h2>

        <div class="by-body">
            <?php if ($flash): ?>
                <div class="alert <?= ($flash["type"] ?? "") === "sukses" ? "alert--success" : "alert--error" ?>" role="<?= ($flash["type"] ?? "") === "sukses" ? "status" : "alert" ?>" style="margin-bottom:1.2rem">
                    <?= e($flash["msg"]) ?>
                </div>
            <?php endif; ?>

            <p class="by-tagihan"><span>Sisa di Midtrans: <b>Rp <?= number_format($sisaMidtrans, 0, ",", ".") ?></b></span></p>

            <div class="by-pending-box">
                <p>Total tagihan (<?= e($pendingJenis) ?>): <b>Rp <?= number_format($pendingJumlah, 0, ",", ".") ?></b></p>
                <?php if ($pendingSaldo > 0): ?>
                    <p>Saldo dompet yang sudah ditahan: <b>Rp <?= number_format($pendingSaldo, 0, ",", ".") ?></b></p>
                    <p>Jika Anda ingin mengubah metode pembayaran atau membayar ulang dari awal, batalkan percobaan sebelumnya terlebih dahulu — saldo <b>Rp <?= number_format($pendingSaldo, 0, ",", ".") ?></b> akan langsung kembali ke dompet Anda.</p>
                <?php else: ?>
                    <p>Anda sudah memiliki tautan pembayaran Midtrans yang masih aktif. Lanjutkan pembayaran pada tautan tersebut atau batalkan untuk membuat pembayaran baru.</p>
                <?php endif; ?>
            </div>

            <div class="by-pending-actions">
                <?php
                $konfirmBatal = json_encode(
                    $pendingSaldo > 0
                        ? "Batalkan percobaan pembayaran ini? Saldo Rp " . number_format($pendingSaldo, 0, ",", ".") . " akan dikembalikan ke dompet Anda."
                        : "Batalkan percobaan pembayaran sebelumnya?",
                    JSON_UNESCAPED_UNICODE
                );
                ?>
                <form method="POST" onsubmit="return confirm(<?= e($konfirmBatal) ?>)">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="batal_pending">
                    <button type="submit" class="by-cancel-btn">Batalkan Percobaan Sebelumnya</button>
                </form>

                <?php if ($pendingUrl !== ""): ?>
                    <a class="by-submit by-submit--link" href="<?= e($pendingUrl) ?>">
                        <img src="/assets/img/dompet-ic-card-white.png" alt="">
                        <span>Lanjutkan Bayar Sisa Rp <?= number_format($sisaMidtrans, 0, ",", ".") ?></span>
                        <svg viewBox="0 0 26 16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 8h22M17 2l7 6-7 6"/></svg>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>

</div>
</main>

<?php require __DIR__ . "/../includes/footer.php"; ?>
</body>
</html>
    <?php
    exit;
}

$saldo    = dompet_saldo($pdo, (int)$_SESSION["id_akun"]);
$punyaPin = dompet_punya_pin($pdo, (int)$_SESSION["id_akun"]);
$flash    = take_flash();

// Ada saldo dan pilihan belum dibuat → tanya dulu (GET); tanpa saldo langsung ke Midtrans
if ($saldo > 0 && $_SERVER["REQUEST_METHOD"] !== "POST") {
    $pakai = min($saldo, $gross);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . "/../includes/favicon.php"; ?>
    <title>Bayar Pesanan #<?= $id ?> - Merchandise Kampus</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=<?= @filemtime(__DIR__ . "/../assets/css/style.css") ?>">
    <link rel="stylesheet" href="/assets/css/navbar-mahasiswa.css?v=<?= @filemtime(__DIR__ . "/../assets/css/navbar-mahasiswa.css") ?>">
    <link rel="stylesheet" href="/assets/css/bayar.css?v=<?= @filemtime(__DIR__ . "/../assets/css/bayar.css") ?>">
    <link rel="stylesheet" href="/assets/css/footer.css?v=<?= @filemtime(__DIR__ . "/../assets/css/footer.css") ?>">
</head>
<body class="bg-mhs">
<?php
$mhsActive = "";
require __DIR__ . "/../includes/navbar.php";

// TAMPILAN SAJA: teks judul menyesuaikan jenis tagihan ($jenis dari logika di atas, tidak diubah).
// Urutan: [teks breadcrumb terakhir, sub-judul, judul kartu]
$teks = [
    "Pelunasan"    => ["Pelunasan DP",  "Pelunasan DP dari Pesanan #",  "Metode Pelunasan"],
    "DP"           => ["Pembayaran DP", "Pembayaran DP dari Pesanan #", "Metode Pembayaran"],
    "Full Payment" => ["Pembayaran",    "Pembayaran penuh Pesanan #",   "Metode Pembayaran"],
][$jenis];
?>
<main class="by">
<div class="by__inner">

    <!-- ===== KEPALA HALAMAN: breadcrumb + ikon dompet oranye + judul + sub-judul ===== -->
    <header class="by-head">
        <nav class="by-crumb" aria-label="Breadcrumb">
            <a class="by-crumb__home" href="/mahasiswa/dashboard.php" aria-label="Dashboard"><img src="/assets/img/icon-home.png" alt="" width="43" height="43"></a>
            <span>
                <a href="/mahasiswa/dashboard.php">Dashboard</a> /
                <a href="/mahasiswa/riwayat.php">Riwayat Pesanan</a> /
                <!-- Pengganti tautan lama "← Kembali ke Pesanan" -->
                <a href="/mahasiswa/pesanan.php?id=<?= $id ?>">Detail Pesanan</a> /
                <span aria-current="page"><?= e($teks[0]) ?></span>
            </span>
        </nav>
        <div class="by-title">
            <span class="by-title__icon" aria-hidden="true"><img src="/assets/img/dompet-ic-wallet-white.png" alt=""></span>
            <div>
                <!-- PHP: ID PESANAN ($id) -->
                <h1>Pesanan #<?= $id ?></h1>
                <p><?= e($teks[1]) ?><?= $id ?></p>
            </div>
        </div>
    </header>

    <!-- ===== KARTU METODE PELUNASAN ===== -->
    <section class="by-card" aria-labelledby="by-t-metode">
        <h2 class="by-card__title" id="by-t-metode">
            <img src="/assets/img/dompet-ic-card-blue.png" alt="">
            <?= e($teks[2]) ?>
        </h2>

        <div class="by-body">
            <?php if ($flash): ?>
                <div class="alert <?= ($flash["type"] ?? "") === "sukses" ? "alert--success" : "alert--error" ?>" role="<?= ($flash["type"] ?? "") === "sukses" ? "status" : "alert" ?>" style="margin-bottom:1.2rem">
                    <?= e($flash["msg"]) ?>
                </div>
            <?php endif; ?>
            <!-- PHP: NOMINAL TAGIHAN ($jenis & $gross dari logika di atas) -->
            <p class="by-tagihan"><span>Tagihan (<?= e($jenis) ?>): <b>Rp <?= number_format($gross, 0, ",", ".") ?></b></span></p>

            <!-- FORM ASLI: method POST, csrf_token, name "pakai_saldo" TIDAK diubah -->
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="by-opts">
                    <!-- PHP: PAKAI SALDO DOMPET (name="pakai_saldo" value="1", terpilih bawaan seperti checkbox lama) -->
                    <div class="by-opt">
                        <input class="by-opt__input" type="radio" id="bayar-saldo" name="pakai_saldo" value="1"<?= $punyaPin ? " checked" : " disabled" ?>>
                        <label class="by-opt__row" for="bayar-saldo">
                            <span class="by-opt__mark" aria-hidden="true"></span>
                            <span>
                                Gunakan saldo dompet (tersedia Rp <?= number_format($saldo, 0, ",", ".") ?>)
                                <small class="by-opt__note">
                                    <?php if ($saldo >= $gross): ?>
                                        Saldo cukup — tagihan lunas dari dompet tanpa pembayaran online.
                                    <?php else: ?>
                                        Saldo Rp <?= number_format($pakai, 0, ",", ".") ?> dipakai, sisa
                                        Rp <?= number_format($gross - $pakai, 0, ",", ".") ?> dibayar lewat Midtrans.
                                    <?php endif; ?>
                                    <?php if (!$punyaPin): ?>
                                        <br><b>Buat PIN dompet dulu untuk memakai saldo:</b> <a href="/mahasiswa/dompet.php">Buat PIN sekarang</a>.
                                    <?php endif; ?>
                                </small>
                            </span>
                        </label>
                    </div>

                    <!-- BAYAR LANGSUNG (QRIS via Midtrans): value="0" → di PHP !empty("0") = false,
                         sehingga dompet_bayar_pesanan(...) menerima false (saldo tidak dipakai) -->
                    <div class="by-opt">
                        <input class="by-opt__input" type="radio" id="bayar-qris" name="pakai_saldo" value="0"<?= $punyaPin ? "" : " checked" ?>>
                        <label class="by-opt__row" for="bayar-qris">
                            <span class="by-opt__mark" aria-hidden="true"></span>
                            <span>Bayar langsung menggunakan Qris</span>
                        </label>
                    </div>
                </div>

                <?php if ($punyaPin): ?>
                    <!-- PIN DOMPET: tampil hanya saat opsi saldo dipilih (JS di bawah); server tetap memverifikasi -->
                    <div class="by-pin" id="by-pin-wrap">
                        <label class="by-pin__label" for="by-pin">PIN dompet (<?= PIN_PANJANG ?> digit)</label>
                        <input class="by-pin__input" type="password" id="by-pin" name="pin" inputmode="numeric"
                               pattern="[0-9]{<?= PIN_PANJANG ?>}" maxlength="<?= PIN_PANJANG ?>" autocomplete="off" placeholder="••••••" required>
                        <small class="by-opt__note">Masukkan PIN untuk memakai saldo dompet.</small>
                    </div>
                    <script>
                    (function () {
                        var saldo = document.getElementById("bayar-saldo"), qris = document.getElementById("bayar-qris");
                        var wrap = document.getElementById("by-pin-wrap"), pin = document.getElementById("by-pin");
                        function sync() { var on = saldo.checked; wrap.hidden = !on; pin.disabled = !on; pin.required = on; }
                        saldo.addEventListener("change", sync); qris.addEventListener("change", sync); sync();
                    })();
                    </script>
                <?php endif; ?>

                <div class="by-actions">
                    <button type="submit" class="by-submit">
                        <img src="/assets/img/dompet-ic-card-white.png" alt="">
                        <span>Lanjut Bayar</span>
                        <svg viewBox="0 0 26 16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 8h22M17 2l7 6-7 6"/></svg>
                    </button>
                </div>
            </form>
        </div>
    </section>

</div>
</main>

<?php require __DIR__ . "/../includes/footer.php"; ?>
</body>
</html>
    <?php
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && !csrf_validate()) {
    set_flash("gagal", "Sesi tidak valid. Silakan coba lagi.");
    redirect("/mahasiswa/pesanan.php?id=" . $id);
}

[$ok, $tipe, $hasil] = dompet_bayar_pesanan(
    $pdo, $id, $gross, $jenis,
    $_SERVER["REQUEST_METHOD"] === "POST" && !empty($_POST["pakai_saldo"]),
    (string)($_POST["pin"] ?? "")
);

// PIN salah / terkunci / belum dibuat → kembali ke pilihan metode dengan pesan
if (!$ok && $tipe === "pin") {
    set_flash("gagal", $hasil);
    redirect("/mahasiswa/bayar.php?id=" . $id);
}

if (!$ok) {
    set_flash("gagal", $hasil);
    redirect("/mahasiswa/pesanan.php?id=" . $id);
}

if ($tipe === "lunas") {
    refresh_mv_rekap($pdo);
    set_flash("sukses", "Pembayaran berhasil dari saldo dompet.");
    redirect("/mahasiswa/pesanan.php?id=" . $id);
}

// Lompat ke halaman pembayaran Midtrans
redirect($hasil);