<?php
require_once '../config/koneksi.php';
cek_login('petugas');

$pesan_sukses = '';
$pesan_error  = '';

if (isset($_GET['sukses'])) {
    $pesan_sukses = "Barang baru berhasil ditambahkan ke inventaris.";
} elseif (isset($_GET['edit_ok'])) {
    $pesan_sukses = "Data barang dan stok berhasil diperbarui.";
} elseif (isset($_GET['hapus_ok'])) {
    $pesan_sukses = "Barang berhasil dihapus dari inventaris.";
}

function proses_upload_foto_barang($input_name, $target_dir) {
    if (!isset($_FILES[$input_name]) || $_FILES[$input_name]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => null];
    }
    $f = $_FILES[$input_name];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah foto barang.'];
    }
    if ($f['size'] > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran foto barang maksimal 3 MB.'];
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return ['ok' => false, 'error' => 'Format foto barang harus JPG, PNG, atau WEBP.'];
    }
    if (!is_dir($target_dir)) {
        @mkdir($target_dir, 0775, true);
    }
    $filename = 'item_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], rtrim($target_dir, '/\\') . DIRECTORY_SEPARATOR . $filename)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file foto barang.'];
    }
    return ['ok' => true, 'filename' => $filename];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_barang'])) {
    $kode     = trim($_POST['kode_barang'] ?? '');
    $kat_id   = (int)($_POST['kategori_id'] ?? 1);
    $fakultas = trim($_POST['fakultas'] ?? 'Unit Pusat / Umum');
    if ($fakultas === '') {
        $fakultas = 'Unit Pusat / Umum';
    }
    $nama     = trim($_POST['nama_barang'] ?? '');
    $desk     = trim($_POST['deskripsi'] ?? '');
    $stok     = max(0, (int)($_POST['stok_total'] ?? 1));
    $kondisi  = trim($_POST['kondisi'] ?? 'Baik');
    $foto_val = trim($_POST['foto_preset'] ?? 'item-1.png');

    $up = proses_upload_foto_barang('foto_upload', __DIR__ . '/../img/items');
    if (!$up['ok']) {
        $pesan_error = $up['error'];
    } else {
        if (!empty($up['filename'])) {
            $foto_val = $up['filename'];
        }
        $stmt_ins = mysqli_prepare($conn, "INSERT INTO barang (kode_barang, kategori_id, fakultas, nama_barang, deskripsi, stok_total, stok_tersedia, kondisi, foto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt_ins, "sisssiiss", $kode, $kat_id, $fakultas, $nama, $desk, $stok, $stok, $kondisi, $foto_val);
        if (mysqli_stmt_execute($stmt_ins)) {
            mysqli_stmt_close($stmt_ins);
            header("Location: barang.php?sukses=1");
            exit;
        } else {
            $pesan_error = "Gagal menambah barang: " . mysqli_error($conn);
            mysqli_stmt_close($stmt_ins);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_barang'])) {
    $id            = (int)($_POST['barang_id'] ?? 0);
    $kode          = trim($_POST['kode_barang'] ?? '');
    $kat_id        = (int)($_POST['kategori_id'] ?? 1);
    $fakultas      = trim($_POST['fakultas'] ?? 'Unit Pusat / Umum');
    if ($fakultas === '') {
        $fakultas = 'Unit Pusat / Umum';
    }
    $nama          = trim($_POST['nama_barang'] ?? '');
    $desk          = trim($_POST['deskripsi'] ?? '');
    $stok_total    = max(0, (int)($_POST['stok_total'] ?? 0));
    $stok_tersedia = max(0, (int)($_POST['stok_tersedia'] ?? 0));
    if ($stok_tersedia > $stok_total) {
        $stok_tersedia = $stok_total;
    }
    $kondisi       = trim($_POST['kondisi'] ?? 'Baik');
    $foto_lama     = trim($_POST['foto_lama'] ?? 'item-1.png');
    $foto_preset   = trim($_POST['foto_preset'] ?? '');
    $foto_final    = $foto_preset !== '' ? $foto_preset : $foto_lama;

    $up = proses_upload_foto_barang('foto_upload', __DIR__ . '/../img/items');
    if (!$up['ok']) {
        $pesan_error = $up['error'];
    } else {
        if (!empty($up['filename'])) {
            $foto_final = $up['filename'];
        }
        $stmt_upd = mysqli_prepare($conn, "UPDATE barang SET kode_barang = ?, kategori_id = ?, fakultas = ?, nama_barang = ?, deskripsi = ?, stok_total = ?, stok_tersedia = ?, kondisi = ?, foto = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt_upd, "sisssiissi", $kode, $kat_id, $fakultas, $nama, $desk, $stok_total, $stok_tersedia, $kondisi, $foto_final, $id);
        if (mysqli_stmt_execute($stmt_upd)) {
            mysqli_stmt_close($stmt_upd);
            header("Location: barang.php?edit_ok=1");
            exit;
        } else {
            $pesan_error = "Gagal memperbarui barang: " . mysqli_error($conn);
            mysqli_stmt_close($stmt_upd);
        }
    }
}

if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    mysqli_query($conn, "DELETE FROM barang WHERE id = $id");
    header("Location: barang.php?hapus_ok=1");
    exit;
}

$kategori_rows = [];
$res_kat = mysqli_query($conn, "SELECT * FROM kategori ORDER BY nama_kategori ASC");
if ($res_kat) {
    while ($rk = mysqli_fetch_assoc($res_kat)) {
        $kategori_rows[] = $rk;
    }
}
$fakultas_list = daftar_fakultas();
$foto_presets  = ['item-1.png', 'item-2.png', 'item-3.png', 'item-4.png', 'item-5.png', 'item-6.png'];

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `rating_ulasan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `peminjaman_id` int(11) NOT NULL UNIQUE,
  `user_id` int(11) NOT NULL,
  `barang_id` int(11) NOT NULL,
  `rating` tinyint(1) NOT NULL,
  `ulasan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$barang = mysqli_query($conn, "SELECT b.*, k.nama_kategori, ROUND(AVG(ru.rating), 1) AS avg_rating, COUNT(ru.id) AS total_ulasan 
    FROM barang b 
    JOIN kategori k ON b.kategori_id = k.id 
    LEFT JOIN rating_ulasan ru ON ru.barang_id = b.id 
    GROUP BY b.id 
    ORDER BY b.id DESC");
?>