<?php
require_once 'config/koneksi.php';

$is_logged_in = isset($_SESSION['user_id']);
$my_id = $is_logged_in ? (int)$_SESSION['user_id'] : 0;
$my_role = $_SESSION['role'] ?? '';

$filter = $_GET['filter'] ?? 'semua';
$where_extra = ($filter === 'saya' && $my_id > 0) ? "AND p.user_id = $my_id" : "";

$query = mysqli_query($conn, "SELECT p.*, u.id AS peminjam_id, u.nama_lengkap, u.nim_nip, b.id AS barang_id, b.kode_barang, b.nama_barang, k.nama_kategori
                              FROM peminjaman p
                              JOIN users u ON p.user_id = u.id
                              JOIN barang b ON p.barang_id = b.id
                              JOIN kategori k ON b.kategori_id = k.id
                              WHERE p.status = 'dipinjam' $where_extra
                              ORDER BY p.tgl_kembali_rencana ASC");

$daftar_dipinjam = [];
$total_unit_dipinjam = 0;
while ($row = mysqli_fetch_assoc($query)) {
    $daftar_dipinjam[] = $row;
    $total_unit_dipinjam += (int)$row['jumlah'];
}
?>