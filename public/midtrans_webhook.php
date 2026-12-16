<?php

/**
 * Webhook Payment Notification Midtrans (HTTP POST JSON).
 *
 * Daftarkan URL ini di dashboard Midtrans:
 *   Settings > Configuration > Payment Notification URL
 *   contoh: http://202.155.16.144/midtrans_webhook.php
 *
 * Keamanan: verifikasi signature_key =
 *   sha512(order_id + status_code + gross_amount + server_key)
 * Tanpa signature valid, notifikasi diabaikan (403).
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/functions.php";
require_once __DIR__ . "/../config/midtrans.php";

// Identitas aktor untuk audit trail trigger
$pdo->exec("SET app.aktor = 'midtrans'");
// Koneksi database bersifat persisten: jangan biarkan identitas ini menempel ke request lain
register_shutdown_function(static function () use ($pdo): void {
    try {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->exec("RESET app.aktor");
    } catch (Throwable $e) {
        error_log("Webhook: gagal reset app.aktor: " . $e->getMessage());
    }
});

$notif = json_decode(file_get_contents("php://input"), true);

if (!is_array($notif)) {
    http_response_code(400);
    exit;
}

$order_id     = (string)($notif["order_id"] ?? "");
$status_code  = (string)($notif["status_code"] ?? "");
$gross_amount = (string)($notif["gross_amount"] ?? "");
$signature    = (string)($notif["signature_key"] ?? "");
$transaction  = (string)($notif["transaction_status"] ?? "");
$fraud        = (string)($notif["fraud_status"] ?? "");
$transactionId= (string)($notif["transaction_id"] ?? "");

// 1. Verifikasi tanda tangan
$diharapkan = hash("sha512", $order_id . $status_code . $gross_amount . $_ENV["MIDTRANS_SERVER_KEY"]);
if ($order_id === "" || !hash_equals($diharapkan, $signature)) {
    error_log("Webhook Midtrans: signature tidak valid untuk {$order_id}");
    http_response_code(403);
    exit;
}

// 1b. Top up dompet (order_id berawalan TOPUP-) ditangani terpisah
if (str_starts_with($order_id, "TOPUP-")) {
    $statusTopup = midtrans_petakan_status($transaction, $fraud);

    $stmt = $pdo->prepare("SELECT 1 FROM topup_dompet WHERE order_id = :order_id");
    $stmt->execute([":order_id" => $order_id]);
    if ($stmt->fetchColumn() === false) {
        echo json_encode(["status" => "ignored", "reason" => "order_id tidak dikenal"]);
        exit;
    }

    if ($statusTopup === "Berhasil") {
        // Idempotent: notifikasi ganda tidak menambah saldo dua kali
        $stmt = $pdo->prepare("SELECT fn_topup_berhasil(:order_id)");
        $stmt->execute([":order_id" => $order_id]);
    } elseif ($statusTopup !== "Menunggu") {
        $stmt = $pdo->prepare("
            UPDATE topup_dompet SET status = :status
            WHERE order_id = :order_id AND status = 'Menunggu'
        ");
        $stmt->execute([":status" => $statusTopup, ":order_id" => $order_id]);
    }

    error_log("Webhook Midtrans: {$order_id} → {$transaction} ({$statusTopup})");
    echo json_encode(["status" => "ok"]);
    exit;
}

// 2–5. Kunci baris attempt & perbarui dalam satu transaksi agar:
//   - Attempt yang sudah Gagal/Kedaluwarsa (saldonya sudah kembali) TIDAK PERNAH
//     bisa ditimpa menjadi 'Berhasil' (mencegah celah over-refund / infinite money).
//   - Bila attempt ini berhasil, attempt 'Menunggu' lain di pesanan yang sama
//     otomatis diubah ke 'Gagal' sehingga saldo tertahannya kembali seketika.
$berhasilBaru = false;
$pdo->beginTransaction();

$stmt = $pdo->prepare("
    SELECT id_pesanan, jenis_pembayaran, status_bayar, saldo_dipakai
    FROM pembayaran
    WHERE order_id = :order_id
    FOR UPDATE
");
$stmt->execute([":order_id" => $order_id]);
$baris = $stmt->fetch();

if ($baris === false) {
    $pdo->rollBack();
    // Balas 200 agar Midtrans tidak terus-menerus mengulang notifikasi
    echo json_encode(["status" => "ignored", "reason" => "order_id tidak dikenal"]);
    exit;
}

$idPesanan  = (int)$baris["id_pesanan"];
$jenis      = (string)$baris["jenis_pembayaran"];
$statusLama = (string)$baris["status_bayar"];

// 3. Petakan status Midtrans → status_bayar kita
$statusBayar = midtrans_petakan_status($transaction, $fraud);

// Metode pembayaran asli yang dipilih pengguna (gopay, bank_transfer, qris, ...)
$paymentType = (string)($notif["payment_type"] ?? "");

// Hanya attempt berstatus 'Menunggu' yang boleh berubah status.
if ($statusLama !== "Menunggu") {
    $pdo->rollBack();
    if ($statusBayar === "Berhasil" && $statusLama !== "Berhasil") {
        error_log(
            "PERINGATAN Webhook Midtrans: {$order_id} (pesanan #{$idPesanan}) sudah berstatus {$statusLama} "
            . "(saldo_dipakai={$baris["saldo_dipakai"]} sudah dikembalikan), abaikan notifikasi {$transaction} (tid={$transactionId})"
        );
    } else {
        error_log("Webhook Midtrans diabaikan: {$order_id} sudah {$statusLama} (notif: {$transaction})");
    }
    echo json_encode(["status" => "ignored", "reason" => "sudah final"]);
    exit;
}

// 4. Perbarui attempt pembayaran (tetap mensyaratkan status_bayar = 'Menunggu')
$stmt = $pdo->prepare("
    UPDATE pembayaran
    SET status_bayar      = :status,
        transaction_id    = :tid,
        metode_pembayaran = :metode,
        dibayar_pada      = CASE WHEN :status_cek = 'Berhasil' THEN COALESCE(dibayar_pada, now()) ELSE dibayar_pada END
    WHERE order_id = :order_id
      AND status_bayar = 'Menunggu'
");
$stmt->execute([
    ":status"     => $statusBayar,
    ":status_cek" => $statusBayar,
    ":tid"        => $transactionId,
    ":metode"     => $paymentType !== "" ? $paymentType : "Midtrans Snap",
    ":order_id"   => $order_id,
]);

// 5. Pembayaran berhasil → tutup attempt Menunggu lain (bila ada) + perbarui status pesanan
if ($statusBayar === "Berhasil" && $stmt->rowCount() > 0) {
    $stmtLain = $pdo->prepare("
        UPDATE pembayaran
        SET status_bayar = 'Gagal'
        WHERE id_pesanan = :id
          AND status_bayar = 'Menunggu'
          AND order_id <> :order_id
    ");
    $stmtLain->execute([":id" => $idPesanan, ":order_id" => $order_id]);

    $statusPesananBaru = $jenis === "DP" ? "DP Lunas" : "Lunas";
    $stmtPes = $pdo->prepare("
        UPDATE pesanan
        SET status_pesanan = :status
        WHERE id_pesanan = :id
          AND status_pesanan IN
              ('Menunggu Pembayaran', 'Menunggu DP', 'DP Lunas', 'Menunggu Pelunasan')
    ");
    $stmtPes->execute([":status" => $statusPesananBaru, ":id" => $idPesanan]);
    $berhasilBaru = true;
}

$pdo->commit();

if ($berhasilBaru) {
    // Statistik penjualan berubah → segarkan rekap (setelah commit)
    refresh_mv_rekap($pdo);
}

error_log("Webhook Midtrans: {$order_id} → {$transaction} ({$statusBayar})");

echo json_encode(["status" => "ok"]);
