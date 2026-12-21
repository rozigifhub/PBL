<?php

/**
 * Super Admin — Kelola Akun Admin: tambah admin baru, reset password admin, hapus admin.
 * Hanya bisa diakses oleh role 'Super Admin' dan hanya mengelola akun 'Admin' biasa.
 *
 * Pengaman:
 *   - Akun Super Admin tidak ditampilkan dan tidak bisa dihapus/direset lewat halaman ini.
 *   - Penghapusan ditolak database (FK RESTRICT) bila admin itu pernah memproses
 *     pesanan/pengiriman/withdraw; pesan error diterjemahkan jadi ramah.
 */

require_once __DIR__ . "/../../config/functions.php";
app_session_start();
require_once __DIR__ . "/../../config/database.php";
require_super_admin();

$error     = "";
$idSendiri = (int)($_SESSION["id_akun"] ?? 0);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_validate()) {
        $error = "Sesi tidak valid. Silakan coba lagi.";
    } else {
        $action = $_POST["action"] ?? "";

        try {
            if ($action === "tambah") {

                $username = trim($_POST["username"] ?? "");
                $email    = strtolower(trim($_POST["email"] ?? ""));
                $password = (string)($_POST["password"] ?? "");
                $konfirm  = (string)($_POST["password_konfirmasi"] ?? "");

                if ($username === "" || $email === "" || $password === "") {
                    $error = "Semua kolom wajib diisi.";
                } elseif (!preg_match("/^[A-Za-z0-9_.]{3,50}$/", $username)) {
                    $error = "Username 3-50 karakter, hanya huruf, angka, titik, dan garis bawah.";
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = "Format email tidak valid.";
                } elseif (strlen($password) < 8) {
                    $error = "Password minimal 8 karakter.";
                } elseif ($password !== $konfirm) {
                    $error = "Konfirmasi password tidak sama.";
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO akun_login (username, email, password, role)
                        VALUES (:username, :email, :hash, 'Admin')
                    ");
                    $stmt->execute([
                        ":username" => $username,
                        ":email"    => $email,
                        ":hash"     => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    catat_log_admin($pdo, "Tambah", "Akun Admin",
                        (int)$pdo->lastInsertId("akun_login_id_akun_seq"), "username: {$username}, email: {$email}");
                    set_flash("sukses", "Admin \"{$username}\" ditambahkan.");
                    redirect("akun-admin.php");
                }

            } elseif ($action === "reset_password") {

                $id      = (int)($_POST["id_akun"] ?? 0);
                $baru    = (string)($_POST["password_baru"] ?? "");
                $konfirm = (string)($_POST["password_konfirmasi"] ?? "");

                $stmt = $pdo->prepare("SELECT username FROM akun_login WHERE id_akun = :id AND role = 'Admin'");
                $stmt->execute([":id" => $id]);
                $username = $stmt->fetchColumn();

                if ($username === false) {
                    $error = "Admin tidak ditemukan.";
                } elseif (strlen($baru) < 8) {
                    $error = "Password baru minimal 8 karakter.";
                } elseif ($baru !== $konfirm) {
                    $error = "Konfirmasi password tidak sama.";
                } else {
                    $stmt = $pdo->prepare("UPDATE akun_login SET password = :hash WHERE id_akun = :id");
                    $stmt->execute([":hash" => password_hash($baru, PASSWORD_DEFAULT), ":id" => $id]);
                    catat_log_admin($pdo, "Reset Password", "Akun Admin", $id, "username: {$username}");
                    if ($id === $idSendiri) {
                        session_regenerate_id(true);
                    }
                    set_flash("sukses", "Password admin \"{$username}\" berhasil direset.");
                    redirect("akun-admin.php");
                }

            } elseif ($action === "hapus") {

                $id = (int)($_POST["id_akun"] ?? 0);

                if ($id === $idSendiri) {
                    $error = "Tidak bisa menghapus akun sendiri.";
                } else {
                    $stmt = $pdo->prepare("SELECT username FROM akun_login WHERE id_akun = :id AND role = 'Admin'");
                    $stmt->execute([":id" => $id]);
                    $username = $stmt->fetchColumn();

                    if ($username === false) {
                        $error = "Admin tidak ditemukan.";
                    } else {
                        try {
                            $stmt = $pdo->prepare("DELETE FROM akun_login WHERE id_akun = :id AND role = 'Admin'");
                            $stmt->execute([":id" => $id]);
                            catat_log_admin($pdo, "Hapus", "Akun Admin", $id, "username: {$username}");
                            set_flash("sukses", "Admin \"{$username}\" dihapus.");
                            redirect("akun-admin.php");
                        } catch (PDOException $e) {
                            $error = "Admin \"{$username}\" tidak bisa dihapus karena pernah memproses pesanan/pengiriman/withdraw.";
                        }
                    }
                }
            }
        } catch (PDOException $e) {
            error_log("Kelola akun admin gagal: " . $e->getMessage());
            $error = str_contains($e->getMessage(), "duplicate key")
                ? "Username atau email sudah dipakai."
                : "Terjadi kesalahan database. Coba lagi.";
        }
    }
}

$daftarAdmin = $pdo->query("
    SELECT id_akun, username, email, created_at
    FROM akun_login
    WHERE role = 'Admin'
    ORDER BY id_akun
")->fetchAll();

$flash = take_flash();

// ---------------------------------------------------------------------------
// [TAMPILAN SAJA] Ikon SVG inline untuk halaman ini + tanggal ramah baca.
// Tidak ada logika backend di blok ini: tidak menyentuh query, $_POST, maupun aksi form di atas.
// ---------------------------------------------------------------------------
require_once __DIR__ . "/../includes/components.php";   // icon('eye') / icon('eye-off') yang sama dengan halaman login

$svgAttr = 'viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"';
$ik = [
    "shield" => "<svg {$svgAttr}><path d=\"M12 3 4.5 6v5.5c0 4.6 3.2 8 7.5 9.5 4.3-1.5 7.5-4.9 7.5-9.5V6L12 3z\"/><path d=\"m8.8 12.2 2.3 2.3 4.2-4.6\"/></svg>",
    "tambah" => "<svg {$svgAttr}><circle cx=\"9.5\" cy=\"8\" r=\"3.5\"/><path d=\"M3 20c0-3.6 2.8-6 6.5-6s6.5 2.4 6.5 6\"/><path d=\"M19 7.5v6M16 10.5h6\"/></svg>",
    "daftar" => "<svg {$svgAttr}><circle cx=\"9\" cy=\"8\" r=\"3.5\"/><path d=\"M2.5 20c0-3.6 2.7-6 6.5-6s6.5 2.4 6.5 6\"/><circle cx=\"17\" cy=\"9\" r=\"2.6\"/><path d=\"M17.5 14.2c2.6.2 4.5 2 4.5 5.3\"/></svg>",
    "user"   => "<svg {$svgAttr}><circle cx=\"12\" cy=\"8\" r=\"4\"/><path d=\"M4.5 20.5c0-4 3.3-6.5 7.5-6.5s7.5 2.5 7.5 6.5\"/></svg>",
    "mail"   => "<svg {$svgAttr}><rect x=\"3\" y=\"5.5\" width=\"18\" height=\"13\" rx=\"2.5\"/><path d=\"m4 7.5 8 6 8-6\"/></svg>",
    "lock"   => "<svg {$svgAttr}><rect x=\"5\" y=\"10.5\" width=\"14\" height=\"9.5\" rx=\"2.5\"/><path d=\"M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5\"/></svg>",
    "key"    => "<svg {$svgAttr} class=\"ak-key\"><circle cx=\"8\" cy=\"15\" r=\"4\"/><path d=\"m11 12 9-9M16 7l3 3M14 9l2 2\"/></svg>",
    "trash"  => "<svg {$svgAttr} class=\"ak-trash\"><path class=\"ak-trash__lid\" d=\"M4 7h16M9 7V5h6v2\"/><path class=\"ak-trash__body\" d=\"m6 7 1 13h10l1-13M10 11v5M14 11v5\"/></svg>",
];

/** Tombol lihat/sembunyikan password: gaya & perilakunya di admin-akun.css / admin-akun.js (aria-pressed menukar ikon mata). */
function ak_mata(string $idInput): string
{
    return '<button type="button" class="ak-eye" aria-controls="' . e($idInput) . '" aria-pressed="false"'
         . ' aria-label="Tampilkan password" title="Tampilkan password" data-ak-eye>'
         . '<span class="ak-eye__on">' . icon("eye") . '</span>'
         . '<span class="ak-eye__off">' . icon("eye-off") . '</span></button>';
}

/** "2026-12-11 ..." -> ["11 Des 2026", "2026-12-11"] (tanpa strtotime, jadi tidak bergeser karena zona waktu). */
function ak_tanggal(string $createdAt): array
{
    static $bulan = ["01" => "Jan", "02" => "Feb", "03" => "Mar", "04" => "Apr", "05" => "Mei", "06" => "Jun",
                     "07" => "Jul", "08" => "Agu", "09" => "Sep", "10" => "Okt", "11" => "Nov", "12" => "Des"];
    $iso = substr($createdAt, 0, 10);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) && isset($bulan[$m[2]])) {
        return [(int)$m[3] . " " . $bulan[$m[2]] . " " . $m[1], $iso];
    }
    return [$iso !== "" ? $iso : "-", ""];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . "/../includes/favicon.php"; ?>
    <title>Kelola Admin - Admin</title>
    <link rel="preload" href="/assets/fonts/roboto-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/css/style.css?v=<?= @filemtime(__DIR__ . "/../assets/css/style.css") ?>">
    <link rel="stylesheet" href="/assets/css/modal-konfirmasi.css?v=<?= @filemtime(__DIR__ . "/../assets/css/modal-konfirmasi.css") ?>">
    <script src="/assets/js/modal-konfirmasi.js?v=<?= @filemtime(__DIR__ . "/../assets/js/modal-konfirmasi.js") ?>" defer></script>
    <link rel="stylesheet" href="/assets/css/dashboard.css?v=<?= @filemtime(__DIR__ . "/../assets/css/dashboard.css") ?>">
    <link rel="stylesheet" href="/assets/css/admin-dashboard.css?v=<?= @filemtime(__DIR__ . "/../assets/css/admin-dashboard.css") ?>">
    <!-- Gaya khusus halaman ini (class ak-*). Tidak lagi memakai admin-kategori.css, jadi halaman Kategori & Foto Beranda tidak ikut terpengaruh. -->
    <link rel="stylesheet" href="/assets/css/admin-akun.css?v=<?= @filemtime(__DIR__ . "/../assets/css/admin-akun.css") ?>">
    <script src="/assets/js/admin-akun.js?v=<?= @filemtime(__DIR__ . "/../assets/js/admin-akun.js") ?>" defer></script>
</head>
<body class="page-dashboard bg-admin">
<?php
$adminActive     = "akun";
$adminNavRingkas = true;
require __DIR__ . "/../includes/navbar-admin.php";
?>

<main class="dash dash-akun">
    <div class="ak">

        <!-- ===== KEPALA HALAMAN: breadcrumb (ikon rumah bisa diklik) + ikon perisai + judul ===== -->
        <header class="ak-head">
            <nav class="ak-crumb" aria-label="Breadcrumb">
                <a class="ak-crumb__home" href="/admin/dashboard.php" aria-label="Dashboard"><img src="/assets/img/icon-home.png" alt="" width="43" height="43"></a>
                <span><a href="/admin/dashboard.php">Dashboard</a> / <a href="/admin/akun-admin.php" aria-current="page">Kelola Admin</a></span>
            </nav>
            <div class="ak-title">
                <span class="ak-title__icon" aria-hidden="true"><?= $ik["shield"] ?></span>
                <div>
                    <h1>Kelola Admin</h1>
                    <p>Khusus Super Admin: tambah, reset password, dan hapus akun Admin biasa</p>
                </div>
            </div>
        </header>

        <!-- ===== KARTU 1: FORM TAMBAH ADMIN BARU =====
             Atribut name / action / csrf_token / required / minlength / maxlength TIDAK diubah (dibaca blok POST "tambah" di atas). -->
        <section class="ak-card ak-card--form" aria-labelledby="ak-judul-tambah">

            <?php if ($flash): ?>
                <div class="alert <?= ($flash["type"] ?? "") === "sukses" ? "alert--success" : "alert--error" ?>" role="<?= ($flash["type"] ?? "") === "sukses" ? "status" : "alert" ?>">
                    <?= e($flash["msg"]) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>
                <div class="alert alert--error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <header class="ak-card__head">
                <span class="ak-card__ic" aria-hidden="true"><?= $ik["tambah"] ?></span>
                <div>
                    <h2 id="ak-judul-tambah">Tambah Admin Baru</h2>
                    <p>Akun yang dibuat otomatis berperan sebagai Admin biasa.</p>
                </div>
            </header>

            <form class="ak-form" method="POST" data-ak-match>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="tambah">

                <div class="ak-grid">
                    <div class="ak-field">
                        <label class="ak-label" for="username">Username</label>
                        <div class="ak-input">
                            <span class="ak-input__ic" aria-hidden="true"><?= $ik["user"] ?></span>
                            <input id="username" type="text" name="username" required maxlength="50"
                                   placeholder="Masukkan username" autocomplete="off"
                                   value="<?= e($_POST["username"] ?? "") ?>">
                        </div>
                        <p class="ak-hint">3-50 karakter: huruf, angka, titik, dan garis bawah.</p>
                    </div>

                    <div class="ak-field">
                        <label class="ak-label" for="email">Email</label>
                        <div class="ak-input">
                            <span class="ak-input__ic" aria-hidden="true"><?= $ik["mail"] ?></span>
                            <input id="email" type="email" name="email" required maxlength="100"
                                   placeholder="Masukkan email" autocomplete="off"
                                   value="<?= e($_POST["email"] ?? "") ?>">
                        </div>
                        <p class="ak-hint">Gunakan alamat email yang aktif.</p>
                    </div>

                    <div class="ak-field">
                        <label class="ak-label" for="ak-pw">Password</label>
                        <div class="ak-input">
                            <span class="ak-input__ic" aria-hidden="true"><?= $ik["lock"] ?></span>
                            <input id="ak-pw" type="password" name="password" required minlength="8"
                                   placeholder="Minimal 8 karakter" autocomplete="new-password" data-ak-pw>
                            <?= ak_mata("ak-pw") ?>
                        </div>
                        <p class="ak-hint">Minimal 8 karakter.</p>
                    </div>

                    <div class="ak-field">
                        <label class="ak-label" for="ak-pw2">Konfirmasi Password</label>
                        <div class="ak-input">
                            <span class="ak-input__ic" aria-hidden="true"><?= $ik["lock"] ?></span>
                            <input id="ak-pw2" type="password" name="password_konfirmasi" required minlength="8"
                                   placeholder="Ulangi password" autocomplete="new-password" data-ak-pw2>
                            <?= ak_mata("ak-pw2") ?>
                        </div>
                        <p class="ak-hint" data-ak-hint aria-live="polite">Ketik ulang password yang sama.</p>
                    </div>
                </div>

                <div class="ak-form__foot">
                    <button class="ak-add" type="submit">
                        <span class="ak-add__plus" aria-hidden="true">+</span><span>Tambah Admin</span>
                    </button>
                </div>
            </form>
        </section>

        <!-- ===== KARTU 2: DAFTAR ADMIN ===== -->
        <section class="ak-card ak-card--list" aria-labelledby="ak-judul-daftar">

            <header class="ak-card__head">
                <span class="ak-card__ic" aria-hidden="true"><?= $ik["daftar"] ?></span>
                <div>
                    <h2 id="ak-judul-daftar">Daftar Admin</h2>
                    <p>Akun Super Admin tidak ditampilkan di sini.</p>
                </div>
                <span class="ak-count"><b><?= count($daftarAdmin) ?></b> akun</span>
            </header>

            <?php if (!$daftarAdmin): ?>

                <div class="dash-empty">
                    <p>Belum ada admin.</p>
                </div>

            <?php else: ?>

                <div class="ak-table-wrap">
                    <table class="ak-table">
                        <caption class="ak-sr">Daftar admin</caption>
                        <colgroup>
                            <col><col><col><col><col>
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">ID</th>
                                <th scope="col">Username</th>
                                <th scope="col">Email</th>
                                <th scope="col">Dibuat</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- ===== LOOPING DAFTAR ADMIN MULAI DARI SINI (foreach $daftarAdmin dari query di atas, tidak diubah) ===== -->
                            <?php foreach ($daftarAdmin as $i => $a): ?>
                                <?php
                                $idA      = (int)$a["id_akun"];
                                $namaA    = (string)$a["username"];
                                $diriSend = $idA === $idSendiri;
                                $konfirm  = "Hapus admin \"{$namaA}\"? Tindakan ini tidak bisa dibatalkan.";
                                // Tampilan saja: huruf awal untuk avatar & tanggal ramah baca
                                $inisial  = function_exists("mb_substr") ? mb_strtoupper(mb_substr($namaA, 0, 1)) : strtoupper(substr($namaA, 0, 1));
                                [$dibuatTeks, $dibuatIso] = ak_tanggal((string)$a["created_at"]);
                                ?>
                                <tr class="<?= $diriSend ? "is-self" : "" ?>" style="--i:<?= (int)$i ?>">
                                    <td data-label="ID" class="ak-txt ak-id"><?= $idA ?></td>
                                    <td data-label="Username" class="ak-name">
                                        <span class="ak-user">
                                            <span class="ak-avatar" aria-hidden="true"><?= e($inisial) ?></span>
                                            <span class="ak-user__text">
                                                <span class="ak-user__name"><?= e($namaA) ?></span>
                                                <?php if ($diriSend): ?><span class="ak-you">Kamu</span><?php endif; ?>
                                            </span>
                                        </span>
                                    </td>
                                    <td data-label="Email" class="ak-txt ak-email"><?= e((string)$a["email"]) ?></td>
                                    <td data-label="Dibuat" class="ak-txt ak-date">
                                        <?php if ($dibuatIso !== ""): ?><time datetime="<?= e($dibuatIso) ?>"><?= e($dibuatTeks) ?></time><?php else: ?><?= e($dibuatTeks) ?><?php endif; ?>
                                    </td>
                                    <td data-label="Aksi" class="ak-aksi">
                                        <div class="ak-actions">

                                            <!-- Reset Password: <details> bawaan browser (jalan tanpa JS). Form + nama input sama seperti sebelumnya. -->
                                            <details class="ak-reset">
                                                <summary class="ak-btn ak-btn--edit"><?= $ik["key"] ?><span>Reset Password</span></summary>
                                                <form class="ak-reset__form" method="POST" data-ak-match>
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="reset_password">
                                                    <input type="hidden" name="id_akun" value="<?= $idA ?>">

                                                    <div class="ak-field">
                                                        <label class="ak-label" for="rp-baru-<?= $idA ?>">Password baru</label>
                                                        <div class="ak-input">
                                                            <span class="ak-input__ic" aria-hidden="true"><?= $ik["lock"] ?></span>
                                                            <input id="rp-baru-<?= $idA ?>" type="password" name="password_baru" required minlength="8"
                                                                   placeholder="Minimal 8 karakter" autocomplete="new-password" data-ak-pw>
                                                            <?= ak_mata("rp-baru-" . $idA) ?>
                                                        </div>
                                                    </div>
                                                    <div class="ak-field">
                                                        <label class="ak-label" for="rp-konf-<?= $idA ?>">Konfirmasi</label>
                                                        <div class="ak-input">
                                                            <span class="ak-input__ic" aria-hidden="true"><?= $ik["lock"] ?></span>
                                                            <input id="rp-konf-<?= $idA ?>" type="password" name="password_konfirmasi" required minlength="8"
                                                                   placeholder="Ulangi password baru" autocomplete="new-password" data-ak-pw2>
                                                            <?= ak_mata("rp-konf-" . $idA) ?>
                                                        </div>
                                                    </div>
                                                    <p class="ak-hint" data-ak-hint aria-live="polite">Minimal 8 karakter.</p>
                                                    <button class="ak-btn ak-btn--edit" type="submit">Simpan Password Baru</button>
                                                </form>
                                            </details>

                                            <?php if (!$diriSend): ?>
                                                <form class="ak-del" method="POST" data-konfirmasi="<?= e($konfirm) ?>" data-konfirmasi-jenis="bahaya">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="hapus">
                                                    <input type="hidden" name="id_akun" value="<?= $idA ?>">
                                                    <button class="ak-btn ak-btn--hapus" type="submit" aria-label="Hapus admin <?= e($namaA) ?>"><?= $ik["trash"] ?><span>Hapus</span></button>
                                                </form>
                                            <?php else: ?>
                                                <span class="ak-note">Akun yang sedang dipakai tidak bisa dihapus.</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <!-- ===== LOOPING DAFTAR ADMIN SELESAI ===== -->
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>
    </div>
</main>

<?php require __DIR__ . "/../includes/modal-konfirmasi.php"; ?>
</body>
</html>
