<?php

/**
 * Integrasi Midtrans Snap (fase 4).
 *
 * Konfigurasi .env:
 *   MIDTRANS_SERVER_KEY    (SB-Mid-server-... untuk sandbox)
 *   MIDTRANS_CLIENT_KEY    (SB-Mid-client-...)
 *   MIDTRANS_IS_PRODUCTION (false = sandbox, true = produksi)
 *
 * CATATAN JARINGAN: seluruh request keluar DIPAKSA lewat IPv4
 * (CURLOPT_IPRESOLVE_V4) karena whitelist server hanya menyediakan
 * satu IP IPv4.
 */

const MIDTRANS_STATUS_MAP = [
    "capture"   => "Berhasil",   // kartu; cek fraud_status
    "settlement"=> "Berhasil",
    "deny"      => "Gagal",
    "cancel"    => "Gagal",
    "expire"    => "Kedaluwarsa",
    "pending"   => "Menunggu",
];

function midtrans_terkonfigurasi(): bool
{
    return !empty($_ENV["MIDTRANS_SERVER_KEY"]);
}

function midtrans_base_url(): string
{
    $produksi = strtolower($_ENV["MIDTRANS_IS_PRODUCTION"] ?? "false") === "true";
    return $produksi ? "https://app.midtrans.com" : "https://app.sandbox.midtrans.com";
}

/** Base URL untuk Core API (/v2/...) — berbeda host dari Snap. */
function midtrans_api_base_url(): string
{
    $produksi = strtolower($_ENV["MIDTRANS_IS_PRODUCTION"] ?? "false") === "true";
    return $produksi ? "https://api.midtrans.com" : "https://api.sandbox.midtrans.com";
}

/** Petakan transaction_status + fraud_status Midtrans ke status_bayar kita. */
function midtrans_petakan_status(string $transactionStatus, string $fraudStatus): string
{
    if ($transactionStatus === "capture") {
        return $fraudStatus === "challenge" ? "Menunggu" : "Berhasil";
    }
    return MIDTRANS_STATUS_MAP[$transactionStatus] ?? "Menunggu";
}

/**
 * Request HTTP ke Midtrans (cURL, dipaksa IPv4).
 * Path /snap/... memakai host Snap, path lain (mis. /v2/...) memakai host API.
 * Return: [kode_http, body_array]
 */
function midtrans_request(string $method, string $path, ?array $jsonBody = null): array
{
    $base = str_starts_with($path, "/snap/") ? midtrans_base_url() : midtrans_api_base_url();
    $ch   = curl_init($base . $path);

    $headers = [
        "accept: application/json",
        "authorization: Basic " . base64_encode($_ENV["MIDTRANS_SERVER_KEY"] . ":"),
    ];
    if ($jsonBody !== null) {
        $headers[] = "content-type: application/json";
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($jsonBody));
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4, // paksa IPv4
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 30,
    ]);

    $body = curl_exec($ch);
    $kode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        return [0, ["error_message" => "Koneksi ke Midtrans gagal: " . $err]];
    }

    $data = json_decode($body, true);
    return [$kode, is_array($data) ? $data : ["raw" => $body]];
}

/**
 * Buat transaksi Snap untuk satu tagihan + catat attempt ke tabel pembayaran.
 * Setiap attempt = satu baris pembayaran (order_id unik per attempt).
 *
 * $jenis: 'Full Payment' | 'DP' | 'Pelunasan'
 * $saldoPakai: porsi tagihan yang dibayar dari dompet (0 = seluruhnya via Midtrans).
 *   Midtrans hanya menagih ($gross - $saldoPakai); saldo ditahan oleh fn_bayar_dompet
 *   dan kembali otomatis bila attempt gagal/kedaluwarsa (database/dompet.sql).
 * Return: [ok(bool), payment_url | pesan error]
 */
