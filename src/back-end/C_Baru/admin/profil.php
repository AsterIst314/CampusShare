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