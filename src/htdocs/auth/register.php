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
$success = '';
$ikon_list = daftar_ikon_profil();
$old = [
    'nama_lengkap' => '',
    'nim_nip'      => '',
    'email'        => '',
    'no_hp'        => '',
    'fakultas'     => '',
    'foto_ikon'    => 'people/user-icon.png'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['nama_lengkap'] = trim($_POST['nama_lengkap'] ?? '');
    $old['nim_nip']      = trim($_POST['nim_nip'] ?? '');
    $old['email']        = trim($_POST['email'] ?? '');
    $old['no_hp']        = trim($_POST['no_hp'] ?? '');
    $old['fakultas']     = trim($_POST['fakultas'] ?? '');
    $ikon_pilihan        = trim($_POST['foto_ikon'] ?? 'people/user-icon.png');
    if (!in_array($ikon_pilihan, $ikon_list, true)) {
        $ikon_pilihan = 'people/user-icon.png';
    }
    $old['foto_ikon']    = $ikon_pilihan;
    $password_raw        = $_POST['password'] ?? '';

    if ($old['nama_lengkap'] === '' || $old['nim_nip'] === '' || $old['email'] === '' || $old['no_hp'] === '' || $password_raw === '') {
        $error = "Semua kolom wajib diisi!";
    } elseif (strlen($password_raw) < 6) {
        $error = "Password minimal 6 karakter!";
    } else {
        $stmt_cek = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? OR nim_nip = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_cek, "ss", $old['email'], $old['nim_nip']);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);
        $ada = $res_cek && mysqli_num_rows($res_cek) > 0;
        mysqli_stmt_close($stmt_cek);

        if ($ada) {
            $error = "Email atau NIM/NIP sudah terdaftar!";
        } else {
            $foto_final = $ikon_pilihan;
            $upload_res = proses_upload_foto_profil('foto_upload', __DIR__ . '/../img/profil');
            if (!$upload_res['ok']) {
                $error = $upload_res['error'];
            } elseif (!empty($upload_res['path'])) {
                $foto_final = $upload_res['path'];
            }

            if ($error === '') {
                $pass_hash = password_hash($password_raw, PASSWORD_DEFAULT);
                $stmt_ins = mysqli_prepare(
                    $conn,
                    "INSERT INTO users (nama_lengkap, nim_nip, email, password, role, no_hp, fakultas, foto_profil) VALUES (?, ?, ?, ?, 'peminjam', ?, ?, ?)"
                );
                mysqli_stmt_bind_param(
                    $stmt_ins,
                    "sssssss",
                    $old['nama_lengkap'],
                    $old['nim_nip'],
                    $old['email'],
                    $pass_hash,
                    $old['no_hp'],
                    $old['fakultas'],
                    $foto_final
                );

                if (mysqli_stmt_execute($stmt_ins)) {
                    $success = "Registrasi berhasil! Silakan masuk menggunakan akun Anda.";
                    $old = [
                        'nama_lengkap' => '',
                        'nim_nip' => '',
                        'email' => '',
                        'no_hp' => '',
                        'fakultas' => '',
                        'foto_ikon' => 'people/user-icon.png'
                    ];
                } else {
                    $error = "Terjadi kesalahan sistem: " . mysqli_error($conn);
                }
                mysqli_stmt_close($stmt_ins);
            }
        }
    }
}

