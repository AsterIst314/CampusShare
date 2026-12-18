<?php
require_once '../config/koneksi.php';
cek_login('peminjam');

$pesan_sukses = '';
$pesan_error  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_pinjam'])) {
    $user_id    = $_SESSION['user_id'];
    $barang_id  = (int)$_POST['barang_id'];
    $jumlah     = (int)$_POST['jumlah'];
    $tgl_pinjam = mysqli_real_escape_string($conn, $_POST['tgl_pinjam']);
    $tgl_kembali= mysqli_real_escape_string($conn, $_POST['tgl_kembali_rencana']);
    $keperluan  = mysqli_real_escape_string($conn, trim($_POST['keperluan']));

    $brg = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM barang WHERE id = $barang_id"));
    if ($brg && $brg['kondisi'] === 'Perbaikan') {
        $pesan_error = "Barang sedang dalam perbaikan dan belum dapat dipinjam.";
    } elseif ($brg && $brg['stok_tersedia'] >= $jumlah && $jumlah > 0) {
        $kode_trx = "TRX-" . date('Ymd') . "-" . strtoupper(substr(uniqid(), -4));
        $qr_token = "CSQR-" . bin2hex(random_bytes(8));

        $sql = "INSERT INTO peminjaman (kode_transaksi, qr_token, user_id, barang_id, jumlah, tgl_pinjam, tgl_kembali_rencana, keperluan, status)
                VALUES ('$kode_trx', '$qr_token', $user_id, $barang_id, $jumlah, '$tgl_pinjam', '$tgl_kembali', '$keperluan', 'menunggu_persetujuan')";
        if (mysqli_query($conn, $sql)) {
            header("Location: riwayat.php?baru=" . urlencode($kode_trx));
            exit;
        } else {
            $pesan_error = "Gagal mengajukan peminjaman: " . mysqli_error($conn);
        }
    } else {
        $pesan_error = "Stok barang tidak mencukupi!";
    }
}

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `rating_ulasan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `peminjaman_id` int(11) NOT NULL UNIQUE,
  `user_id` int(11) NOT NULL,
  `barang_id` int(11) NOT NULL,
  `rating` tinyint(1) NOT NULL,
  `ulasan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`barang_id`) REFERENCES `barang`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Katalog Barang - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <!-- Breadcrumb & Status Bar -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 small">
                    <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none text-muted">Beranda</a></li>
                    <li class="breadcrumb-item active fw-semibold text-dark" aria-current="page">Katalog Barang Kampus</li>
                </ol>
            </nav>
            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1">
                <i class="bi bi-qr-code-scan me-1"></i>Verifikasi QR Kampus Aktif
            </span>
        </div>

        <?php if ($pesan_error): ?>
            <div class="alert alert-danger rounded-3 small"><?= e($pesan_error) ?></div>
        <?php endif; ?>

        <!-- Top Search Bar -->
        <form method="GET" action="dashboard.php" id="formCatalogFilter">
            <input type="hidden" name="urut" value="<?= e($urut) ?>">
            <div class="cs-card p-2 p-md-3 mb-4">
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-6">
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" name="q" class="form-control border-start-0 bg-light"
                                   value="<?= e($q) ?>" placeholder="Cari proyektor, kamera, mic, kabel, atau kode barang...">
                        </div>
                    </div>
                    <div class="col-8 col-md-4">
                        <select name="fakultas" class="form-select bg-light" onchange="this.form.submit()">
                            <option value="">Semua Fakultas</option>
                            <?php foreach ($fakultas_list as $fak): ?>
                                <option value="<?= e($fak) ?>" <?= $filter_fak === $fak ? 'selected' : '' ?>><?= e($fak) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4 col-md-2 d-grid">
                        <button type="submit" class="btn btn-cs-primary">
                            <i class="bi bi-funnel me-1"></i>Terapkan
                        </button>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <!-- Sidebar Filter (Kiri) -->
                <div class="col-lg-3">
                    <div class="cs-card p-3 p-md-4 sticky-lg-top" style="top: 84px;">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fw-bold mb-0"><i class="bi bi-sliders2 me-2 text-primary"></i>Filter Barang</h6>
                            <?php if ($ada_filter_aktif): ?>
                                <a href="dashboard.php" class="small text-primary text-decoration-none fw-semibold">Reset Semua</a>
                            <?php endif; ?>
                        </div>

                        <!-- Filter Status / Kondisi Barang -->
                        <div class="mb-4">
                            <div class="small fw-bold text-dark mb-2">Status &amp; Kondisi Barang</div>
                            <?php
                            $barang_opts = [
                                ''             => 'Semua Barang',
                                'tersedia'     => 'Hanya Tersedia',
                                'habis'        => 'Stok Habis',
                                'baik'         => 'Kondisi Baik',
                                'rusak_ringan' => 'Kondisi Rusak Ringan'
                            ];
                            foreach ($barang_opts as $b_val => $b_label):
                            ?>
                            <div class="form-check mb-1 small">
                                <input class="form-check-input" type="radio" name="barang_filter"
                                       id="bf_<?= e($b_val ?: 'all') ?>" value="<?= e($b_val) ?>"
                                       <?= $filter_barang === $b_val ? 'checked' : '' ?>
                                       onchange="this.form.submit()">
                                <label class="form-check-label" for="bf_<?= e($b_val ?: 'all') ?>">
                                    <?= e($b_label) ?>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <hr class="opacity-25 my-3">

                        <!-- Filter Kategori -->
                        <div class="mb-3">
                            <div class="small fw-bold text-dark mb-2">Kategori Barang</div>
                            <div class="form-check mb-1 small">
                                <input class="form-check-input" type="radio" name="kategori" id="kat_0" value="0"
                                       <?= $filter_kat === 0 ? 'checked' : '' ?> onchange="this.form.submit()">
                                <label class="form-check-label" for="kat_0">Semua Kategori</label>
                            </div>
                            <?php foreach ($kategori_list as $kat): ?>
                            <div class="form-check mb-1 small">
                                <input class="form-check-input" type="radio" name="kategori"
                                       id="kat_<?= (int)$kat['id'] ?>" value="<?= (int)$kat['id'] ?>"
                                       <?= $filter_kat === (int)$kat['id'] ? 'checked' : '' ?>
                                       onchange="this.form.submit()">
                                <label class="form-check-label" for="kat_<?= (int)$kat['id'] ?>">
                                    <?= e($kat['nama_kategori']) ?>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="p-3 rounded-3 small mt-3" style="background-color: var(--cs-primary-soft); color: var(--cs-primary);">
                            <i class="bi bi-info-circle me-1"></i>
                            Tiket QR Code otomatis diterbitkan setelah pengajuan dikirim.
                        </div>
                    </div>
                </div>

                <!-- Main Grid & Sort (Kanan) -->
                <div class="col-lg-9">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                        <div class="small text-muted">
                            Menampilkan <strong class="text-dark"><?= count($barang_rows) ?> barang</strong> tersedia untuk dipilih
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <span class="small text-muted me-1">Urutkan:</span>
                            <?php
                            $sort_options = [
                                'populer'  => 'Paling Populer',
                                'rating'   => 'Rating Tertinggi',
                                'terbaru'  => 'Terbaru',
                                'nama_asc' => 'Nama (A-Z)',
                                'stok'     => 'Stok Terbanyak'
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
                                <a href="dashboard.php?<?= e($qs) ?>" class="cs-sort-pill <?= $urut === $s_key ? 'active' : '' ?>">
                                    <?= e($s_label) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if (count($barang_rows) === 0): ?>
                        <div class="cs-card text-center py-5">
                            <div class="card-body">
                                <i class="bi bi-search fs-1 text-muted d-block mb-2"></i>
                                <h5 class="fw-bold mb-1">Barang tidak ditemukan</h5>
                                <p class="text-muted small mb-3">Tidak ada inventaris yang cocok dengan kata kunci atau filter yang Anda pilih.</p>
                                <a href="dashboard.php" class="btn btn-cs-primary btn-sm px-4">Tampilkan Semua Barang</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="row g-3 g-md-4">
                            <?php foreach ($barang_rows as $b):
                                $foto_url = barang_foto_url($b['foto'] ?? '', $b['id'], '../');
                            ?>
                            <div class="col-md-6 col-xl-4">
                                <div class="cs-card cs-card-hover h-100 d-flex flex-column">
                                    <div class="cs-item-img-wrap">
                                        <img src="<?= e($foto_url) ?>" alt="<?= e($b['nama_barang']) ?>">
                                        <?php if ($b['stok_tersedia'] > 0): ?>
                                            <span class="cs-status-pill cs-status-tersedia">
                                                <span class="rounded-circle bg-success d-inline-block" style="width:7px;height:7px;"></span> Tersedia
                                            </span>
                                        <?php else: ?>
                                            <span class="cs-status-pill cs-status-habis">
                                                <span class="rounded-circle bg-danger d-inline-block" style="width:7px;height:7px;"></span> Stok Habis
                                            </span>
                                        <?php endif; ?>
                                        <span class="cs-overlay-right-pill">Stok: <?= (int)$b['stok_tersedia'] ?>/<?= (int)$b['stok_total'] ?></span>
                                    </div>

                                    <div class="p-3 flex-grow-1 d-flex flex-column">
                                        <div class="d-flex justify-content-between align-items-center mb-2 gap-1">
                                            <span class="badge rounded-pill" style="background-color: var(--cs-primary-soft); color: var(--cs-primary); font-size: 0.7rem;">
                                                <i class="bi bi-building me-1"></i><?= e($b['fakultas'] ?: 'Unit Pusat / Umum') ?>
                                            </span>
                                            <span class="small fw-bold text-dark">
                                                <i class="bi bi-star-fill text-warning me-1"></i><?= $b['total_ulasan'] > 0 ? $b['avg_rating'] : 'Baru' ?>
                                            </span>
                                        </div>

                                        <h6 class="fw-bold mb-1"><?= e($b['nama_barang']) ?></h6>
                                        <div class="text-muted mb-2" style="font-size: 0.76rem;"><?= e($b['nama_kategori']) ?> &bull; <?= e($b['kode_barang']) ?></div>
                                        <p class="text-muted small mb-3 flex-grow-1"><?= e($b['deskripsi']) ?></p>

                                        <div class="d-flex justify-content-between align-items-center mb-2 pt-2 border-top small">
                                            <span class="text-danger fw-semibold">
                                                <i class="bi bi-fire me-1"></i><?= (int)$b['total_dipinjam'] ?>x dipinjam
                                            </span>
                                            <span class="text-muted">Kondisi: <?= e($b['kondisi']) ?></span>
                                        </div>

                                        <?php if ($b['kondisi'] === 'Perbaikan'): ?>
                                            <button type="button" class="btn btn-warning w-100 btn-sm py-2 fw-semibold" disabled>
                                                <i class="bi bi-tools me-1"></i>Sedang Perbaikan
                                            </button>
                                        <?php elseif ($b['stok_tersedia'] > 0): ?>
                                            <button type="button" class="btn btn-cs-primary w-100 btn-sm py-2"
                                                    onclick='bukaModalPinjam(<?= json_encode([
                                                        "id" => (int)$b["id"],
                                                        "nama" => $b["nama_barang"],
                                                        "stok" => (int)$b["stok_tersedia"],
                                                        "kondisi" => $b["kondisi"],
                                                        "kategori" => $b["nama_kategori"],
                                                        "fakultas" => $b["fakultas"] ?: "Unit Pusat / Umum",
                                                        "deskripsi" => $b["deskripsi"] ?? "",
                                                        "foto" => $foto_url
                                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                <i class="bi bi-plus-circle me-1"></i>Ajukan Peminjaman
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-secondary w-100 btn-sm py-2" disabled>Stok Habis</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Modal Pengajuan Pinjam -->
    <div class="modal fade" id="modalPinjam" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-qr-code-scan text-primary me-2"></i>Form Peminjaman Barang</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="barang_id" id="modal_barang_id">
                    <div class="d-flex gap-3 p-3 rounded-3 bg-light border mb-3 align-items-center">
                        <img id="modal_foto_barang" src="../img/items/item-1.png" alt="Foto Barang"
                             class="rounded-3 border flex-shrink-0" style="width:96px;height:76px;object-fit:cover;">
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap gap-1 mb-1">
                                <span id="modal_kondisi_badge" class="badge bg-success-subtle text-success">Kondisi: Baik</span>
                                <span id="modal_fakultas_badge" class="badge bg-primary-subtle text-primary">Fakultas</span>
                            </div>
                            <h6 id="modal_nama_barang_text" class="fw-bold mb-1 text-truncate">Nama Barang</h6>
                            <div id="modal_meta_barang" class="small text-muted">Stok tersedia: 0 unit</div>
                            <div id="modal_deskripsi_barang" class="small text-muted mt-1" style="font-size:0.78rem;"></div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Jumlah Pinjam</label>
                        <input type="number" name="jumlah" id="modal_jumlah" class="form-control" value="1" min="1" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-semibold">Waktu Ambil</label>
                            <input type="datetime-local" name="tgl_pinjam" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-semibold">Rencana Kembali</label>
                            <input type="datetime-local" name="tgl_kembali_rencana" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Keperluan / Kegiatan</label>
                        <textarea name="keperluan" class="form-control" rows="2" placeholder="Contoh: Kegiatan Seminar Himpunan di Aula..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top-0 px-4 pb-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="ajukan_pinjam" class="btn btn-cs-primary px-4">Kirim Pengajuan &amp; Buat QR</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function bukaModalPinjam(item) {
            document.getElementById('modal_barang_id').value = item.id;
            document.getElementById('modal_foto_barang').src = item.foto;
            document.getElementById('modal_nama_barang_text').textContent = item.nama;
            document.getElementById('modal_fakultas_badge').textContent = item.fakultas;
            document.getElementById('modal_meta_barang').textContent = item.kategori + ' • Stok tersedia: ' + item.stok + ' unit';
            document.getElementById('modal_deskripsi_barang').textContent = item.deskripsi || '';

            const kondBadge = document.getElementById('modal_kondisi_badge');
            kondBadge.textContent = 'Kondisi: ' + item.kondisi;
            kondBadge.className = 'badge ' + (item.kondisi === 'Baik'
                ? 'bg-success-subtle text-success'
                : 'bg-warning-subtle text-warning-emphasis');

            const jmlInput = document.getElementById('modal_jumlah');
            jmlInput.max = item.stok;
            jmlInput.value = 1;
            new bootstrap.Modal(document.getElementById('modalPinjam')).show();
        }
    </script>
</body>
</html>
