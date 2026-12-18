<?php
require_once '../config/koneksi.php';
cek_login('petugas');

// Aksi Setujui atau Tolak
if (isset($_GET['aksi']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $aksi = $_GET['aksi'];

    $q = mysqli_query($conn, "SELECT * FROM peminjaman WHERE id = $id");
    if ($p = mysqli_fetch_assoc($q)) {
        $barang_id = $p['barang_id'];
        $jumlah    = (int)$p['jumlah'];

        if ($aksi === 'setujui' && $p['status'] === 'menunggu_persetujuan') {
            $brg = mysqli_fetch_assoc(mysqli_query($conn, "SELECT stok_tersedia FROM barang WHERE id = $barang_id"));
            if ($brg['stok_tersedia'] >= $jumlah) {
                mysqli_query($conn, "UPDATE barang SET stok_tersedia = stok_tersedia - $jumlah WHERE id = $barang_id");
                mysqli_query($conn, "UPDATE peminjaman SET status = 'disetujui_siap_ambil' WHERE id = $id");
                $msg = "Peminjaman disetujui! QR Code peminjam kini aktif untuk pengambilan barang.";
            } else {
                $err = "Stok barang tidak mencukupi!";
            }
        } elseif ($aksi === 'tolak' && $p['status'] === 'menunggu_persetujuan') {
            mysqli_query($conn, "UPDATE peminjaman SET status = 'ditolak' WHERE id = $id");
            $msg = "Pengajuan peminjaman ditolak.";
        }
    }
}

$my_admin_id = (int)$_SESSION['user_id'];
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `chat_pesan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `peminjaman_id` int(11) NOT NULL,
  `pengirim_id` int(11) NOT NULL,
  `pesan` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$col_cp_adm = mysqli_query($conn, "SHOW COLUMNS FROM `chat_pesan` LIKE 'is_read'");
if ($col_cp_adm && mysqli_num_rows($col_cp_adm) === 0) {
    mysqli_query($conn, "ALTER TABLE `chat_pesan` ADD COLUMN `is_read` tinyint(1) NOT NULL DEFAULT 0 AFTER `pesan`");
}
$list = mysqli_query($conn, "SELECT p.*, u.nama_lengkap, u.nim_nip, u.no_hp, b.nama_barang,
                             (SELECT COUNT(*) FROM chat_pesan cp WHERE cp.peminjaman_id = p.id AND cp.pengirim_id != $my_admin_id AND cp.is_read = 0) AS unread_chat 
                             FROM peminjaman p 
                             JOIN users u ON p.user_id = u.id 
                             JOIN barang b ON p.barang_id = b.id 
                             ORDER BY p.created_at DESC");
?>