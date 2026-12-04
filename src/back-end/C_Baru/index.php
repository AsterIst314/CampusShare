<?php
require_once 'config/koneksi.php';

if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'petugas') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: peminjam/dashboard.php");
    }
    exit;
}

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

// Statistik ringkas untuk Hero
$stat_barang = 0;
$stat_user   = 0;
$stat_trx    = 0;
if ($r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM barang")) {
    $stat_barang = (int)(mysqli_fetch_assoc($r)['c'] ?? 0);
}
if ($r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role = 'peminjam'")) {
    $stat_user = (int)(mysqli_fetch_assoc($r)['c'] ?? 0);
}
if ($r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM peminjaman")) {
    $stat_trx = (int)(mysqli_fetch_assoc($r)['c'] ?? 0);
}

// Ambil daftar kategori & fakultas untuk filter
$kategori_list = [];
$res_kat = mysqli_query($conn, "SELECT id, nama_kategori FROM kategori ORDER BY nama_kategori ASC");
if ($res_kat) {
    while ($rk = mysqli_fetch_assoc($res_kat)) {
        $kategori_list[] = $rk;
    }
}

$fakultas_list = daftar_fakultas();
$res_fak = mysqli_query($conn, "SELECT DISTINCT fakultas FROM barang WHERE fakultas IS NOT NULL AND fakultas <> '' ORDER BY fakultas ASC");
if ($res_fak) {
    while ($rf = mysqli_fetch_assoc($res_fak)) {
        if (!in_array($rf['fakultas'], $fakultas_list, true)) {
            $fakultas_list[] = $rf['fakultas'];
        }
    }
}

// Parameter Search, Filter, dan Urutkan
$q             = trim($_GET['q'] ?? '');
$filter_kat    = (int)($_GET['kategori'] ?? 0);
$filter_barang = trim($_GET['barang_filter'] ?? '');
$filter_fak    = trim($_GET['fakultas'] ?? '');
$urut          = trim($_GET['urut'] ?? 'populer');

$where  = [];
$params = [];
$types  = '';

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = "(b.nama_barang LIKE ? OR b.kode_barang LIKE ? OR b.deskripsi LIKE ? OR k.nama_kategori LIKE ? OR b.fakultas LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= 'sssss';
}

if ($filter_kat > 0) {
    $where[]  = "b.kategori_id = ?";
    $params[] = $filter_kat;
    $types   .= 'i';
}

if ($filter_barang === 'tersedia') {
    $where[] = "b.stok_tersedia > 0";
} elseif ($filter_barang === 'habis') {
    $where[] = "b.stok_tersedia <= 0";
} elseif ($filter_barang === 'baik') {
    $where[] = "b.kondisi = 'Baik'";
} elseif ($filter_barang === 'rusak_ringan') {
    $where[] = "b.kondisi = 'Rusak Ringan'";
}

if ($filter_fak !== '') {
    $where[]  = "b.fakultas = ?";
    $params[] = $filter_fak;
    $types   .= 's';
}

$where_sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

switch ($urut) {
    case 'rating':
        $order_sql = "COALESCE(AVG(ru.rating), 0) DESC, total_ulasan DESC, total_dipinjam DESC, b.id DESC";
        break;
    case 'terbaru':
        $order_sql = "b.id DESC";
        break;
    case 'nama_asc':
        $order_sql = "b.nama_barang ASC";
        break;
    case 'stok':
        $order_sql = "b.stok_tersedia DESC, b.nama_barang ASC";
        break;
    case 'populer':
    default:
        $urut = 'populer';
        $order_sql = "total_dipinjam DESC, COALESCE(AVG(ru.rating), 0) DESC, b.id DESC";
        break;
}

$sql = "SELECT b.*, k.nama_kategori,
        ROUND(AVG(ru.rating), 1) AS avg_rating,
        COUNT(DISTINCT ru.id) AS total_ulasan,
        COUNT(DISTINCT CASE WHEN p.status <> 'ditolak' THEN p.id END) AS total_dipinjam
        FROM barang b
        JOIN kategori k ON b.kategori_id = k.id
        LEFT JOIN rating_ulasan ru ON ru.barang_id = b.id
        LEFT JOIN peminjaman p ON p.barang_id = b.id
        $where_sql
        GROUP BY b.id
        ORDER BY $order_sql";

$barang_rows = [];
$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $barang_rows[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
}

$ada_filter_aktif = ($q !== '' || $filter_kat > 0 || $filter_barang !== '' || $filter_fak !== '' || $urut !== 'populer');
$kat_icons = ['bi-camera-video', 'bi-mic', 'bi-pc-display', 'bi-megaphone', 'bi-box-seam'];
?>