<?php

require_once __DIR__ . "/../config/functions.php";
app_session_start();

require_once __DIR__ . "/../config/database.php";

// Token CSRF untuk form
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$sukses = false;
$tokenOK = false;
$token = "";

// Cari token yang masih berlaku (belum dipakai & belum kedaluwarsa)
function cariResetValid(PDO $pdo, string $token): ?array
{
    if ($token === "") {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT id_reset, id_akun
        FROM reset_password
        WHERE token_hash = :token_hash
          AND used_at IS NULL
          AND expires_at > now()
    ");
    $stmt->execute([":token_hash" => hash("sha256", $token)]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row !== false ? $row : null;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken  = $_POST["csrf_token"] ?? "";
    $token      = $_POST["token"] ?? "";
    $password   = $_POST["password"] ?? "";
    $konfirmasi = $_POST["password_konfirmasi"] ?? "";

    $csrfValid = isset($_SESSION["csrf_token"])
        && is_string($csrfToken)
        && hash_equals($_SESSION["csrf_token"], $csrfToken);

    if (!$csrfValid) {
        $error = "Sesi tidak valid. Silakan muat ulang halaman.";
    } elseif (($reset = cariResetValid($pdo, $token)) === null) {
        $error = "Tautan reset tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.";
    } else {
        $tokenOK = true;

        if (strlen($password) < 8) {
            $error = "Password minimal 8 karakter.";
        } elseif ($password !== $konfirmasi) {
            $error = "Konfirmasi password tidak cocok.";
        } else {
            try {
                $pdo->beginTransaction();

                // Ubah password
                $stmt = $pdo->prepare("
                    UPDATE akun_login
                    SET password = :password
                    WHERE id_akun = :id_akun
                ");
                $stmt->execute([
                    ":password" => password_hash($password, PASSWORD_DEFAULT),
                    ":id_akun"  => $reset["id_akun"],
                ]);

                // Hanguskan SEMUA token reset milik akun ini (termasuk token ini)
                $stmt = $pdo->prepare("
                    UPDATE reset_password
                    SET used_at = now()
                    WHERE id_akun = :id_akun AND used_at IS NULL
                ");
                $stmt->execute([":id_akun" => $reset["id_akun"]]);

                $pdo->commit();

                $sukses = true;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Reset password gagal: " . $e->getMessage());
                $error = "Terjadi kesalahan. Silakan coba lagi.";
            }
        }
    }
} else {
    // GET: validasi token sebelum menampilkan form
    $token = $_GET["token"] ?? "";

    if (cariResetValid($pdo, $token) !== null) {
        $tokenOK = true;
    } else {
        $error = "Tautan reset tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.";
    }
}

?>
<?php
require_once __DIR__ . "/includes/components.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . "/includes/favicon.php"; ?>
    <title>Reset Password - Merchandise Kampus</title>
    <link rel="preload" href="/assets/fonts/roboto-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . "/assets/css/style.css") ?>">
    <link rel="stylesheet" href="assets/css/navbar-mahasiswa.css?v=<?= @filemtime(__DIR__ . "/assets/css/navbar-mahasiswa.css") ?>">
    <link rel="stylesheet" href="assets/css/lupa-password.css?v=<?= @filemtime(__DIR__ . "/assets/css/lupa-password.css") ?>">
    <script src="assets/js/auth.js" defer></script>
</head>
<body class="page-lupa page-reset">

<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="auth">
    <section class="card">
        <img class="card__logo" src="assets/img/logo-jti.webp" alt="Logo JTI">

        <?php if ($sukses): ?>

            <!-- KONDISI 1: PASSWORD BERHASIL DIUBAH (logika $sukses tidak diubah) -->
            <div class="form lupa lupa--sukses" role="status">
                <div class="lupa__icon" aria-hidden="true">
                    <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M7 16.5 13.5 23 25 10"/></svg>
                </div>

                <h2 class="form__title">Password Diperbarui</h2>
                <p class="lupa__desc">
                    Password berhasil diubah. Silakan masuk dengan password baru Anda.
                </p>

                <a class="btn" href="login.php"><span>Masuk ke Akun</span><?= icon("arrow") ?></a>
            </div>

        <?php elseif ($tokenOK): ?>

            <!-- KONDISI 2: FORM PASSWORD BARU (logika $tokenOK tidak diubah; $error tampil sebagai alert di atas judul) -->
            <form class="form" method="POST" data-auth>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                <?php if ($error !== ""): ?>
                    <div class="alert alert--error" role="alert"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <h2 class="form__title">Reset Password</h2>
                <p class="lupa__desc">
                    Buat password baru, minimal <strong>8 karakter</strong>.
                </p>

                <?php
                // Nama field (parameter ke-2) harus sama dengan $_POST["password"] & $_POST["password_konfirmasi"] di bagian atas file ini.
                // minlength="8" hanya di kolom pertama (sama seperti sebelumnya); tombol lihat/sembunyikan dibuat otomatis oleh field() untuk type=password.
                field("Password Baru", "password", "Masukkan password baru", ["type" => "password", "icon" => "lock", "attrs" => 'minlength="8" autocomplete="new-password"']);
                field("Konfirmasi Password", "password_konfirmasi", "Ulangi password baru", ["type" => "password", "icon" => "lock", "attrs" => 'autocomplete="new-password"']);
                ?>

                <button class="btn" type="submit">
                    <span>Simpan Password</span><?= icon("arrow") ?><span class="spinner"></span>
                </button>
            </form>

            <p class="switch"><a href="login.php">Kembali ke Login</a></p>

        <?php else: ?>

            <!-- KONDISI 3: TOKEN TIDAK VALID / KEDALUWARSA (isi pesan tetap dari $error) -->
            <div class="form lupa lupa--gagal">
                <div class="lupa__icon lupa__icon--gagal" aria-hidden="true">
                    <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M16 7.5v11"/><circle cx="16" cy="24" r="1.7" fill="currentColor" stroke="none"/></svg>
                </div>

                <h2 class="form__title">Reset Gagal</h2>
                <p class="lupa__desc" role="alert"><?= htmlspecialchars($error) ?></p>

                <a class="btn" href="lupa_password.php"><span>Minta Tautan Baru</span><?= icon("arrow") ?></a>
            </div>

            <p class="switch"><a href="login.php">Kembali ke Login</a></p>

        <?php endif; ?>
    </section>
</main>

</body>
</html>