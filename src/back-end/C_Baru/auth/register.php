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