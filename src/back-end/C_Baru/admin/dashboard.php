<?php
require_once '../config/koneksi.php';
cek_login('petugas');

$total_barang   = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(stok_total) as total FROM barang"))['total'] ?? 0;
$menunggu       = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM peminjaman WHERE status='menunggu_persetujuan'"))['total'] ?? 0;
$siap_ambil     = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM peminjaman WHERE status='disetujui_siap_ambil'"))['total'] ?? 0;
$sedang_pinjam  = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM peminjaman WHERE status='dipinjam'"))['total'] ?? 0;

$recent = mysqli_query($conn, "SELECT p.*, u.nama_lengkap, u.nim_nip, b.nama_barang 
                               FROM peminjaman p 
                               JOIN users u ON p.user_id = u.id 
                               JOIN barang b ON p.barang_id = b.id 
                               ORDER BY p.created_at DESC LIMIT 8");
?>