function midtrans_buat_pembayaran(PDO $pdo, int $idPesanan, float $gross, string $jenis, float $saldoPakai = 0.0): array
{
    if (!midtrans_terkonfigurasi()) {
        return [false, "Pembayaran online belum dikonfigurasi di server."];
    }

    // Data customer (email/nama dari database, bukan session)
    $stmt = $pdo->prepare("
        SELECT a.email, COALESCE(m.nama, a.username) AS nama
        FROM akun_login a
        LEFT JOIN mahasiswa m ON m.id_akun = a.id_akun
        WHERE a.id_akun = :id
    ");
    $stmt->execute([":id" => $_SESSION["id_akun"]]);
    $cust = $stmt->fetch() ?: ["email" => "", "nama" => "Pelanggan"];

    $orderId = "PBL-" . str_pad((string)$idPesanan, 5, "0", STR_PAD_LEFT) . "-" . time();

    $customer = [
        "first_name" => $cust["nama"] ?: ($_SESSION["username"] ?? "Pelanggan"),
    ];
    if (!empty($cust["email"])) {
        $customer["email"] = $cust["email"];
    }

    $payload = [
        "transaction_details" => [
            "order_id"     => $orderId,
            "gross_amount" => number_format($gross - $saldoPakai, 2, ".", ""),
        ],
        "customer_details" => $customer,
    ];

    // Setelah selesai/pending/gagal, kembalikan pengguna ke halaman pesanan.
    // Midtrans menambahkan parameter order_id & transaction_status — aman diabaikan.
    if (!empty($_ENV["APP_URL"])) {
        $kembali = rtrim($_ENV["APP_URL"], "/") . "/mahasiswa/pesanan.php?id=" . $idPesanan;
        $payload["callbacks"] = [
            "finish"   => $kembali,
            "unfinish" => $kembali,
            "error"    => $kembali,
        ];
    }

    // Link pembayaran otomatis kedaluwarsa dalam 60 menit
    $payload["expiry"] = [
        "unit"     => "minutes",
        "duration" => 60,
    ];

    [$kode, $data] = midtrans_request("POST", "/snap/v1/transactions", $payload);

    if ($kode !== 201 || empty($data["redirect_url"])) {
        error_log("Midtrans Snap gagal (HTTP {$kode}): " . json_encode($data));
        return [false, "Gagal membuat transaksi pembayaran. Coba beberapa saat lagi."];
    }

    // Sebagian dibayar dari dompet: potong saldo + catat attempt dalam satu function
    if ($saldoPakai > 0) {
        try {
            $stmt = $pdo->prepare("
                SELECT fn_bayar_dompet(
                    :akun, :pesanan, :jenis,
                    CAST(:gross AS NUMERIC), CAST(:pakai AS NUMERIC), :order_id, :url
                )
            ");
            $stmt->execute([
                ":akun"     => (int)$_SESSION["id_akun"],
                ":pesanan"  => $idPesanan,
                ":jenis"    => $jenis,
                ":gross"    => number_format($gross, 2, ".", ""),
                ":pakai"    => number_format($saldoPakai, 2, ".", ""),
                ":order_id" => $orderId,
                ":url"      => $data["redirect_url"],
            ]);
        } catch (PDOException $e) {
            error_log("Bayar sebagian dompet gagal: " . $e->getMessage());
            midtrans_batalkan($orderId); // tutup transaksi Snap yang sudah terlanjur dibuat
            $errMsg = $e->getMessage();
            if (str_contains($errMsg, "Saldo dompet tidak cukup")) {
                return [false, "Saldo dompet tidak cukup."];
            }
            if (str_contains($errMsg, "Masih ada percobaan pembayaran") || str_contains($errMsg, "uq_pembayaran_menunggu_per_pesanan")) {
                return [false, "Masih ada percobaan pembayaran yang menunggu. Lanjutkan atau batalkan percobaan sebelumnya terlebih dahulu."];
            }
            return [false, "Terjadi kesalahan database. Coba lagi."];
        }

        return [true, $data["redirect_url"]];
    }

    // Catat attempt pembayaran
    try {
        $stmt = $pdo->prepare("
            INSERT INTO pembayaran
                (id_pesanan, order_id, metode_pembayaran, jumlah_bayar,
                 status_bayar, jenis_pembayaran, payment_url)
            VALUES
                (:id_pesanan, :order_id, 'Midtrans Snap', :jumlah,
                 'Menunggu', :jenis, :payment_url)
        ");
        $stmt->execute([
            ":id_pesanan"  => $idPesanan,
            ":order_id"    => $orderId,
            ":jumlah"      => number_format($gross, 2, ".", ""),
            ":jenis"       => $jenis,
            ":payment_url" => $data["redirect_url"],
        ]);
    } catch (PDOException $e) {
        error_log("Catat attempt Midtrans gagal: " . $e->getMessage());
        midtrans_batalkan($orderId);
        if (str_contains($e->getMessage(), "uq_pembayaran_menunggu_per_pesanan")) {
            return [false, "Masih ada percobaan pembayaran yang menunggu. Lanjutkan atau batalkan percobaan sebelumnya terlebih dahulu."];
        }
        return [false, "Terjadi kesalahan database. Coba lagi."];
    }

    return [true, $data["redirect_url"]];
}

/**
 * Tutup transaksi Snap agar tidak bisa dibayar lagi
 * (dipakai saat admin membatalkan pesanan).
 * Return: [ok(bool), pesan]
 */
function midtrans_batalkan(string $orderId): array
{
    if (!midtrans_terkonfigurasi()) {
        return [true, " dilewati (Midtrans belum dikonfigurasi)"];
    }

    // Endpoint Close Order berada di host Core API (/v2/...)
    [$kode, $data] = midtrans_request("POST", "/v2/" . rawurlencode($orderId) . "/close", null);

    if ($kode === 200) {
        return [true, " ditutup"];
    }
    if ($kode === 404) {
        return [true, " tidak ditemukan (mungkin sudah kedaluwarsa)"];
    }

    error_log("Midtrans close gagal (HTTP {$kode}): " . json_encode($data));
    return [false, " gagal ditutup (HTTP {$kode})"];
}
