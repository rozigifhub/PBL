<?php

/**
 * Helper backend aplikasi (session, CSRF, guard auth).
 * Murni logika — tidak berisi UI.
 *
 * Pemakaian di halaman:
 *   require_once "../config/functions.php";
 *   app_session_start();
 *   require_once "../config/database.php";
 *   require_admin();          // untuk halaman admin
 */

// Self pickup: semua pesanan diambil di tempat (tanpa pengiriman / ongkir).
// Hari ambil diinput admin per produk Pre Order (merchandise.tanggal_ambil), bukan konstanta.
const PICKUP_LOKASI = "Sekretariat HMTI";

// ---------- Session ----------

function app_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Tolak ID session yang tidak pernah dibuat server (cegah session fixation);
    // ID hanya boleh lewat cookie, tidak lewat URL.
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");

    // Nginx meneruskan HTTPS=on ke PHP-FPM; di HTTP biasa (mis. pengembangan lokal) flag Secure
    // dimatikan agar cookie tetap terkirim.
    $https = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";

    session_set_cookie_params([
        "lifetime" => 0,
        "path"     => "/",
        "secure"   => $https, // cookie hanya dikirim lewat HTTPS
        "httponly" => true,   // cookie session tidak terbaca JavaScript
        "samesite" => "Lax",  // proteksi CSRF lintas situs
    ]);

    session_start();
}

/**
 * Mulai session HANYA bila pengunjung sudah punya cookie session.
 * Untuk halaman publik (katalog, detail produk): tamu tanpa cookie tidak
 * membuat file session dan tidak menerima Set-Cookie, sehingga respons
 * halaman tamu bisa di-cache Nginx. Return: true bila session dimulai.
 */
function app_session_opsional(): bool
{
    if (!isset($_COOKIE[session_name()])) {
        return false;
    }
    app_session_start();
    return true;
}

// ---------- CSRF ----------

function csrf_token(): string
{
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf_token"];
}

function csrf_validate(): bool
{
    $token = $_POST["csrf_token"] ?? "";

    return isset($_SESSION["csrf_token"])
        && is_string($token)
        && hash_equals($_SESSION["csrf_token"], $token);
}

// ---------- Guard auth ----------

/**
 * Tambahkan ?error=KODE ke URL login. login.php membaca kode ini untuk menampilkan
 * pesan "harus login dulu":
 *   menu = membuka Dashboard / Pesanan
 *   cart = menambah produk ke keranjang
 *   buy  = membeli barang / checkout
 */
function login_url_dengan_error(string $loginUrl, string $errorCode = ""): string
{
    if ($errorCode === "") {
        return $loginUrl;
    }
    return $loginUrl . (strpos($loginUrl, "?") === false ? "?" : "&") . "error=" . rawurlencode($errorCode);
}

/**
 * Wajib login. $errorCode (opsional) dikirim ke login.php?error=... hanya untuk TAMU
 * (belum login), mis. require_login("../login.php", "menu").
 */
function require_login(string $loginUrl = "../login.php", string $errorCode = ""): void
{
    if (empty($_SESSION["id_akun"])) {
        header("Location: " . login_url_dengan_error($loginUrl, $errorCode));
        exit;
    }
}

function is_admin_role(?string $role = null): bool
{
    $r = $role ?? (string)($_SESSION["role"] ?? "");
    return $r === "Admin" || $r === "Super Admin";
}

function is_super_admin(?string $role = null): bool
{
    $r = $role ?? (string)($_SESSION["role"] ?? "");
    return $r === "Super Admin";
}

function require_admin(string $loginUrl = "../login.php"): void
{
    require_login($loginUrl);

    if (!is_admin_role()) {
        header("Location: " . $loginUrl);
        exit;
    }
}

/**
 * Wajib login sebagai Super Admin. Admin biasa dilempar ke dashboard admin;
 * tamu atau mahasiswa dilempar ke login.php.
 */
function require_super_admin(string $fallbackUrl = "dashboard.php", string $loginUrl = "../login.php"): void
{
    require_admin($loginUrl);

    if (!is_super_admin()) {
        header("Location: " . $fallbackUrl);
        exit;
    }
}

/**
 * Wajib login sebagai Mahasiswa. Tamu dilempar ke login.php?error=$errorCode (bila diisi);
 * akun yang sudah login tetapi bukan mahasiswa (mis. admin) dilempar ke login.php tanpa
 * pesan "harus login dulu", karena memang sudah login.
 */
function require_mahasiswa(string $loginUrl = "../login.php", string $errorCode = ""): void
{
    require_login($loginUrl, $errorCode);

    if (($_SESSION["role"] ?? "") !== "Mahasiswa") {
        header("Location: " . $loginUrl);
        exit;
    }
}

// ---------- Optimasi database ----------

/** Segarkan materialized view rekap penjualan (gagal hanya dicatat di log). */
function refresh_mv_rekap(PDO $pdo): void
{
    try {
        $pdo->exec("REFRESH MATERIALIZED VIEW CONCURRENTLY mv_rekap_penjualan_produk");
    } catch (PDOException $e) {
        error_log("Gagal refresh mv_rekap_penjualan_produk: " . $e->getMessage());
    }
}

// ---------- Log aktivitas admin ----------

/**
 * Catat aksi admin ke tabel log_admin (siapa, apa, kapan, dari IP mana).
 * Best-effort: kegagalan hanya dicatat di error log dan tidak membatalkan aksinya.
 * Jangan dipanggil di tengah transaksi yang masih terbuka (error di sini akan menggagalkan transaksi).
 */
function catat_log_admin(PDO $pdo, string $aksi, string $entitas, ?int $idEntitas, string $detail = ""): void
{
    try {
        $stmt = $pdo->prepare("
            INSERT INTO log_admin (id_akun, username, aksi, entitas, id_entitas, detail, ip)
            VALUES (:akun, :user, :aksi, :entitas, :id, :detail, :ip)
        ");
        $stmt->execute([
            ":akun"    => $_SESSION["id_akun"] ?? null,
            ":user"    => (string)($_SESSION["username"] ?? "-"),
            ":aksi"    => $aksi,
            ":entitas" => $entitas,
            ":id"      => $idEntitas,
            ":detail"  => mb_substr($detail, 0, 1000),
            ":ip"      => $_SERVER["REMOTE_ADDR"] ?? null,
        ]);
    } catch (PDOException $e) {
        error_log("Gagal mencatat log_admin: " . $e->getMessage());
    }
}

/** Ringkas perubahan field: "harga: 85000 → 90000; stok: 5 → 8" (hanya yang berbeda). */
function ringkas_perubahan(array $lama, array $baru): string
{
    $out = [];
    foreach ($baru as $kolom => $nilai) {
        $sebelum = (string)($lama[$kolom] ?? "");
        if ($sebelum !== (string)$nilai) {
            $out[] = $kolom . ": " . mb_substr($sebelum, 0, 60) . " → " . mb_substr((string)$nilai, 0, 60);
        }
    }
    return implode("; ", $out);
}

// ---------- Util ----------

/** Escape output HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function redirect(string $url): void
{
    header("Location: " . $url);
    exit;
}

/** Simpan pesan sekali-tampil (Post-Redirect-Get). */
function set_flash(string $type, string $msg): void
{
    $_SESSION["flash"] = ["type" => $type, "msg" => $msg];
}

/** Ambil + hapus pesan flash. Return: ["type"=>..., "msg"=>...] atau null. */
function take_flash(): ?array
{
    if (isset($_SESSION["flash"])) {
        $flash = $_SESSION["flash"];
        unset($_SESSION["flash"]);
        return $flash;
    }
    return null;
}