$fakultas_list = daftar_fakultas();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .avatar-option-input {
            display: none;
        }
        .avatar-option-label {
            cursor: pointer;
            border: 2px solid var(--cs-border);
            border-radius: 50%;
            padding: 2px;
            transition: all 0.2s ease;
            display: inline-block;
        }
        .avatar-option-label img {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            object-fit: cover;
        }
        .avatar-option-input:checked + .avatar-option-label {
            border-color: var(--cs-primary);
            box-shadow: 0 0 0 3px rgba(29, 99, 237, 0.2);
            transform: scale(1.06);
        }
    </style>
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
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navAuthRegister">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navAuthRegister">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-1">
                    <li class="nav-item"><a class="nav-link" href="../index.php">Beranda</a></li>
                    <li class="nav-item"><a class="nav-link" href="../index.php#katalog">Cari Barang</a></li>
                    <li class="nav-item"><a class="nav-link" href="../sedang_dipinjam.php">Sedang Dipinjam</a></li>
                </ul>
                <div class="d-flex align-items-center gap-2">
                    <a href="login.php" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">Masuk</a>
                    <a href="register.php" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold">Daftar</a>
                </div>
            </div>
        </div>
    </nav>

    <main class="flex-grow-1 d-flex align-items-center py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-7 col-lg-6">
                    <div class="cs-card overflow-hidden">
                        <div class="p-4 text-center border-bottom" style="background: linear-gradient(180deg, #EFF6FF 0%, #FFFFFF 100%);">
                            <span class="cs-badge-verified mb-2">
                                <i class="bi bi-person-plus-fill"></i> Akun Peminjam
                            </span>
                            <h4 class="fw-bold mb-1">Buat Akun Peminjam</h4>
                            <p class="small text-muted mb-0">Lengkapi data diri &amp; pilih ikon atau foto profil Anda</p>
                        </div>

                        <div class="p-4 p-md-5 bg-white">
                            <?php if ($error): ?>
                                <div class="alert alert-danger py-2 px-3 small d-flex align-items-center gap-2 rounded-3" role="alert">
                                    <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                                    <span><?= e($error) ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($success): ?>
                                <div class="alert alert-success py-2 px-3 small d-flex align-items-center justify-content-between gap-2 rounded-3" role="alert">
                                    <span><i class="bi bi-check-circle-fill me-1"></i><?= e($success) ?></span>
                                    <a href="login.php" class="alert-link fw-semibold text-nowrap">Login di sini</a>
                                </div>
                            <?php endif; ?>

                            <form method="POST" enctype="multipart/form-data" novalidate>
                                <!-- Pilihan Icon atau Upload Foto Profil -->
                                <div class="mb-4 p-3 rounded-3 border bg-light">
                                    <div class="d-flex align-items-center gap-3 mb-3">
                                        <img id="previewRegFoto" src="../img/<?= e($old['foto_ikon']) ?>" alt="Preview Profil"
                                             class="rounded-circle border bg-white shadow-sm" style="width:62px;height:62px;object-fit:cover;">
                                        <div>
                                            <div class="fw-bold small">Foto / Ikon Profil</div>
                                            <div class="text-muted" style="font-size:0.78rem;">Pilih salah satu ikon di bawah atau unggah foto sendiri (maks. 2 MB).</div>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                        <?php foreach ($ikon_list as $idx => $ikon): ?>
                                            <div>
                                                <input type="radio" class="avatar-option-input" name="foto_ikon"
                                                       id="reg_ikon_<?= $idx ?>" value="<?= e($ikon) ?>"
                                                       <?= $old['foto_ikon'] === $ikon ? 'checked' : '' ?>
                                                       onchange="pilihIkonReg('../img/<?= e($ikon) ?>')">
                                                <label class="avatar-option-label bg-white" for="reg_ikon_<?= $idx ?>">
                                                    <img src="../img/<?= e($ikon) ?>" alt="Ikon <?= $idx + 1 ?>">
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div>
                                        <label for="regFotoUpload" class="form-label small fw-semibold mb-1">Atau Upload Foto Profil (JPG/PNG/WEBP)</label>
                                        <input type="file" id="regFotoUpload" name="foto_upload" class="form-control form-control-sm"
                                               accept="image/png,image/jpeg,image/webp" onchange="previewUploadReg(this)">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="regNama" class="form-label small fw-semibold">Nama Lengkap</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted"><i class="bi bi-person"></i></span>
                                        <input type="text" id="regNama" name="nama_lengkap" class="form-control bg-light"
                                               value="<?= e($old['nama_lengkap']) ?>" placeholder="Masukkan nama lengkap" required>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="regNimNip" class="form-label small fw-semibold">NIM / NIP</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light text-muted"><i class="bi bi-card-heading"></i></span>
                                            <input type="text" id="regNimNip" name="nim_nip" class="form-control bg-light"
                                                   value="<?= e($old['nim_nip']) ?>" placeholder="2413020001" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="regHp" class="form-label small fw-semibold">No. WhatsApp</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light text-muted"><i class="bi bi-whatsapp"></i></span>
                                            <input type="text" id="regHp" name="no_hp" class="form-control bg-light"
                                                   value="<?= e($old['no_hp']) ?>" placeholder="08xxxxxxxxxx" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="regFak" class="form-label small fw-semibold">Fakultas</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted"><i class="bi bi-building"></i></span>
                                        <select id="regFak" name="fakultas" class="form-select bg-light">
                                            <option value="">-- Pilih Fakultas --</option>
                                            <?php foreach ($fakultas_list as $fak): ?>
                                                <option value="<?= e($fak) ?>" <?= $old['fakultas'] === $fak ? 'selected' : '' ?>><?= e($fak) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="regEmail" class="form-label small fw-semibold">Email</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted"><i class="bi bi-envelope"></i></span>
                                        <input type="email" id="regEmail" name="email" class="form-control bg-light"
                                               value="<?= e($old['email']) ?>" placeholder="nama@student.ac.id" required>
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <label for="regPassword" class="form-label small fw-semibold">Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted"><i class="bi bi-lock"></i></span>
                                        <input type="password" id="regPassword" name="password" class="form-control bg-light"
                                               placeholder="Minimal 6 karakter" required>
                                        <button class="btn btn-outline-secondary" type="button" id="toggleRegPass" aria-label="Tampilkan password">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-cs-primary w-100 py-2">
                                    <i class="bi bi-person-check me-1"></i> Daftar
                                </button>
                            </form>

                            <hr class="my-4 opacity-25">

                            <div class="text-center">
                                <span class="small text-muted">Sudah punya akun?</span>
                                <a href="login.php" class="small fw-semibold text-primary text-decoration-none ms-1">Masuk</a>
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
        document.getElementById('toggleRegPass')?.addEventListener('click', function () {
            const input = document.getElementById('regPassword');
            const icon = this.querySelector('i');
            if (!input || !icon) return;
            const isPass = input.type === 'password';
            input.type = isPass ? 'text' : 'password';
            icon.classList.toggle('bi-eye', !isPass);
            icon.classList.toggle('bi-eye-slash', isPass);
        });

        function pilihIkonReg(src) {
            document.getElementById('previewRegFoto').src = src;
            const fileInput = document.getElementById('regFotoUpload');
            if (fileInput) fileInput.value = '';
        }

        function previewUploadReg(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    document.getElementById('previewRegFoto').src = e.target.result;
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
</body>
</html>
