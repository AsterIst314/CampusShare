<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

$host = "localhost";
$user = "root";
$pass = "";
$db   = "campus_share";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

function base_url($path = '') {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    // Sesuaikan nama folder jika berbeda
    $folder = "/CampusShare_Full_QR";
    return $protocol . "://" . $host . $folder . ($path ? '/' . ltrim($path, '/') : '');
}

function cek_login($role = null) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . base_url("auth/login.php"));
        exit;
    }
    if ($role !== null && $_SESSION['role'] !== $role) {
        if ($_SESSION['role'] === 'petugas') {
            header("Location: " . base_url("admin/dashboard.php"));
        } else {
            header("Location: " . base_url("peminjam/dashboard.php"));
        }
        exit;
    }
}

function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function daftar_fakultas() {
    return [
        'Unit Pusat / Umum',
        'Fakultas Teknik',
        'Fakultas Ilmu Komputer',
        'Fakultas Ekonomi & Bisnis',
        'Fakultas Hukum',
        'Fakultas Keguruan & Ilmu Pendidikan',
        'Fakultas Ilmu Sosial & Ilmu Politik',
        'Fakultas Pertanian'
    ];
}

function daftar_ikon_profil() {
    return [
        'people/user-icon.png',
        'people/person-1.png',
        'people/person-2.png',
        'people/person-3.png',
        'people/person-4.png',
        'people/person-5.png',
        'people/person-6.png',
        'people/person-7.png',
        'people/person-8.png'
    ];
}

function user_foto_url($foto, $prefix = '') {
    $foto = trim((string)$foto);
    if ($foto === '' || $foto === 'default.png') {
        return $prefix . 'img/people/user-icon.png';
    }
    if (strpos($foto, 'people/') === 0 || strpos($foto, 'profil/') === 0) {
        return $prefix . 'img/' . $foto;
    }
    return $prefix . 'img/people/' . $foto;
}

function proses_upload_foto_profil($file_input_name, $target_dir_fs) {
    if (!isset($_FILES[$file_input_name]) || $_FILES[$file_input_name]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }
    $f = $_FILES[$file_input_name];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah file foto profil.'];
    }
    if ($f['size'] > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran foto profil maksimal 2 MB.'];
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed, true)) {
        return ['ok' => false, 'error' => 'Format foto profil harus JPG, PNG, atau WEBP.'];
    }
    if (!is_dir($target_dir_fs)) {
        @mkdir($target_dir_fs, 0775, true);
    }
    $filename = 'avatar_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = rtrim($target_dir_fs, '/\\') . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($f['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file foto profil ke server.'];
    }
    return ['ok' => true, 'path' => 'profil/' . $filename];
}

function barang_foto_url($foto, $id = 1, $prefix = '') {
    $foto = trim((string)$foto);
    if ($foto !== '' && $foto !== 'default.png') {
        return $prefix . 'img/items/' . $foto;
    }
    $idx = ((max(1, (int)$id) - 1) % 6) + 1;
    return $prefix . 'img/items/item-' . $idx . '.png';
}

function ensure_schema_updates($conn) {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $cek_barang_fak = mysqli_query($conn, "SHOW COLUMNS FROM `barang` LIKE 'fakultas'");
    if ($cek_barang_fak && mysqli_num_rows($cek_barang_fak) === 0) {
        mysqli_query($conn, "ALTER TABLE `barang` ADD COLUMN `fakultas` varchar(100) NOT NULL DEFAULT 'Unit Pusat / Umum' AFTER `kategori_id`");
    }

    $cek_users_fak = mysqli_query($conn, "SHOW COLUMNS FROM `users` LIKE 'fakultas'");
    if ($cek_users_fak && mysqli_num_rows($cek_users_fak) === 0) {
        mysqli_query($conn, "ALTER TABLE `users` ADD COLUMN `fakultas` varchar(100) DEFAULT NULL AFTER `no_hp`");
    }

    $cek_users_foto = mysqli_query($conn, "SHOW COLUMNS FROM `users` LIKE 'foto_profil'");
    if ($cek_users_foto && mysqli_num_rows($cek_users_foto) === 0) {
        mysqli_query($conn, "ALTER TABLE `users` ADD COLUMN `foto_profil` varchar(255) NOT NULL DEFAULT 'people/user-icon.png' AFTER `fakultas`");
    }
}

ensure_schema_updates($conn);
?>
