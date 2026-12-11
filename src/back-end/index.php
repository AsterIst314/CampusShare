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
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CampusShare - Pinjam Barang Kampus Lebih Mudah &amp; Transparan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg cs-navbar sticky-top">
        <div class="container">
            <div class="d-flex align-items-center gap-2">
                <a class="navbar-brand" href="index.php">
                    <img src="img/CampusShare Logo.png" alt="CampusShare">
                    <span>CampusShare</span>
                </a>
                <span class="cs-badge-verified d-none d-md-inline-flex">
                    <i class="bi bi-patch-check-fill"></i> Universitas Terverifikasi
                </span>
            </div>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navPublikIndex">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navPublikIndex">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-1">
                    <li class="nav-item"><a class="nav-link active" href="index.php">Beranda</a></li>
                    <li class="nav-item"><a class="nav-link" href="#katalog">Cari Barang</a></li>
                    <li class="nav-item"><a class="nav-link" href="sedang_dipinjam.php">Sedang Dipinjam</a></li>
                </ul>
                <div class="d-flex align-items-center gap-2">
                    <a href="auth/login.php" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">Masuk</a>
                    <a href="auth/register.php" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold">Daftar Gratis</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="cs-hero text-center">
        <div class="container">
            <div class="d-flex justify-content-center flex-wrap gap-2 mb-3">
                <span class="cs-trust-pill"><i class="bi bi-patch-check-fill text-success"></i> Mahasiswa Terverifikasi</span>
                <span class="cs-trust-pill"><i class="bi bi-coin text-warning"></i> Bebas Biaya Sewa Komersial</span>
                <span class="cs-trust-pill"><i class="bi bi-qr-code-scan text-primary"></i> Serah Terima QR Real-Time</span>
            </div>

            <h1 class="display-5 fw-extrabold mb-2" style="font-weight: 800; letter-spacing: -0.02em;">
                Pinjam Barang dengan Mudah<br>
                <span class="text-primary">Sesama Mahasiswa</span>
            </h1>
            <p class="text-muted mx-auto mb-4" style="max-width: 650px; font-size: 1.02rem;">
                Hemat pengeluaran, dukung kolaborasi kampus, dan pinjam kebutuhan kuliah atau kegiatan himpunan secara aman dengan verifikasi QR Code.
            </p>

            <!-- Floating Search Pill -->
            <form method="GET" action="index.php#katalog" class="cs-search-bar-pill mx-auto mb-4" style="max-width: 860px;">
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-5 d-flex align-items-center px-3">
                        <i class="bi bi-search text-muted me-2"></i>
                        <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Mau pinjam proyektor, kamera, mic...">
                    </div>
                    <div class="col-6 col-md-3 border-start-md">
                        <select name="fakultas" class="form-select">
                            <option value="">Semua Fakultas</option>
                            <?php foreach ($fakultas_list as $fak): ?>
                                <option value="<?= e($fak) ?>" <?= $filter_fak === $fak ? 'selected' : '' ?>><?= e($fak) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2 border-start-md">
                        <select name="kategori" class="form-select">
                            <option value="0">Kategori</option>
                            <?php foreach ($kategori_list as $kat): ?>
                                <option value="<?= (int)$kat['id'] ?>" <?= $filter_kat === (int)$kat['id'] ? 'selected' : '' ?>><?= e($kat['nama_kategori']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-grid">
                        <button type="submit" class="btn btn-cs-primary py-2">
                            Cari <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    </div>
                </div>
            </form>

            <!-- Trust Stats -->
            <div class="d-flex justify-content-center flex-wrap gap-4 gap-md-5 pt-2">
                <div class="d-flex align-items-center gap-2 text-start">
                    <span class="cs-cat-icon mb-0" style="width:38px;height:38px;font-size:1rem;"><i class="bi bi-box-seam"></i></span>
                    <div>
                        <div class="fw-bold lh-sm"><?= $stat_barang ?>+</div>
                        <div class="small text-muted">Barang Terdaftar</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 text-start">
                    <span class="cs-cat-icon mb-0" style="width:38px;height:38px;font-size:1rem;"><i class="bi bi-people"></i></span>
                    <div>
                        <div class="fw-bold lh-sm"><?= $stat_user ?>+</div>
                        <div class="small text-muted">Mahasiswa Terdaftar</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 text-start">
                    <span class="cs-cat-icon mb-0 bg-success-subtle text-success" style="width:38px;height:38px;font-size:1rem;"><i class="bi bi-qr-code"></i></span>
                    <div>
                        <div class="fw-bold lh-sm"><?= $stat_trx ?>+</div>
                        <div class="small text-muted">Transaksi QR</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Kategori Populer -->
    <section class="py-5">
        <div class="container">
            <div class="d-flex justify-content-between align-items-end mb-3">
                <div>
                    <div class="text-primary fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.06em;">Jelajah Kebutuhan</div>
                    <h4 class="fw-bold mb-0">Kategori Populer</h4>
                </div>
                <a href="index.php#katalog" class="small fw-semibold text-primary text-decoration-none">Lihat Semua Kategori <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="row g-3">
                <?php foreach ($kategori_list as $idx => $kat): ?>
                <div class="col-6 col-md-3">
                    <a href="index.php?kategori=<?= (int)$kat['id'] ?>#katalog" class="cs-cat-tile">
                        <div class="cs-cat-icon">
                            <i class="bi <?= $kat_icons[$idx % count($kat_icons)] ?>"></i>
                        </div>
                        <div class="fw-bold small mb-1"><?= e($kat['nama_kategori']) ?></div>
                        <div class="text-muted" style="font-size: 0.75rem;">Lihat koleksi</div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Katalog Barang + Search, Filter & Urutkan -->
    <section class="pb-5" id="katalog">
        <div class="container">
            <div class="d-flex flex-wrap justify-content-between align-items-end mb-3 gap-2">
                <div>
                    <div class="text-success fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.06em;">Inventaris Aktif &amp; Siap Ambil</div>
                    <h4 class="fw-bold mb-0">Katalog Barang Kampus</h4>
                </div>
                <div class="d-flex flex-wrap gap-1">
                    <?php
                    $sort_options = [
                        'populer' => 'Paling Populer',
                        'rating'  => 'Rating Tertinggi',
                        'terbaru' => 'Terbaru',
                        'stok'    => 'Stok Terbanyak'
                    ];
                    foreach ($sort_options as $s_key => $s_label):
                        $qs = http_build_query([
                            'q' => $q,
                            'kategori' => $filter_kat,
                            'barang_filter' => $filter_barang,
                            'fakultas' => $filter_fak,
                            'urut' => $s_key
                        ]);
                    ?>
                        <a href="index.php?<?= e($qs) ?>#katalog" class="cs-sort-pill <?= $urut === $s_key ? 'active' : '' ?>">
                            <?= e($s_label) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Panel Filter Lengkap -->
            <div class="cs-card p-3 p-md-4 mb-4">
                <form method="GET" action="index.php#katalog" class="row g-3 align-items-end">
                    <div class="col-12 col-lg-4">
                        <label for="searchInput" class="form-label small fw-semibold mb-1">Cari Barang</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="searchInput" name="q" class="form-control border-start-0 bg-light"
                                   value="<?= e($q) ?>" placeholder="Nama barang, kode, deskripsi...">
                        </div>
                    </div>

                    <div class="col-6 col-md-3 col-lg-2">
                        <label for="filterKategori" class="form-label small fw-semibold mb-1">Kategori</label>
                        <select id="filterKategori" name="kategori" class="form-select bg-light" onchange="this.form.submit()">
                            <option value="0">Semua Kategori</option>
                            <?php foreach ($kategori_list as $kat): ?>
                                <option value="<?= (int)$kat['id'] ?>" <?= $filter_kat === (int)$kat['id'] ? 'selected' : '' ?>>
                                    <?= e($kat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-md-3 col-lg-2">
                        <label for="filterBarang" class="form-label small fw-semibold mb-1">Barang</label>
                        <select id="filterBarang" name="barang_filter" class="form-select bg-light" onchange="this.form.submit()">
                            <option value="" <?= $filter_barang === '' ? 'selected' : '' ?>>Semua Barang</option>
                            <option value="tersedia" <?= $filter_barang === 'tersedia' ? 'selected' : '' ?>>Tersedia (Stok &gt; 0)</option>
                            <option value="habis" <?= $filter_barang === 'habis' ? 'selected' : '' ?>>Stok Habis</option>
                            <option value="baik" <?= $filter_barang === 'baik' ? 'selected' : '' ?>>Kondisi Baik</option>
                            <option value="rusak_ringan" <?= $filter_barang === 'rusak_ringan' ? 'selected' : '' ?>>Kondisi Rusak Ringan</option>
                        </select>
                    </div>

                    <div class="col-6 col-md-3 col-lg-2">
                        <label for="filterFakultas" class="form-label small fw-semibold mb-1">Fakultas</label>
                        <select id="filterFakultas" name="fakultas" class="form-select bg-light" onchange="this.form.submit()">
                            <option value="">Semua Fakultas</option>
                            <?php foreach ($fakultas_list as $fak): ?>
                                <option value="<?= e($fak) ?>" <?= $filter_fak === $fak ? 'selected' : '' ?>>
                                    <?= e($fak) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-md-3 col-lg-2">
                        <label for="sortUrut" class="form-label small fw-semibold mb-1">Urutkan</label>
                        <select id="sortUrut" name="urut" class="form-select bg-light" onchange="this.form.submit()">
                            <option value="populer" <?= $urut === 'populer' ? 'selected' : '' ?>>Paling Populer</option>
                            <option value="rating" <?= $urut === 'rating' ? 'selected' : '' ?>>Rating Tertinggi</option>
                            <option value="terbaru" <?= $urut === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
                            <option value="nama_asc" <?= $urut === 'nama_asc' ? 'selected' : '' ?>>Nama (A - Z)</option>
                            <option value="stok" <?= $urut === 'stok' ? 'selected' : '' ?>>Stok Terbanyak</option>
                        </select>
                    </div>

                    <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
                        <div class="small text-muted">
                            Menampilkan <strong><?= count($barang_rows) ?></strong> barang
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-cs-primary btn-sm px-3">
                                <i class="bi bi-funnel me-1"></i>Terapkan Filter
                            </button>
                            <?php if ($ada_filter_aktif): ?>
                                <a href="index.php#katalog" class="btn btn-outline-secondary btn-sm px-3 rounded-3">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>

            <?php if (count($barang_rows) === 0): ?>
                <div class="cs-card text-center py-5">
                    <div class="card-body">
                        <i class="bi bi-search fs-1 text-muted d-block mb-2"></i>
                        <h5 class="fw-bold mb-1">Barang tidak ditemukan</h5>
                        <p class="text-muted small mb-3">Tidak ada inventaris yang cocok dengan kata kunci atau filter yang Anda pilih.</p>
                        <a href="index.php#katalog" class="btn btn-cs-primary btn-sm px-4">Tampilkan Semua Barang</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($barang_rows as $row):
                        $foto_url = barang_foto_url($row['foto'] ?? '', $row['id'], '');
                    ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="cs-card cs-card-hover h-100 d-flex flex-column">
                            <div class="cs-item-img-wrap">
                                <img src="<?= e($foto_url) ?>" alt="<?= e($row['nama_barang']) ?>">
                                <?php if ($row['stok_tersedia'] > 0): ?>
                                    <span class="cs-status-pill cs-status-tersedia">
                                        <span class="rounded-circle bg-success d-inline-block" style="width:7px;height:7px;"></span> Tersedia
                                    </span>
                                <?php else: ?>
                                    <span class="cs-status-pill cs-status-habis">
                                        <span class="rounded-circle bg-danger d-inline-block" style="width:7px;height:7px;"></span> Stok Habis
                                    </span>
                                <?php endif; ?>
                                <span class="cs-overlay-right-pill">Stok: <?= (int)$row['stok_tersedia'] ?>/<?= (int)$row['stok_total'] ?></span>
                            </div>

                            <div class="p-3 p-md-4 flex-grow-1 d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                                    <span class="badge rounded-pill" style="background-color: var(--cs-primary-soft); color: var(--cs-primary); font-size: 0.72rem;">
                                        <i class="bi bi-building me-1"></i><?= e($row['fakultas'] ?: 'Unit Pusat / Umum') ?>
                                    </span>
                                    <span class="small fw-bold text-dark">
                                        <i class="bi bi-star-fill text-warning me-1"></i><?= $row['total_ulasan'] > 0 ? $row['avg_rating'] : 'Baru' ?>
                                    </span>
                                </div>

                                <h6 class="fw-bold mb-1" style="font-size: 1.05rem;"><?= e($row['nama_barang']) ?></h6>
                                <div class="small text-muted mb-2"><?= e($row['nama_kategori']) ?> &bull; <?= e($row['kode_barang']) ?></div>
                                <p class="text-muted small mb-3 flex-grow-1"><?= e($row['deskripsi']) ?></p>

                                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                    <span class="small fw-semibold text-danger">
                                        <i class="bi bi-fire me-1"></i><?= (int)$row['total_dipinjam'] ?>x dipinjam
                                    </span>
                                    <a href="auth/login.php" class="btn btn-cs-primary btn-sm px-3">
                                        Ajukan Pinjam
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Bagaimana CampusShare Bekerja -->
    <section class="py-5">
        <div class="container">
            <div class="p-4 p-md-5 rounded-4" style="background-color: #EFF6FF; border: 1px solid #DBEAFE;">
                <div class="text-center mb-4">
                    <div class="text-primary fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.06em;">Aman, Terpantau &amp; Bebas Ribet</div>
                    <h4 class="fw-bold mb-1">Bagaimana CampusShare Bekerja?</h4>
                    <p class="text-muted small mb-0">Semua transaksi peminjaman dijamin dengan verifikasi akun kampus dan QR Code.</p>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="cs-card p-4 h-100">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white fw-bold mb-3" style="width:32px;height:32px;">1</div>
                            <h6 class="fw-bold mb-2">Cari &amp; Ajukan Pinjaman</h6>
                            <p class="text-muted small mb-0">Telusuri barang berdasarkan kategori atau fakultas, lalu ajukan peminjaman langsung dari katalog.</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="cs-card p-4 h-100">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white fw-bold mb-3" style="width:32px;height:32px;">2</div>
                            <h6 class="fw-bold mb-2">Chat &amp; Scan QR Kampus</h6>
                            <p class="text-muted small mb-0">Koordinasi lewat fitur chat dan tunjukkan tiket QR Code otomatis kepada petugas saat serah terima.</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="cs-card p-4 h-100">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white fw-bold mb-3" style="width:32px;height:32px;">3</div>
                            <h6 class="fw-bold mb-2">Kembalikan &amp; Beri Ulasan</h6>
                            <p class="text-muted small mb-0">Kembalikan barang tepat waktu dengan scan QR pengembalian dan berikan rating kondisi barang.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Dipercaya Mahasiswa Lintas Fakultas -->
    <section class="py-4">
        <div class="container">
            <div class="text-center mb-4">
                <div class="text-primary fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.06em;">Cerita Pengguna</div>
                <h4 class="fw-bold mb-0">Dipercaya Mahasiswa Lintas Fakultas</h4>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="cs-card p-4 h-100">
                        <div class="text-warning small mb-2"><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i></div>
                        <p class="small text-muted mb-3">"Kemarin butuh proyektor &amp; kamera mendadak untuk acara himpunan. Pinjam lewat CampusShare cuma butuh beberapa menit proses serah terima QR-nya."</p>
                        <div class="d-flex align-items-center gap-2">
                            <img src="img/people/person-1.png" alt="Fajar" class="rounded-circle" style="width:36px;height:36px;object-fit:cover;">
                            <div>
                                <div class="fw-bold small">Fajar Prasetyo</div>
                                <div class="text-muted" style="font-size:0.75rem;">Fakultas Teknik</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="cs-card p-4 h-100">
                        <div class="text-warning small mb-2"><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i></div>
                        <p class="small text-muted mb-3">"Stok barang terlihat real-time, bisa filter per fakultas dan lihat rating barang sebelum pinjam. Sangat membantu kegiatan UKM!"</p>
                        <div class="d-flex align-items-center gap-2">
                            <img src="img/people/person-2.png" alt="Nabila" class="rounded-circle" style="width:36px;height:36px;object-fit:cover;">
                            <div>
                                <div class="fw-bold small">Nabila Putri</div>
                                <div class="text-muted" style="font-size:0.75rem;">Fakultas Ilmu Komputer</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="cs-card p-4 h-100">
                        <div class="text-warning small mb-2"><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i></div>
                        <p class="small text-muted mb-3">"Untuk kegiatan workshop organisasi, kami butuh mic wireless tambahan. Lewat CampusShare semua aman dan terkoordinasi rapi."</p>
                        <div class="d-flex align-items-center gap-2">
                            <img src="img/people/person-3.png" alt="Ilham" class="rounded-circle" style="width:36px;height:36px;object-fit:cover;">
                            <div>
                                <div class="fw-bold small">Ilham Ramadhan</div>
                                <div class="text-muted" style="font-size:0.75rem;">Fakultas Ekonomi &amp; Bisnis</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Bottom CTA Banner -->
    <section class="py-4">
        <div class="container">
            <div class="cs-cta-banner d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <span class="badge bg-white bg-opacity-25 text-white rounded-pill px-3 py-1 mb-2">Inisiatif Kampus Kolaboratif</span>
                    <h4 class="fw-bold mb-1">Siap Meminjam Inventaris Kampus?</h4>
                    <p class="mb-0 text-white-50 small">Masuk menggunakan akun mahasiswa Anda dan dapatkan tiket QR Code otomatis.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="auth/login.php" class="btn btn-light text-primary fw-bold px-4 rounded-3">Masuk Sekarang</a>
                    <a href="#katalog" class="btn btn-outline-light fw-semibold px-4 rounded-3">Cari Kebutuhan Kuliah</a>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="cs-footer">
        <div class="container">
            <div class="row g-4 pb-4 border-bottom">
                <div class="col-lg-5">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <img src="img/CampusShare Logo.png" alt="CampusShare" style="height:28px;">
                        <span class="fw-bold text-dark fs-5">CampusShare</span>
                    </div>
                    <p class="small mb-2">Platform peminjaman dan berbagi perlengkapan akademik antar mahasiswa &amp; unit kampus terverifikasi QR Code.</p>
                    <div class="small text-primary fw-semibold"><i class="bi bi-shield-check me-1"></i>Peminjaman Terjamin dengan QR Code Kampus</div>
                </div>
                <div class="col-6 col-lg-2">
                    <h6 class="fw-bold text-dark small mb-3">Tautan Cepat</h6>
                    <ul class="list-unstyled d-flex flex-column gap-2 mb-0">
                        <li><a href="index.php">Beranda</a></li>
                        <li><a href="#katalog">Eksplorasi Barang</a></li>
                        <li><a href="sedang_dipinjam.php">Sedang Dipinjam</a></li>
                    </ul>
                </div>
                <div class="col-6 col-lg-3">
                    <h6 class="fw-bold text-dark small mb-3">Kategori Populer</h6>
                    <ul class="list-unstyled d-flex flex-column gap-2 mb-0">
                        <?php foreach (array_slice($kategori_list, 0, 4) as $kat): ?>
                            <li><a href="index.php?kategori=<?= (int)$kat['id'] ?>#katalog"><?= e($kat['nama_kategori']) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="col-12 col-lg-2">
                    <h6 class="fw-bold text-dark small mb-3">Akses Akun</h6>
                    <ul class="list-unstyled d-flex flex-column gap-2 mb-0">
                        <li><a href="auth/login.php">Masuk</a></li>
                        <li><a href="auth/register.php">Daftar Peminjam</a></li>
                    </ul>
                </div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center pt-3 small">
                <span>&copy; <?= date('Y') ?> CampusShare. Sistem Peminjaman &amp; Pengembalian Barang QR Code.</span>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
