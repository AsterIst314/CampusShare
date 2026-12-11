<?php
require_once '../config/koneksi.php';
cek_login('petugas');

// Ambil statistik dalam satu kali query agar lebih efisien
$stat_sql = "SELECT 
    (SELECT COALESCE(SUM(stok_total), 0) FROM barang) AS total_barang,
    COALESCE(SUM(CASE WHEN status = 'menunggu_persetujuan' THEN 1 ELSE 0 END), 0) AS menunggu,
    COALESCE(SUM(CASE WHEN status = 'disetujui_siap_ambil' THEN 1 ELSE 0 END), 0) AS siap_ambil,
    COALESCE(SUM(CASE WHEN status = 'dipinjam' THEN 1 ELSE 0 END), 0) AS sedang_pinjam
    FROM peminjaman";
$stats = mysqli_fetch_assoc(mysqli_query($conn, $stat_sql)) ?: [];

$total_barang  = (int)($stats['total_barang'] ?? 0);
$menunggu      = (int)($stats['menunggu'] ?? 0);
$siap_ambil    = (int)($stats['siap_ambil'] ?? 0);
$sedang_pinjam = (int)($stats['sedang_pinjam'] ?? 0);

$stmt_recent = mysqli_prepare($conn, "SELECT p.*, u.nama_lengkap, u.nim_nip, b.nama_barang 
                                      FROM peminjaman p 
                                      JOIN users u ON p.user_id = u.id 
                                      JOIN barang b ON p.barang_id = b.id 
                                      ORDER BY p.created_at DESC LIMIT 8");
mysqli_stmt_execute($stmt_recent);
$recent = mysqli_stmt_get_result($stmt_recent);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Petugas - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h3 class="fw-bold mb-0">Dashboard Petugas</h3>
                <p class="text-muted small mb-0">Ringkasan aktivitas peminjaman & verifikasi QR Code</p>
            </div>
            <a href="scan_qr.php" class="btn btn-warning fw-bold shadow-sm">
                <i class="bi bi-qr-code-scan me-1"></i> Buka Scanner QR Code
            </a>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm border-start border-4 border-primary">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold">TOTAL UNIT BARANG</div>
                        <h2 class="fw-bold mb-0 mt-1"><?= $total_barang ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm border-start border-4 border-warning">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold">MENUNGGU PERSETUJUAN</div>
                        <h2 class="fw-bold mb-0 mt-1 text-warning"><?= $menunggu ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm border-start border-4 border-info">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold">SIAP DIAMBIL (QR AKTIF)</div>
                        <h2 class="fw-bold mb-0 mt-1 text-info"><?= $siap_ambil ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm border-start border-4 border-success">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold">SEDANG DIPINJAM</div>
                        <h2 class="fw-bold mb-0 mt-1 text-success"><?= $sedang_pinjam ?></h2>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0">Pengajuan Peminjaman Terbaru</h6>
                <a href="peminjaman.php" class="btn btn-sm btn-outline-primary">Lihat Semua</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Kode</th>
                            <th>Peminjam</th>
                            <th>Barang</th>
                            <th>Jumlah</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($r = mysqli_fetch_assoc($recent)): ?>
                        <tr>
                            <td><span class="badge bg-secondary"><?= e($r['kode_transaksi']) ?></span></td>
                            <td>
                                <div class="fw-semibold"><?= e($r['nama_lengkap']) ?></div>
                                <small class="text-muted"><?= e($r['nim_nip']) ?></small>
                            </td>
                            <td><?= e($r['nama_barang']) ?></td>
                            <td><?= $r['jumlah'] ?> unit</td>
                            <td>
                                <?php
                                $badge = [
                                    'menunggu_persetujuan' => 'bg-warning text-dark',
                                    'disetujui_siap_ambil' => 'bg-info text-dark',
                                    'dipinjam'             => 'bg-primary',
                                    'dikembalikan'         => 'bg-success',
                                    'ditolak'              => 'bg-danger'
                                ][$r['status']] ?? 'bg-secondary';
                                ?>
                                <span class="badge <?= $badge ?>"><?= strtoupper(str_replace('_', ' ', $r['status'])) ?></span>
                            </td>
                            <td>
                                <a href="peminjaman.php?detail=<?= $r['id'] ?>" class="btn btn-sm btn-outline-dark">Kelola</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
