<?php

/**
 * Dompet (wallet) mahasiswa — helper sisi aplikasi.
 * Logika saldo (potong, kembalikan, refund) ada di function database
 * (database/dompet.sql); file ini hanya memanggilnya.
 *
 * Butuh: config/midtrans.php (untuk top up & bayar sebagian).
 */

const TOPUP_MINIMAL = 10000;
const TOPUP_MAKSIMAL = 5000000;

// Nomor WhatsApp admin untuk withdraw (format internasional tanpa +, mis. 6281234567890)
const WA_ADMIN = "6282331373292";

// Jumlah minimal sekali withdraw (Rp)
const WITHDRAW_MINIMAL = 10000;

// ---------- PIN dompet ----------
// PIN 6 digit, disimpan sebagai hash (password_hash) di tabel pin_dompet.
// Dipakai untuk setiap pembelian yang memotong saldo dompet.
const PIN_PANJANG        = 6;
const PIN_MAKS_GAGAL     = 5;    // salah berturut-turut sebelum dikunci
const PIN_KUNCI_MENIT    = 15;   // lama penguncian

/** Buat tabel pin_dompet bila belum ada (aman dipanggil berulang; skema sama dengan migrasi SQL). */
function pin_pastikan_tabel(PDO $pdo): void
{
    static $sudah = false;
    if ($sudah) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS pin_dompet (
                id_akun         INTEGER PRIMARY KEY,
                pin_hash        TEXT        NOT NULL,
                gagal_berturut  INTEGER     NOT NULL DEFAULT 0,
                terkunci_sampai TIMESTAMPTZ NULL,
                created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
                updated_at      TIMESTAMPTZ NOT NULL DEFAULT now()
            )
        ");
    } catch (PDOException $e) {
        // mis. user database tanpa hak DDL: tabel harus dibuat lewat migrasi SQL manual
        error_log("Gagal memastikan tabel pin_dompet: " . $e->getMessage());
    }
    $sudah = true;
}

/** Format PIN valid: tepat PIN_PANJANG digit angka. */
function pin_format_valid(string $pin): bool
{
    return preg_match('/^\d{' . PIN_PANJANG . '}$/', $pin) === 1;
}

/** Apakah akun sudah punya PIN? */
function dompet_punya_pin(PDO $pdo, int $idAkun): bool
{
    pin_pastikan_tabel($pdo);
    $stmt = $pdo->prepare("SELECT 1 FROM pin_dompet WHERE id_akun = :id");
    $stmt->execute([":id" => $idAkun]);
    return $stmt->fetchColumn() !== false;
}

/** PIN trivial yang mudah ditebak (000000, 123456, 654321, dst.). */
function pin_terlalu_mudah(string $pin): bool
{
    return count(array_unique(str_split($pin))) === 1
        || str_contains("0123456789", $pin)
        || str_contains("9876543210", $pin);
}

