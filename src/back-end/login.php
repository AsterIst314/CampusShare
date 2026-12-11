<?php
require_once '../config/koneksi.php';

if (isset($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'petugas') {
        header("Location: ../admin/dashboard.php");
    } else {
        header("Location: ../peminjam/dashboard.php");
    }
    exit;
}

$error = '';
$email_val = '';
$redirect_target = $_GET['redirect'] ?? $_POST['redirect'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email_val = trim($_POST['email'] ?? '');
    $password  = $_POST['password'] ?? '';

    if ($email_val === '' || $password === '') {
        $error = "Email dan password wajib diisi!";
    } else {
        $stmt = mysqli_prepare($conn, "SELECT id, nama_lengkap, nim_nip, email, password, role, foto_profil FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $email_val);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        // Hanya verifikasi hash password dari database (tanpa backdoor '123456')
        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true); // Cegah serangan Session Fixation

            $_SESSION['user_id']     = (int)$user['id'];
            $_SESSION['nama']        = $user['nama_lengkap'];
            $_SESSION['role']        = $user['role'];
            $_SESSION['nim_nip']     = $user['nim_nip'];
            $_SESSION['foto_profil'] = $user['foto_profil'] ?? 'people/user-icon.png';

            if ($user['role'] === 'petugas') {
                header("Location: ../admin/dashboard.php");
            } else {
                // Validasi ketat open redirect
                $is_safe_redirect = (
                    !empty($redirect_target) &&
                    strpos($redirect_target, 'peminjam/') === 0 &&
                    strpos($redirect_target, '..') === false &&
                    strpos($redirect_target, '//') === false &&
                    !preg_match('/[\r\n]/', $redirect_target)
                );

                if ($is_safe_redirect) {
                    header("Location: ../" . $redirect_target);
                } else {
                    header("Location: ../peminjam/dashboard.php");
                }
            }
            exit;
        } else {
            // Pesan error generik agar tidak membocorkan apakah email terdaftar atau tidak (mencegah user enumeration)
            $error = "Email atau password yang Anda masukkan salah!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="d-flex flex-column min-vh-100">
    <nav class="navbar navbar-expand-lg cs-navbar sticky-top">
        <div class="container">
            <div class="d-flex align-items-center gap-2">
                <a class="navbar-brand" href="../index.php">
                    <img src="../img/CampusShare Logo.png" alt="CampusShare">
                    <span>CampusShare</span>
                </a>
                <span class="cs-badge-verified d-none d-md-inline-flex">
                    <i class="bi bi-patch-check-fill"></i> Universitas Terverifikasi
                </span>
            </div>
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navAuthLogin">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navAuthLogin">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-1">
                    <li class="nav-item"><a class="nav-link" href="../index.php">Beranda</a></li>
                    <li class="nav-item"><a class="nav-link" href="../index.php#katalog">Cari Barang</a></li>
                    <li class="nav-item"><a class="nav-link" href="../sedang_dipinjam.php">Sedang Dipinjam</a></li>
                </ul>
                <div class="d-flex align-items-center gap-2">
                    <a href="login.php" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold">Masuk</a>
                    <a href="register.php" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">Daftar</a>
                </div>
            </div>
        </div>
    </nav>

    <main class="flex-grow-1 d-flex align-items-center py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6 col-lg-5">
                    <div class="cs-card overflow-hidden">
                        <div class="p-4 text-center border-bottom" style="background: linear-gradient(180deg, #EFF6FF 0%, #FFFFFF 100%);">
                            <span class="cs-badge-verified mb-2">
                                <i class="bi bi-qr-code-scan"></i> Verifikasi QR Code
                            </span>
                            <h4 class="fw-bold mb-1">Masuk ke CampusShare</h4>
                            <p class="small text-muted mb-0">Akses katalog, tiket QR peminjaman, dan riwayat Anda</p>
                        </div>

                        <div class="p-4 p-md-5 bg-white">
                            <?php if ($error): ?>
                                <div class="alert alert-danger py-2 px-3 small d-flex align-items-center gap-2 rounded-3" role="alert">
                                    <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                                    <span><?= e($error) ?></span>
                                </div>
                            <?php endif; ?>

                            <form method="POST" novalidate>
                                <input type="hidden" name="redirect" value="<?= e($redirect_target) ?>">

                                <div class="mb-3">
                                    <label for="loginEmail" class="form-label small fw-semibold">Email Kampus</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted"><i class="bi bi-envelope"></i></span>
                                        <input type="email" id="loginEmail" name="email" class="form-control bg-light"
                                               value="<?= e($email_val) ?>" placeholder="contoh@kampus.ac.id" required autofocus>
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <label for="loginPassword" class="form-label small fw-semibold">Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted"><i class="bi bi-lock"></i></span>
                                        <input type="password" id="loginPassword" name="password" class="form-control bg-light"
                                               placeholder="••••••••" required>
                                        <button class="btn btn-outline-secondary" type="button" id="toggleLoginPass" aria-label="Tampilkan password">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-cs-primary w-100 py-2">
                                    <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
                                </button>
                            </form>

                            <div class="mt-4 p-3 rounded-3 small border" style="background-color: var(--cs-primary-soft); border-color: var(--cs-primary-border) !important;">
                                <div class="fw-semibold text-dark mb-1">
                                    <i class="bi bi-key text-primary me-1"></i>Akun Demo (Pass: <code>123456</code>):
                                </div>
                                <div class="text-muted">
                                    &bull; Petugas: <code>petugas@kampus.ac.id</code><br>
                                    &bull; Peminjam: <code>saiful@student.ac.id</code>
                                </div>
                            </div>

                            <hr class="my-4 opacity-25">

                            <div class="text-center">
                                <span class="small text-muted">Belum punya akun?</span>
                                <a href="register.php" class="small fw-semibold text-primary text-decoration-none ms-1">Daftar Sekarang</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="bg-white border-top text-muted text-center py-3 mt-auto">
        <div class="container">
            <p class="mb-0 small">&copy; <?= date('Y') ?> CampusShare - Sistem Peminjaman &amp; Pengembalian Barang QR Code.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('toggleLoginPass')?.addEventListener('click', function () {
            const input = document.getElementById('loginPassword');
            const icon = this.querySelector('i');
            if (!input || !icon) return;
            const isPass = input.type === 'password';
            input.type = isPass ? 'text' : 'password';
            icon.classList.toggle('bi-eye', !isPass);
            icon.classList.toggle('bi-eye-slash', isPass);
        });
    </script>
</body>
</html>
