<?php
require_once '../config/koneksi.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Hanya petugas yang dapat memindai QR.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$token = mysqli_real_escape_string($conn, trim($input['token'] ?? ''));

if (empty($token)) {
    echo json_encode(['status' => 'error', 'message' => 'Token QR kosong atau tidak terbaca.']);
    exit;
}

// Cari berdasarkan qr_token atau kode_transaksi
$query = mysqli_query($conn, "SELECT p.*, u.nama_lengkap, u.nim_nip, b.nama_barang, b.id as id_barang 
                              FROM peminjaman p 
                              JOIN users u ON p.user_id = u.id 
                              JOIN barang b ON p.barang_id = b.id 
                              WHERE p.qr_token = '$token' OR p.kode_transaksi = '$token' LIMIT 1");

if ($data = mysqli_fetch_assoc($query)) {
    $id_pinjam = $data['id'];
    $id_barang = $data['id_barang'];
    $jumlah    = (int)$data['jumlah'];
    $status    = $data['status'];

    if ($status === 'disetujui_siap_ambil') {
        // Proses SERAH TERIMA (Ambil Barang)
        mysqli_query($conn, "UPDATE peminjaman SET status = 'dipinjam' WHERE id = $id_pinjam");
        echo json_encode([
            'status' => 'success',
            'title' => 'Serah Terima Berhasil (Barang Diambil)',
            'message' => 'Status peminjaman telah diubah menjadi SEDANG DIPINJAM.',
            'detail' => [
                'kode_transaksi' => $data['kode_transaksi'],
                'nama_lengkap'   => $data['nama_lengkap'],
                'nim_nip'        => $data['nim_nip'],
                'nama_barang'    => $data['nama_barang'],
                'jumlah'         => $jumlah,
                'status_baru'    => 'DIPINJAM'
            ]
        ]);
    } elseif ($status === 'dipinjam') {
        // Proses PENGEMBALIAN BARANG -> Kembalikan Stok
        $now = date('Y-m-d H:i:s');
        mysqli_query($conn, "UPDATE peminjaman SET status = 'dikembalikan', tgl_kembali_aktual = '$now' WHERE id = $id_pinjam");
        mysqli_query($conn, "UPDATE barang SET stok_tersedia = stok_tersedia + $jumlah WHERE id = $id_barang");

        echo json_encode([
            'status' => 'success',
            'title' => 'Pengembalian Berhasil (Stok Bertambah)',
            'message' => "Barang telah dikembalikan pada $now dan stok otomatis ditambahkan.",
            'detail' => [
                'kode_transaksi' => $data['kode_transaksi'],
                'nama_lengkap'   => $data['nama_lengkap'],
                'nim_nip'        => $data['nim_nip'],
                'nama_barang'    => $data['nama_barang'],
                'jumlah'         => $jumlah,
                'status_baru'    => 'DIKEMBALIKAN'
            ]
        ]);
    } elseif ($status === 'menunggu_persetujuan') {
        echo json_encode([
            'status' => 'error',
            'message' => 'Pengajuan ini masih berstatus MENUNGGU PERSETUJUAN. Setujui terlebih dahulu di menu Data Peminjaman sebelum serah terima.'
        ]);
    } elseif ($status === 'dikembalikan') {
        echo json_encode([
            'status' => 'error',
            'message' => 'Transaksi ini sudah selesai (Barang sudah dikembalikan sebelumnya).'
        ]);
    } else {
        echo json_encode([
            'status' => 'error',
            'message' => 'Transaksi berstatus DITOLAK dan tidak dapat diproses.'
        ]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'QR Code tidak valid atau data transaksi tidak ditemukan.']);
}
?>
