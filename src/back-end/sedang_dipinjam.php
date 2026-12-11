<?php
require_once 'config/koneksi.php';

$is_logged_in = isset($_SESSION['user_id']);
$my_id        = $is_logged_in ? (int)$_SESSION['user_id'] : 0;
$my_role      = $_SESSION['role'] ?? '';
$filter       = $_GET['filter'] ?? 'semua';

if ($filter === 'saya' && $my_id > 0) {
    $stmt = mysqli_prepare($conn, "SELECT p.*, u.id AS peminjam_id, u.nama_lengkap, u.nim_nip, b.id AS barang_id, b.kode_barang, b.nama_barang, k.nama_kategori
                                   FROM peminjaman p
                                   JOIN users u ON p.user_id = u.id
                                   JOIN barang b ON p.barang_id = b.id
                                   JOIN kategori k ON b.kategori_id = k.id
                                   WHERE p.status = 'dipinjam' AND p.user_id = ?
                                   ORDER BY p.tgl_kembali_rencana ASC");
    mysqli_stmt_bind_param($stmt, "i", $my_id);
} else {
    $stmt = mysqli_prepare($conn, "SELECT p.*, u.id AS peminjam_id, u.nama_lengkap, u.nim_nip, b.id AS barang_id, b.kode_barang, b.nama_barang, k.nama_kategori
                                   FROM peminjaman p
                                   JOIN users u ON p.user_id = u.id
                                   JOIN barang b ON p.barang_id = b.id
                                   JOIN kategori k ON b.kategori_id = k.id
                                   WHERE p.status = 'dipinjam'
                                   ORDER BY p.tgl_kembali_rencana ASC");
}

mysqli_stmt_execute($stmt);
$query = mysqli_stmt_get_result($stmt);

$daftar_dipinjam = [];
$total_unit_dipinjam = 0;
while ($row = mysqli_fetch_assoc($query)) {
    $daftar_dipinjam[] = $row;
    $total_unit_dipinjam += (int)$row['jumlah'];
}
mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sedang Dipinjam - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <?php if ($is_logged_in && $my_role === 'peminjam'): ?>
        <nav class="navbar navbar-expand-lg cs-navbar sticky-top">
            <div class="container">
                <div class="d-flex align-items-center gap-2">
                    <a class="navbar-brand" href="peminjam/dashboard.php">
                        <img src="img/CampusShare Logo.png" alt="CampusShare">
                        <span>CampusShare</span>
                    </a>
                    <span class="cs-badge-verified d-none d-md-inline-flex"><i class="bi bi-patch-check-fill"></i> Universitas Terverifikasi</span>
                </div>
                <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navPeminjam"><span class="navbar-toggler-icon"></span></button>
                <div class="collapse navbar-collapse" id="navPeminjam">
                    <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-1">
                        <li class="nav-item"><a class="nav-link" href="peminjam/dashboard.php"><i class="bi bi-grid me-1"></i>Katalog Barang</a></li>
                        <li class="nav-item"><a class="nav-link d-inline-flex align-items-center" href="peminjam/riwayat.php"><i class="bi bi-qr-code me-1"></i>Riwayat &amp; QR<span id="navTrxUnreadDot" class="d-none ms-1 bg-danger border border-light rounded-circle" style="width:8px;height:8px;"></span></a></li>
                        <li class="nav-item"><a class="nav-link active" href="sedang_dipinjam.php"><i class="bi bi-hourglass-split me-1"></i>Sedang Dipinjam</a></li>
                        <li class="nav-item"><a class="nav-link d-inline-flex align-items-center" href="peminjam/chat.php"><i class="bi bi-chat-dots me-1"></i>Pesan / Chat<span id="navMhsUnreadDot" class="d-none ms-1 bg-danger border border-light rounded-circle" style="width:8px;height:8px;"></span></a></li>
                        <li class="nav-item"><a class="nav-link" href="peminjam/profil.php"><i class="bi bi-person-gear me-1"></i>Edit Profil</a></li>
                    </ul>
                    <div class="d-flex align-items-center gap-2">
                        <a href="peminjam/profil.php" class="cs-user-chip"><img src="<?= e(user_foto_url($_SESSION['foto_profil'] ?? '', '')) ?>" alt="Profil"><span><?= e($_SESSION['nama']) ?></span></a>
                        <a href="auth/logout.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold">Keluar</a>
                    </div>
                </div>
            </div>
        </nav>
    <?php elseif ($is_logged_in && $my_role === 'petugas'): ?>
        <nav class="navbar navbar-expand-lg cs-navbar sticky-top">
            <div class="container">
                <div class="d-flex align-items-center gap-2">
                    <a class="navbar-brand" href="admin/dashboard.php">
                        <img src="img/CampusShare Logo.png" alt="CampusShare">
                        <span>CampusShare</span>
                    </a>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-2 py-1 fw-semibold" style="font-size: 0.72rem;"><i class="bi bi-shield-check me-1"></i>Petugas</span>
                </div>
                <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navAdmin"><span class="navbar-toggler-icon"></span></button>
                <div class="collapse navbar-collapse" id="navAdmin">
                    <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-1">
                        <li class="nav-item"><a class="nav-link" href="admin/dashboard.php"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a></li>
                        <li class="nav-item"><a class="nav-link" href="admin/scan_qr.php"><i class="bi bi-qr-code-scan me-1"></i>Scan QR</a></li>
                        <li class="nav-item"><a class="nav-link d-inline-flex align-items-center" href="admin/peminjaman.php"><i class="bi bi-clipboard-check me-1"></i>Peminjaman<span id="navTrxUnreadDot" class="d-none ms-1 bg-danger border border-light rounded-circle" style="width:8px;height:8px;"></span></a></li>
                        <li class="nav-item"><a class="nav-link active" href="sedang_dipinjam.php"><i class="bi bi-hourglass-split me-1"></i>Dipinjam</a></li>
                        <li class="nav-item"><a class="nav-link" href="admin/barang.php"><i class="bi bi-box-seam me-1"></i>Kelola Barang</a></li>
                        <li class="nav-item"><a class="nav-link" href="admin/profil.php"><i class="bi bi-person-gear me-1"></i>Edit Profil</a></li>
                    </ul>
                    <div class="d-flex align-items-center gap-2">
                        <a href="admin/profil.php" class="cs-user-chip"><img src="<?= e(user_foto_url($_SESSION['foto_profil'] ?? '', '')) ?>" alt="Profil"><span><?= e($_SESSION['nama']) ?></span></a>
                        <a href="auth/logout.php" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold">Keluar</a>
                    </div>
                </div>
            </div>
        </nav>
    <?php else: ?>
        <nav class="navbar navbar-expand-lg cs-navbar sticky-top">
            <div class="container">
                <div class="d-flex align-items-center gap-2">
                    <a class="navbar-brand" href="index.php">
                        <img src="img/CampusShare Logo.png" alt="CampusShare">
                        <span>CampusShare</span>
                    </a>
                    <span class="cs-badge-verified d-none d-md-inline-flex"><i class="bi bi-patch-check-fill"></i> Universitas Terverifikasi</span>
                </div>
                <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navPublik"><span class="navbar-toggler-icon"></span></button>
                <div class="collapse navbar-collapse" id="navPublik">
                    <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-1">
                        <li class="nav-item"><a class="nav-link" href="index.php">Beranda</a></li>
                        <li class="nav-item"><a class="nav-link" href="index.php#katalog">Cari Barang</a></li>
                        <li class="nav-item"><a class="nav-link active" href="sedang_dipinjam.php">Sedang Dipinjam</a></li>
                    </ul>
                    <div class="d-flex align-items-center gap-2">
                        <a href="auth/login.php" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">Masuk</a>
                        <a href="auth/register.php" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold">Daftar Gratis</a>
                    </div>
                </div>
            </div>
        </nav>
    <?php endif; ?>

    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h3 class="fw-bold mb-1"><i class="bi bi-hourglass-split text-primary me-2"></i>Daftar Barang Sedang Dipinjam</h3>
                <p class="text-muted small mb-0">Transparansi inventaris kampus: siapa saja yang sedang meminjam barang, estimasi kembali, dan kontak chat pribadi.</p>
            </div>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <?php if ($is_logged_in && $my_role === 'peminjam'): ?>
                <div class="btn-group btn-group-sm" role="group">
                    <a href="?filter=semua" class="btn <?= $filter !== 'saya' ? 'btn-primary' : 'btn-outline-primary' ?>">Semua Peminjam</a>
                    <a href="?filter=saya" class="btn <?= $filter === 'saya' ? 'btn-primary' : 'btn-outline-primary' ?>">Pinjaman Saya</a>
                </div>
                <?php endif; ?>
                <input type="text" id="cariDipinjam" class="form-control form-control-sm w-auto" placeholder="Cari barang / peminjam...">
            </div>
        </div>

        <!-- Ringkasan Singkat -->
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm border-start border-4 border-primary">
                    <div class="card-body py-3">
                        <div class="text-muted small fw-semibold">TOTAL TRANSAKSI AKTIF DIPINJAM</div>
                        <h3 class="fw-bold mb-0 mt-1 text-primary"><?= count($daftar_dipinjam) ?> Transaksi</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm border-start border-4 border-warning">
                    <div class="card-body py-3">
                        <div class="text-muted small fw-semibold">TOTAL UNIT BARANG SEDANG DIGUNAKAN</div>
                        <h3 class="fw-bold mb-0 mt-1 text-dark"><?= $total_unit_dipinjam ?> Unit</h3>
                    </div>
                </div>
            </div>
        </div>

        <?php if (count($daftar_dipinjam) === 0): ?>
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body text-center py-5">
                    <i class="bi bi-check2-circle text-success fs-1"></i>
                    <h5 class="fw-bold mt-2 mb-1">Tidak Ada Barang yang Sedang Dipinjam</h5>
                    <p class="text-muted small mb-3">Semua stok inventaris saat ini tersedia di ruang penyimpanan.</p>
                    <a href="<?= $is_logged_in ? ($my_role === 'petugas' ? 'admin/dashboard.php' : 'peminjam/dashboard.php') : 'index.php' ?>" class="btn btn-primary btn-sm fw-semibold">Lihat Katalog Barang</a>
                </div>
            </div>
        <?php else: ?>
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelSedangDipinjam">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Barang</th>
                                <th>Jumlah</th>
                                <th>Peminjam</th>
                                <th>Waktu Ambil</th>
                                <th>Estimasi Kembali</th>
                                <th>Chat Pribadi / Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($daftar_dipinjam as $item): 
                                $is_mine = ($is_logged_in && (int)$item['peminjam_id'] === $my_id);
                                $terlambat = (strtotime($item['tgl_kembali_rencana']) < time());
                                $chat_link = "peminjam/chat.php?user=" . (int)$item['peminjam_id'] . "&barang=" . (int)$item['barang_id'];
                            ?>
                            <tr class="dipinjam-row" data-search="<?= strtolower(e($item['kode_transaksi'] . ' ' . $item['kode_barang'] . ' ' . $item['nama_barang'] . ' ' . $item['nama_lengkap'] . ' ' . $item['nim_nip'])) ?>">
                                <td>
                                    <span class="badge bg-dark font-monospace"><?= e($item['kode_transaksi']) ?></span>
                                    <div class="small text-muted mt-1"><?= e($item['kode_barang']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-bold"><?= e($item['nama_barang']) ?></div>
                                    <span class="badge bg-primary-subtle text-primary"><?= e($item['nama_kategori']) ?></span>
                                    <?php if (!empty($item['keperluan'])): ?>
                                        <div class="small text-muted mt-1"><i class="bi bi-info-circle me-1"></i><?= e($item['keperluan']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-primary"><?= (int)$item['jumlah'] ?> Unit</span></td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e($item['nama_lengkap']) ?>
                                        <?php if ($is_mine): ?>
                                            <span class="badge bg-success ms-1">Anda</span>
                                        <?php endif; ?>
                                    </div>
                                    <small class="text-muted">NIM: <?= e($item['nim_nip']) ?></small>
                                </td>
                                <td class="small"><?= date('d M Y, H:i', strtotime($item['tgl_pinjam'])) ?></td>
                                <td class="small">
                                    <span class="fw-semibold <?= $terlambat ? 'text-danger' : 'text-dark' ?>">
                                        <?= date('d M Y, H:i', strtotime($item['tgl_kembali_rencana'])) ?>
                                    </span>
                                    <?php if ($terlambat): ?>
                                        <div><span class="badge bg-danger">Melewati Jadwal</span></div>
                                    <?php else: ?>
                                        <div><span class="badge bg-warning text-dark">Sedang Dipinjam</span></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($is_mine): ?>
                                        <a href="peminjam/riwayat.php" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-qr-code me-1"></i> Tiket QR Saya
                                        </a>
                                    <?php elseif ($is_logged_in && $my_role === 'peminjam'): ?>
                                        <a href="<?= $chat_link ?>" class="btn btn-sm btn-success fw-semibold">
                                            <i class="bi bi-chat-dots-fill me-1"></i> Chat Pribadi
                                        </a>
                                    <?php elseif (!$is_logged_in): ?>
                                        <a href="auth/login.php?redirect=<?= urlencode($chat_link) ?>" class="btn btn-sm btn-outline-success fw-semibold">
                                            <i class="bi bi-chat-dots-fill me-1"></i> Chat Pribadi
                                        </a>
                                    <?php else: ?>
                                        <a href="admin/peminjaman.php" class="btn btn-sm btn-outline-dark">
                                            <i class="bi bi-clipboard-check me-1"></i> Detail
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php if ($is_logged_in): ?><script>window.CS_NOTIF_API = "api/chat_transaksi.php?unread_summary=1";</script><script src="assets/chat_notif.js"></script><?php endif; ?>
    <script>
        const inputCari = document.getElementById('cariDipinjam');
        if (inputCari) {
            inputCari.addEventListener('input', function() {
                const kw = this.value.toLowerCase().trim();
                document.querySelectorAll('.dipinjam-row').forEach(row => {
                    const text = row.getAttribute('data-search') || '';
                    row.style.display = text.includes(kw) ? '' : 'none';
                });
            });
        }
    </script>
</body>
</html>
