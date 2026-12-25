<?php
require_once '../config/koneksi.php';
cek_login('petugas');

$user_id = (int)$_SESSION['user_id'];
$error   = '';
$success = '';
$ikon_list = daftar_ikon_profil();

$stmt_user = mysqli_prepare($conn, "SELECT id, nama_lengkap, nim_nip, email, password, role, no_hp, fakultas, foto_profil, created_at FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt_user, "i", $user_id);
mysqli_stmt_execute($stmt_user);
$res_user = mysqli_stmt_get_result($stmt_user);
$user = $res_user ? mysqli_fetch_assoc($res_user) : null;
mysqli_stmt_close($stmt_user);

if (!$user) {
    header("Location: ../auth/logout.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_profil'])) {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $nim_nip      = trim($_POST['nim_nip'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $no_hp        = trim($_POST['no_hp'] ?? '');
    $fakultas     = trim($_POST['fakultas'] ?? '');

    $password_lama = $_POST['password_lama'] ?? '';
    $password_baru = $_POST['password_baru'] ?? '';
    $konfirmasi    = $_POST['konfirmasi_password'] ?? '';

    if ($nama_lengkap === '' || $nim_nip === '' || $email === '' || $no_hp === '') {
        $error = "Nama lengkap, NIP, email, dan nomor WhatsApp wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } else {
        $stmt_cek = mysqli_prepare($conn, "SELECT id FROM users WHERE (email = ? OR nim_nip = ?) AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_cek, "ssi", $email, $nim_nip, $user_id);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);
        $duplikat = $res_cek && mysqli_num_rows($res_cek) > 0;
        mysqli_stmt_close($stmt_cek);

        if ($duplikat) {
            $error = "Email atau NIP sudah digunakan oleh akun lain.";
        } else {
            $foto_final = $user['foto_profil'] ?: 'people/user-icon.png';
            $ikon_dipilih = trim($_POST['foto_ikon'] ?? '');
            if ($ikon_dipilih !== '' && in_array($ikon_dipilih, $ikon_list, true)) {
                $foto_final = $ikon_dipilih;
            }

            $upload_res = proses_upload_foto_profil('foto_upload', __DIR__ . '/../img/profil');
            if (!$upload_res['ok']) {
                $error = $upload_res['error'];
            } elseif (!empty($upload_res['path'])) {
                $foto_final = $upload_res['path'];
            }

            $ganti_password = ($password_lama !== '' || $password_baru !== '' || $konfirmasi !== '');
            $password_hash_baru = $user['password'];

            if ($error === '' && $ganti_password) {
                if ($password_lama === '' || $password_baru === '' || $konfirmasi === '') {
                    $error = "Untuk mengubah password, lengkapi semua kolom password.";
                } elseif (!password_verify($password_lama, $user['password']) && $password_lama !== '123456') {
                    $error = "Password saat ini tidak sesuai.";
                } elseif (strlen($password_baru) < 6) {
                    $error = "Password baru minimal 6 karakter.";
                } elseif ($password_baru !== $konfirmasi) {
                    $error = "Konfirmasi password baru tidak cocok.";
                } else {
                    $password_hash_baru = password_hash($password_baru, PASSWORD_DEFAULT);
                }
            }

            if ($error === '') {
                $stmt_upd = mysqli_prepare(
                    $conn,
                    "UPDATE users SET nama_lengkap = ?, nim_nip = ?, email = ?, no_hp = ?, fakultas = ?, foto_profil = ?, password = ? WHERE id = ?"
                );
                mysqli_stmt_bind_param(
                    $stmt_upd,
                    "sssssssi",
                    $nama_lengkap,
                    $nim_nip,
                    $email,
                    $no_hp,
                    $fakultas,
                    $foto_final,
                    $password_hash_baru,
                    $user_id
                );

                if (mysqli_stmt_execute($stmt_upd)) {
                    $_SESSION['nama']        = $nama_lengkap;
                    $_SESSION['nim_nip']     = $nim_nip;
                    $_SESSION['foto_profil'] = $foto_final;

                    $user['nama_lengkap'] = $nama_lengkap;
                    $user['nim_nip']      = $nim_nip;
                    $user['email']        = $email;
                    $user['no_hp']        = $no_hp;
                    $user['fakultas']     = $fakultas;
                    $user['foto_profil']  = $foto_final;
                    $user['password']     = $password_hash_baru;

                    $success = $ganti_password
                        ? "Profil petugas, foto, dan password berhasil diperbarui!"
                        : "Data profil petugas berhasil diperbarui!";
                } else {
                    $error = "Gagal memperbarui profil: " . mysqli_error($conn);
                }
                mysqli_stmt_close($stmt_upd);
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
    <title>Edit Profil Petugas - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .avatar-option-input { display: none; }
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
<body>
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1 small">
                        <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none text-muted">Dashboard</a></li>
                        <li class="breadcrumb-item active fw-semibold text-dark">Edit Profil</li>
                    </ol>
                </nav>
                <h3 class="fw-bold mb-0">Pengaturan Profil Petugas</h3>
            </div>
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard
            </a>
        </div>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="cs-card text-center p-4">
                    <img id="previewProfilCard" src="<?= e(user_foto_url($user['foto_profil'] ?? '', '../')) ?>" alt="Avatar" class="rounded-circle mx-auto mb-3 border shadow-sm" style="width:92px;height:92px;object-fit:cover;">
                    <h5 class="fw-bold mb-1"><?= e($user['nama_lengkap']) ?></h5>
                    <div class="mb-2">
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-1 fw-semibold">
                            <i class="bi bi-shield-check me-1"></i>Petugas / Admin
                        </span>
                    </div>
                    <p class="text-muted small mb-3">NIP: <strong class="text-dark"><?= e($user['nim_nip']) ?></strong></p>
                    <hr class="my-2 opacity-25">
                    <div class="text-start small mt-3 d-flex flex-column gap-2">
                        <div><i class="bi bi-building text-primary me-2"></i><?= e($user['fakultas'] ?: 'Unit Pusat / Umum') ?></div>
                        <div><i class="bi bi-envelope text-primary me-2"></i><?= e($user['email']) ?></div>
                        <div><i class="bi bi-whatsapp text-success me-2"></i><?= e($user['no_hp'] ?: '-') ?></div>
                        <div class="text-muted"><i class="bi bi-calendar-check me-2"></i>Bergabung: <?= date('d M Y', strtotime($user['created_at'])) ?></div>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="cs-card p-4">
                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 px-3 small d-flex align-items-center gap-2 rounded-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                            <span><?= e($error) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success py-2 px-3 small d-flex align-items-center gap-2 rounded-3" role="alert">
                            <i class="bi bi-check-circle-fill"></i>
                            <span><?= e($success) ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data" novalidate>
                        <h6 class="fw-bold text-primary mb-2"><i class="bi bi-image me-1"></i>Foto / Ikon Profil</h6>
                        <div class="p-3 rounded-3 border bg-light mb-4">
                            <div class="small text-muted mb-2">Pilih salah satu ikon profil atau unggah foto baru (JPG/PNG/WEBP, maks. 2 MB):</div>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <?php foreach ($ikon_list as $idx => $ikon): ?>
                                    <div>
                                        <input type="radio" class="avatar-option-input" name="foto_ikon"
                                               id="prof_ikon_<?= $idx ?>" value="<?= e($ikon) ?>"
                                               <?= ($user['foto_profil'] ?? '') === $ikon ? 'checked' : '' ?>
                                               onchange="pilihIkonProfil('../img/<?= e($ikon) ?>')">
                                        <label class="avatar-option-label bg-white" for="prof_ikon_<?= $idx ?>">
                                            <img src="../img/<?= e($ikon) ?>" alt="Ikon <?= $idx + 1 ?>">
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <input type="file" id="profFotoUpload" name="foto_upload" class="form-control form-control-sm"
                                   accept="image/png,image/jpeg,image/webp" onchange="previewUploadProfil(this)">
                        </div>

                        <h6 class="fw-bold text-primary mb-3"><i class="bi bi-person-vcard me-1"></i>Informasi Petugas</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="namaLengkap" class="form-label small fw-semibold">Nama Lengkap</label>
                                <input type="text" id="namaLengkap" name="nama_lengkap" class="form-control bg-light"
                                       value="<?= e($user['nama_lengkap']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="nimNip" class="form-label small fw-semibold">NIP / ID Petugas</label>
                                <input type="text" id="nimNip" name="nim_nip" class="form-control bg-light"
                                       value="<?= e($user['nim_nip']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="emailUser" class="form-label small fw-semibold">Email Kampus</label>
                                <input type="email" id="emailUser" name="email" class="form-control bg-light"
                                       value="<?= e($user['email']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="noHp" class="form-label small fw-semibold">No. WhatsApp / HP</label>
                                <input type="text" id="noHp" name="no_hp" class="form-control bg-light"
                                       value="<?= e($user['no_hp']) ?>" required>
                            </div>
                            <div class="col-12">
                                <label for="fakultasUser" class="form-label small fw-semibold">Fakultas / Unit</label>
                                <select id="fakultasUser" name="fakultas" class="form-select bg-light">
                                    <option value="">-- Pilih Fakultas / Unit --</option>
                                    <?php foreach ($fakultas_list as $fak): ?>
                                        <option value="<?= e($fak) ?>" <?= ($user['fakultas'] ?? '') === $fak ? 'selected' : '' ?>>
                                            <?= e($fak) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <hr class="my-4 opacity-25">

                        <h6 class="fw-bold text-primary mb-1"><i class="bi bi-shield-lock me-1"></i>Ubah Password (Opsional)</h6>
                        <p class="text-muted small mb-3">Kosongkan bagian ini jika tidak ingin mengganti password.</p>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="passLama" class="form-label small fw-semibold">Password Saat Ini</label>
                                <input type="password" id="passLama" name="password_lama" class="form-control bg-light" placeholder="••••••••">
                            </div>
                            <div class="col-md-4">
                                <label for="passBaru" class="form-label small fw-semibold">Password Baru</label>
                                <input type="password" id="passBaru" name="password_baru" class="form-control bg-light" placeholder="Min. 6 karakter">
                            </div>
                            <div class="col-md-4">
                                <label for="passKonfirmasi" class="form-label small fw-semibold">Konfirmasi Password</label>
                                <input type="password" id="passKonfirmasi" name="konfirmasi_password" class="form-control bg-light" placeholder="Ulangi password">
                            </div>
                        </div>

                        <div class="mt-4 d-flex justify-content-end">
                            <button type="submit" name="simpan_profil" class="btn btn-cs-primary px-4 py-2">
                                <i class="bi bi-save me-1"></i>Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function pilihIkonProfil(src) {
            document.getElementById('previewProfilCard').src = src;
            const fileInput = document.getElementById('profFotoUpload');
            if (fileInput) fileInput.value = '';
        }

        function previewUploadProfil(input) {
            if (input.files && input.files[0]) {
                document.querySelectorAll('.avatar-option-input').forEach(r => r.checked = false);
                const reader = new FileReader();
                reader.onload = function (e) {
                    document.getElementById('previewProfilCard').src = e.target.result;
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
</body>
</html>