/** Simpan PIN (dipanggil hanya saat PIN dibuat pertama kali). Return: pesan error, atau "" bila sukses. */
function dompet_simpan_pin(PDO $pdo, int $idAkun, string $pin, string $konfirmasi): string
{
    if (!pin_format_valid($pin)) {
        return "PIN harus tepat " . PIN_PANJANG . " digit angka.";
    }
    if ($pin !== $konfirmasi) {
        return "Konfirmasi PIN tidak sama.";
    }
    if (pin_terlalu_mudah($pin)) {
        return "PIN terlalu mudah ditebak. Hindari angka berurutan atau berulang.";
    }

    pin_pastikan_tabel($pdo);
    $stmt = $pdo->prepare("
        INSERT INTO pin_dompet (id_akun, pin_hash)
        VALUES (:id, :hash)
        ON CONFLICT (id_akun) DO UPDATE
           SET pin_hash = EXCLUDED.pin_hash, gagal_berturut = 0, terkunci_sampai = NULL, updated_at = now()
    ");
    $stmt->execute([":id" => $idAkun, ":hash" => password_hash($pin, PASSWORD_DEFAULT)]);
    return "";
}

/**
 * Verifikasi PIN. Salah berturut-turut PIN_MAKS_GAGAL kali -> terkunci PIN_KUNCI_MENIT menit.
 * Return: [ok(bool), pesan error]
 */
function dompet_verifikasi_pin(PDO $pdo, int $idAkun, string $pin): array
{
    pin_pastikan_tabel($pdo);

    $stmt = $pdo->prepare("
        SELECT pin_hash, gagal_berturut,
               CEIL(EXTRACT(EPOCH FROM (terkunci_sampai - now())) / 60) AS sisa_menit
        FROM pin_dompet WHERE id_akun = :id
    ");
    $stmt->execute([":id" => $idAkun]);
    $row = $stmt->fetch();

    if ($row === false) {
        return [false, "Anda belum memiliki PIN dompet. Buat PIN terlebih dahulu di halaman Dompet Saya."];
    }
    if ($row["sisa_menit"] !== null && (float)$row["sisa_menit"] > 0) {
        return [false, "PIN terkunci karena terlalu banyak salah. Coba lagi dalam " . (int)$row["sisa_menit"] . " menit."];
    }
    if (!pin_format_valid($pin)) {
        return [false, "Masukkan PIN dompet " . PIN_PANJANG . " digit."];
    }

    if (password_verify($pin, $row["pin_hash"])) {
        if ((int)$row["gagal_berturut"] > 0) {
            $pdo->prepare("UPDATE pin_dompet SET gagal_berturut = 0, terkunci_sampai = NULL WHERE id_akun = :id")
                ->execute([":id" => $idAkun]);
        }
        return [true, ""];
    }

    // Salah: tambah hitungan, kunci bila batas tercapai
    $stmt = $pdo->prepare("
        UPDATE pin_dompet
           SET gagal_berturut  = CASE WHEN gagal_berturut + 1 >= CAST(:maks AS INTEGER) THEN 0 ELSE gagal_berturut + 1 END,
               terkunci_sampai = CASE WHEN gagal_berturut + 1 >= CAST(:maks2 AS INTEGER) THEN now() + (CAST(:menit AS INTEGER) * INTERVAL '1 minute') ELSE NULL END
         WHERE id_akun = :id
         RETURNING gagal_berturut
    ");
    $stmt->execute([":maks" => PIN_MAKS_GAGAL, ":maks2" => PIN_MAKS_GAGAL, ":menit" => PIN_KUNCI_MENIT, ":id" => $idAkun]);
    $gagal = (int)$stmt->fetchColumn();

    if ($gagal === 0) {
        return [false, "PIN salah berulang kali. PIN dikunci selama " . PIN_KUNCI_MENIT . " menit."];
    }
    return [false, "PIN salah. Sisa percobaan: " . (PIN_MAKS_GAGAL - $gagal) . "."];
}

/**
 * Ganti PIN dompet.
 * Return: pesan error, atau "" jika berhasil.
 */
function dompet_ganti_pin(
    PDO $pdo,
    int $idAkun,
    string $pinLama,
    string $pinBaru,
    string $konfirmasi
): string {
    // Validasi format PIN baru
    if (!pin_format_valid($pinBaru)) {
        return "PIN baru harus tepat " . PIN_PANJANG . " digit angka.";
    }

    // Validasi konfirmasi
    if ($pinBaru !== $konfirmasi) {
        return "Konfirmasi PIN baru tidak sama.";
    }

    // Hindari PIN yang mudah ditebak
    if (pin_terlalu_mudah($pinBaru)) {
        return "PIN baru terlalu mudah ditebak. Hindari angka berurutan atau berulang.";
    }

    // Ambil hash PIN yang tersimpan
    $stmt = $pdo->prepare("
        SELECT pin_hash
        FROM pin_dompet
        WHERE id_akun = :id
    ");
    $stmt->execute([":id" => $idAkun]);
    $hashLama = $stmt->fetchColumn();

    if ($hashLama === false) {
        return "Kamu belum memiliki PIN dompet.";
    }

    // PIN baru tidak boleh sama dengan PIN lama
    if (password_verify($pinBaru, $hashLama)) {
        return "PIN baru tidak boleh sama dengan PIN lama.";
    }

    // Verifikasi PIN lama, termasuk aturan batas percobaan
    [$pinBenar, $pesan] = dompet_verifikasi_pin(
        $pdo,
        $idAkun,
        $pinLama
    );

    if (!$pinBenar) {
        return $pesan;
    }

    // Simpan hash PIN baru dan reset penghitung kesalahan
    $hashBaru = password_hash($pinBaru, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("
        UPDATE pin_dompet
        SET pin_hash = :hash,
            gagal_berturut = 0,
            terkunci_sampai = NULL,
            updated_at = now()
        WHERE id_akun = :id
    ");

    $stmt->execute([
        ":hash" => $hashBaru,
        ":id"   => $idAkun
    ]);

    return "";
}

function dompet_saldo(PDO $pdo, int $idAkun): float
{
    $stmt = $pdo->prepare("SELECT saldo FROM dompet WHERE id_akun = :id");
    $stmt->execute([":id" => $idAkun]);
    return (float)($stmt->fetchColumn() ?: 0);
}

/**
 * Bayar tagihan satu pesanan. Bila $pakaiSaldo, saldo dompet dipakai lebih dulu:
 *   - saldo >= tagihan -> lunas dari dompet (tanpa Midtrans)
 *   - saldo <  tagihan -> saldo ditahan, sisanya lewat Midtrans
 * Setiap pemakaian saldo WAJIB disertai PIN dompet ($pin) yang diverifikasi di sini (sisi server).
 * Return: [ok(bool), tipe('lunas'|'midtrans'), url_midtrans | pesan error]
 */
function dompet_bayar_pesanan(PDO $pdo, int $idPesanan, float $gross, string $jenis, bool $pakaiSaldo, ?string $pin = null): array
{
    $idAkun     = (int)$_SESSION["id_akun"];
    $saldoPakai = $pakaiSaldo ? min(dompet_saldo($pdo, $idAkun), $gross) : 0.0;

    if ($saldoPakai > 0) {
        [$pinOk, $pinPesan] = dompet_verifikasi_pin($pdo, $idAkun, (string)$pin);
        if (!$pinOk) {
            return [false, "pin", $pinPesan];
        }
    }

    if ($saldoPakai <= 0) {
        [$ok, $hasil] = midtrans_buat_pembayaran($pdo, $idPesanan, $gross, $jenis);
        return [$ok, "midtrans", $hasil];
    }

    if ($saldoPakai < $gross) {
        [$ok, $hasil] = midtrans_buat_pembayaran($pdo, $idPesanan, $gross, $jenis, $saldoPakai);
        return [$ok, "midtrans", $hasil];
    }

    // Lunas dari dompet
    $orderId = "PBL-" . str_pad((string)$idPesanan, 5, "0", STR_PAD_LEFT) . "-" . time() . "-D";

    try {
        $stmt = $pdo->prepare("
            SELECT fn_bayar_dompet(
                :akun, :pesanan, :jenis,
                CAST(:gross AS NUMERIC), CAST(:pakai AS NUMERIC), :order_id, NULL
            )
        ");
        $stmt->execute([
            ":akun"     => $idAkun,
            ":pesanan"  => $idPesanan,
            ":jenis"    => $jenis,
            ":gross"    => number_format($gross, 2, ".", ""),
            ":pakai"    => number_format($saldoPakai, 2, ".", ""),
            ":order_id" => $orderId,
        ]);
        return [true, "lunas", ""];
    } catch (PDOException $e) {
        error_log("Bayar dompet gagal: " . $e->getMessage());
        return [false, "lunas", pesan_error_dompet($e)];
    }
}

/** Pesan ramah dari exception function dompet (selain itu: pesan umum). */
function pesan_error_dompet(PDOException $e): string
{
    $msg = $e->getMessage();
    if (str_contains($msg, "Saldo dompet tidak cukup")) {
        return "Saldo dompet tidak cukup.";
    }
    if (str_contains($msg, "Masih ada percobaan pembayaran") || str_contains($msg, "uq_pembayaran_menunggu_per_pesanan")) {
        return "Masih ada percobaan pembayaran yang menunggu. Lanjutkan atau batalkan percobaan sebelumnya terlebih dahulu.";
    }
    if (str_contains($msg, "tidak dapat dibayar pada status")) {
        return "Pesanan ini tidak dapat dibayar pada statusnya saat ini.";
    }
    return "Terjadi kesalahan database. Coba lagi.";
}

/**
 * Buat transaksi Snap untuk top up + catat ke topup_dompet.
 * Return: [ok(bool), payment_url | pesan error]
 */
function midtrans_buat_topup(PDO $pdo, int $idAkun, int $jumlah): array
{
    if (!midtrans_terkonfigurasi()) {
        return [false, "Pembayaran online belum dikonfigurasi di server."];
    }

    $stmt = $pdo->prepare("
        SELECT a.email, COALESCE(m.nama, a.username) AS nama
        FROM akun_login a
        LEFT JOIN mahasiswa m ON m.id_akun = a.id_akun
        WHERE a.id_akun = :id
    ");
    $stmt->execute([":id" => $idAkun]);
    $cust = $stmt->fetch() ?: ["email" => "", "nama" => "Pelanggan"];

    $orderId = "TOPUP-" . str_pad((string)$idAkun, 5, "0", STR_PAD_LEFT) . "-" . time();

    $customer = ["first_name" => $cust["nama"] ?: "Pelanggan"];
    if (!empty($cust["email"])) {
        $customer["email"] = $cust["email"];
    }

    $payload = [
        "transaction_details" => [
            "order_id"     => $orderId,
            "gross_amount" => number_format($jumlah, 2, ".", ""),
        ],
        "customer_details" => $customer,
        "item_details"     => [[
            "id"       => "TOPUP",
            "price"    => $jumlah,
            "quantity" => 1,
            "name"     => "Top up dompet",
        ]],
        "expiry" => ["unit" => "minutes", "duration" => 60],
    ];

    if (!empty($_ENV["APP_URL"])) {
        $kembali = rtrim($_ENV["APP_URL"], "/") . "/mahasiswa/dompet.php";
        $payload["callbacks"] = ["finish" => $kembali, "unfinish" => $kembali, "error" => $kembali];
    }

    [$kode, $data] = midtrans_request("POST", "/snap/v1/transactions", $payload);

    if ($kode !== 201 || empty($data["redirect_url"])) {
        error_log("Midtrans Snap top up gagal (HTTP {$kode}): " . json_encode($data));
        return [false, "Gagal membuat transaksi top up. Coba beberapa saat lagi."];
    }

    $stmt = $pdo->prepare("
        INSERT INTO topup_dompet (id_akun, order_id, jumlah, status, metode, payment_url)
        VALUES (:akun, :order_id, :jumlah, 'Menunggu', 'Midtrans Snap', :url)
    ");
    $stmt->execute([
        ":akun"     => $idAkun,
        ":order_id" => $orderId,
        ":jumlah"   => number_format($jumlah, 2, ".", ""),
        ":url"      => $data["redirect_url"],
    ]);

    return [true, $data["redirect_url"]];
}