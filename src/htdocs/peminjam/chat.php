<?php
require_once '../config/koneksi.php';
cek_login('peminjam');

$my_id = (int)$_SESSION['user_id'];

// Pastikan tabel & kolom tambahan tersedia
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `chat_mahasiswa` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pengirim_id` int(11) NOT NULL,
  `penerima_id` int(11) NOT NULL,
  `barang_id` int(11) DEFAULT NULL,
  `pesan` text NOT NULL,
  `lampiran_foto` varchar(255) DEFAULT NULL,
  `is_edited` tinyint(1) NOT NULL DEFAULT 0,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`pengirim_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`penerima_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`barang_id`) REFERENCES `barang`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$col_check = mysqli_query($conn, "SHOW COLUMNS FROM `chat_mahasiswa` LIKE 'barang_id'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    mysqli_query($conn, "ALTER TABLE `chat_mahasiswa` ADD COLUMN `barang_id` int(11) DEFAULT NULL AFTER `penerima_id`");
}
$col_foto = mysqli_query($conn, "SHOW COLUMNS FROM `chat_mahasiswa` LIKE 'lampiran_foto'");
if ($col_foto && mysqli_num_rows($col_foto) === 0) {
    mysqli_query($conn, "ALTER TABLE `chat_mahasiswa` ADD COLUMN `lampiran_foto` varchar(255) DEFAULT NULL AFTER `pesan`");
}
$col_edit = mysqli_query($conn, "SHOW COLUMNS FROM `chat_mahasiswa` LIKE 'is_edited'");
if ($col_edit && mysqli_num_rows($col_edit) === 0) {
    mysqli_query($conn, "ALTER TABLE `chat_mahasiswa` ADD COLUMN `is_edited` tinyint(1) NOT NULL DEFAULT 0 AFTER `lampiran_foto`");
}

// Ambil seluruh daftar barang pinjaman dari tabel barang
$brg_query = mysqli_query($conn, "SELECT b.*, k.nama_kategori 
                                FROM barang b 
                                JOIN kategori k ON b.kategori_id = k.id 
                                ORDER BY b.nama_barang ASC");
$daftar_barang = [];
$barang_map = [];
while ($b = mysqli_fetch_assoc($brg_query)) {
    $b['foto_url'] = barang_foto_url($b['foto'] ?? '', $b['id'], '../');
    $daftar_barang[] = $b;
    $barang_map[(int)$b['id']] = $b;
}

// Ambil daftar sesama mahasiswa (role = peminjam) selain diri sendiri
$mhs_query = mysqli_query($conn, "SELECT u.id, u.nama_lengkap, u.nim_nip, u.fakultas, u.email, u.no_hp, u.foto_profil,
    (SELECT COUNT(*) FROM chat_mahasiswa c WHERE c.pengirim_id = u.id AND c.penerima_id = $my_id AND c.is_read = 0) AS unread_count,
    (SELECT c.pesan FROM chat_mahasiswa c 
     WHERE (c.pengirim_id = $my_id AND c.penerima_id = u.id) OR (c.pengirim_id = u.id AND c.penerima_id = $my_id) 
     ORDER BY c.id DESC LIMIT 1) AS last_msg,
    (SELECT c.created_at FROM chat_mahasiswa c 
     WHERE (c.pengirim_id = $my_id AND c.penerima_id = u.id) OR (c.pengirim_id = u.id AND c.penerima_id = $my_id) 
     ORDER BY c.id DESC LIMIT 1) AS last_time
    FROM users u 
    WHERE u.role = 'peminjam' AND u.id != $my_id 
    ORDER BY last_time DESC, u.nama_lengkap ASC");

$daftar_mhs = [];
$total_unread_all = 0;
while ($m = mysqli_fetch_assoc($mhs_query)) {
    $total_unread_all += (int)$m['unread_count'];
    $daftar_mhs[] = $m;
}

$active_id = isset($_GET['user']) ? (int)$_GET['user'] : (count($daftar_mhs) > 0 ? (int)$daftar_mhs[0]['id'] : 0);
$preselect_barang_id = isset($_GET['barang']) ? (int)$_GET['barang'] : 0;
$active_user = null;
foreach ($daftar_mhs as $m) {
    if ((int)$m['id'] === $active_id) {
        $active_user = $m;
        break;
    }
}

$detail_barang = ($preselect_barang_id > 0 && isset($barang_map[$preselect_barang_id]))
    ? $barang_map[$preselect_barang_id]
    : (count($daftar_barang) > 0 ? $daftar_barang[0] : null);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesan Masuk &amp; Chat Mahasiswa - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .chat-shell {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }
        .chat-col-left, .chat-col-center, .chat-col-right {
            min-height: 620px;
        }
        .user-list {
            max-height: 500px;
            overflow-y: auto;
        }
        .chat-messages {
            height: 410px;
            overflow-y: auto;
            background-color: #f8fafc;
        }
        .mhs-item {
            border-left: 3px solid transparent;
            transition: background-color 0.15s ease;
        }
        .mhs-item.active {
            background-color: #eff6ff !important;
            color: #0f172a !important;
            border-color: #e2e8f0 !important;
            border-left: 3px solid #1d63ed !important;
        }
        .bubble-me {
            background-color: #eff6ff;
            color: #0f172a;
            border: 1px solid #dbeafe;
            border-radius: 14px 14px 4px 14px;
        }
        .bubble-other {
            background-color: #ffffff;
            color: #0f172a;
            border: 1px solid #e2e8f0;
            border-radius: 14px 14px 14px 4px;
        }
        .chat-avatar-sm {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid #e2e8f0;
            cursor: pointer;
        }
        .chat-quick-chip {
            border: 1px solid #e2e8f0;
            background: #fff;
            color: #475569;
            font-size: 0.76rem;
            font-weight: 500;
            border-radius: 999px;
            padding: 0.3rem 0.75rem;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .chat-quick-chip:hover {
            border-color: #1d63ed;
            color: #1d63ed;
            background: #eff6ff;
        }
        .chat-input-pill {
            border-top: 1px solid #e2e8f0;
            background: #fff;
        }
        .chat-icon-btn {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #475569;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s ease;
        }
        .chat-icon-btn:hover {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1d63ed;
        }
        .chat-send-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #1d63ed;
            color: #fff;
            border: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .chat-send-btn:hover {
            background: #154ec4;
        }
        .chat-img-attach {
            max-width: 220px;
            max-height: 180px;
            border-radius: 10px;
            object-fit: cover;
            cursor: pointer;
            border: 1px solid #e2e8f0;
        }
        .filter-tab-pill {
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.25rem 0.7rem;
            border-radius: 999px;
            border: 1px solid #e2e8f0;
            background: #fff;
            color: #64748b;
            cursor: pointer;
        }
        .filter-tab-pill.active {
            background: #1d63ed;
            border-color: #1d63ed;
            color: #fff;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container-fluid px-3 px-lg-4 py-3">
        <div class="chat-shell">
            <div class="row g-0">
                <!-- KOLOM KIRI: Pesan Masuk -->
                <div class="col-lg-3 border-end chat-col-left d-flex flex-column bg-white">
                    <div class="p-3 border-bottom">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <h5 class="fw-bold mb-0">Pesan Masuk</h5>
                                <span class="badge bg-primary rounded-pill"><?= $total_unread_all ?></span>
                            </div>
                            <a href="../sedang_dipinjam.php" class="text-muted" title="Lihat barang sedang dipinjam"><i class="bi bi-pencil-square"></i></a>
                        </div>
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="cariMahasiswa" class="form-control bg-light border-start-0" placeholder="Cari percakapan...">
                        </div>
                        <div class="d-flex gap-1 flex-wrap">
                            <button type="button" class="filter-tab-pill active" onclick="filterKontak('semua', this)">Semua (<?= count($daftar_mhs) ?>)</button>
                            <button type="button" class="filter-tab-pill" onclick="filterKontak('unread', this)">Belum Dibaca</button>
                        </div>
                    </div>

                    <div class="user-list flex-grow-1" id="listMahasiswa">
                        <?php if (count($daftar_mhs) === 0): ?>
                            <div class="p-4 text-center text-muted small">
                                Belum ada akun mahasiswa lain terdaftar.
                            </div>
                        <?php else: ?>
                            <?php foreach ($daftar_mhs as $m):
                                $isActive = ((int)$m['id'] === $active_id);
                                $m_foto = user_foto_url($m['foto_profil'] ?? '', '../');
                                $unread = (int)$m['unread_count'];
                            ?>
                            <a href="?user=<?= (int)$m['id'] ?>"
                               class="list-group-item list-group-item-action p-3 border-bottom mhs-item <?= $isActive ? 'active' : '' ?>"
                               data-unread="<?= $unread > 0 ? '1' : '0' ?>"
                               data-search="<?= strtolower(e($m['nama_lengkap'] . ' ' . $m['nim_nip'] . ' ' . ($m['fakultas'] ?? ''))) ?>">
                                <div class="d-flex align-items-start gap-2">
                                    <div class="position-relative flex-shrink-0">
                                        <img src="<?= e($m_foto) ?>" alt="<?= e($m['nama_lengkap']) ?>" class="rounded-circle border bg-white" style="width:42px;height:42px;object-fit:cover;">
                                        <span class="position-absolute bottom-0 end-0 bg-success border border-white rounded-circle" style="width:10px;height:10px;"></span>
                                    </div>
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="d-flex justify-content-between align-items-center gap-1">
                                            <span class="fw-bold small text-truncate"><?= e($m['nama_lengkap']) ?></span>
                                            <small class="text-muted" style="font-size:0.7rem;">
                                                <?= !empty($m['last_time']) ? date('H:i', strtotime($m['last_time'])) : '' ?>
                                            </small>
                                        </div>
                                        <div class="text-muted text-truncate" style="font-size:0.74rem;">
                                            <?= e($m['fakultas'] ?: 'Mahasiswa') ?> &bull; <?= e($m['nim_nip']) ?>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-1 gap-1">
                                            <span class="text-truncate small text-secondary" style="font-size:0.77rem;">
                                                <?= !empty($m['last_msg']) ? e($m['last_msg']) : 'Belum ada pesan' ?>
                                            </span>
                                            <?php if ($unread > 0 && !$isActive): ?>
                                                <span class="badge bg-primary rounded-pill" style="font-size:0.68rem;"><?= $unread ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- KOLOM TENGAH: Area Percakapan -->
                <div class="col-lg-6 border-end chat-col-center d-flex flex-column bg-white">
                    <?php if ($active_user):
                        $active_foto = user_foto_url($active_user['foto_profil'] ?? '', '../');
                        $active_profil_json = json_encode([
                            'nama' => $active_user['nama_lengkap'],
                            'nim' => $active_user['nim_nip'],
                            'fakultas' => $active_user['fakultas'] ?: 'Belum diisi',
                            'email' => $active_user['email'],
                            'no_hp' => $active_user['no_hp'] ?: '-',
                            'foto' => $active_foto
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                    ?>
                        <!-- Chat Header dengan Titik Tiga di Pojok Kanan Atas -->
                        <div class="p-3 border-bottom d-flex justify-content-between align-items-center bg-white">
                            <div class="d-flex align-items-center gap-2">
                                <img src="<?= e($active_foto) ?>" alt="<?= e($active_user['nama_lengkap']) ?>"
                                     class="rounded-circle border" style="width:42px;height:42px;object-fit:cover;cursor:pointer;"
                                     onclick='bukaModalProfilPengirim(<?= $active_profil_json ?>)'>
                                <div>
                                    <div class="fw-bold small d-flex align-items-center gap-1">
                                        <span><?= e($active_user['nama_lengkap']) ?></span>
                                        <i class="bi bi-patch-check-fill text-primary" title="Mahasiswa Terverifikasi"></i>
                                    </div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        <?= e($active_user['fakultas'] ?: 'Mahasiswa') ?> &bull; NIM: <?= e($active_user['nim_nip']) ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Titik Tiga Pojok Kanan Atas -->
                            <div class="dropdown">
                                <button class="btn btn-sm btn-light border rounded-circle d-inline-flex align-items-center justify-content-center"
                                        style="width:34px;height:34px;" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Opsi Chat">
                                    <i class="bi bi-three-dots-vertical"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 small">
                                    <li>
                                        <button class="dropdown-item" type="button" onclick='bukaModalProfilPengirim(<?= $active_profil_json ?>)'>
                                            <i class="bi bi-person-badge text-primary me-2"></i>Lihat Profil Pengirim
                                        </button>
                                    </li>
                                    <li>
                                        <button class="dropdown-item" type="button" onclick="editPesanTerakhirSaya()">
                                            <i class="bi bi-pencil-square text-primary me-2"></i>Edit Pesan Terakhir Saya
                                        </button>
                                    </li>
                                    <li>
                                        <button class="dropdown-item" type="button" onclick="muatPesan()">
                                            <i class="bi bi-arrow-clockwise text-secondary me-2"></i>Muat Ulang Percakapan
                                        </button>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <button class="dropdown-item text-danger" type="button" onclick="bersihkanChatSaya()">
                                            <i class="bi bi-trash me-2"></i>Hapus Semua Chat Saya
                                        </button>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Banner Keamanan + Info Barang Terpilih -->
                        <div class="px-3 pt-2 pb-2 bg-light border-bottom">
                            <div class="text-center text-primary bg-primary-subtle rounded-pill py-1 px-3 mb-2 mx-auto" style="font-size:0.73rem; max-width: fit-content;">
                                <i class="bi bi-shield-check me-1"></i>Percakapan aman antar mahasiswa kampus. Gunakan bahasa yang santun.
                            </div>
                            <div id="selectedBarangBar" class="bg-white border rounded-3 p-2 d-none justify-content-between align-items-center gap-2">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <img id="selectedBarangImg" src="../img/items/item-1.png" alt="Barang" class="rounded-2 border" style="width:40px;height:32px;object-fit:cover;">
                                    <div class="min-w-0">
                                        <div id="selectedBarangText" class="fw-bold small text-truncate"></div>
                                        <div class="text-muted" style="font-size:0.72rem;">Topik barang terlampir pada pesan berikutnya</div>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-success-subtle text-success rounded-pill">Aktif</span>
                                    <button type="button" class="btn-close btn-sm" onclick="clearSelectedBarang()" aria-label="Batal"></button>
                                </div>
                            </div>
                        </div>

                        <!-- Daftar Pesan -->
                        <div id="chatMessages" class="p-3 chat-messages d-flex flex-column gap-3 flex-grow-1">
                            <div class="text-center text-muted small my-auto">Memuat percakapan...</div>
                        </div>

                        <!-- Quick Replies & Input Bar (Kamera + Upload + Teks + Kirim) -->
                        <div class="chat-input-pill p-3">
                            <!-- Preview Lampiran Foto / Kamera -->
                            <div id="lampiranPreviewBar" class="d-none align-items-center justify-content-between bg-light border rounded-3 p-2 mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <img id="lampiranPreviewImg" src="" alt="Preview" class="rounded-2 border" style="width:48px;height:40px;object-fit:cover;">
                                    <div class="small">
                                        <div class="fw-semibold" id="lampiranPreviewName">Foto siap dikirim</div>
                                        <div class="text-muted" style="font-size:0.72rem;">Klik kirim untuk melampirkan foto ini</div>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" onclick="hapusLampiranPending()">
                                    <i class="bi bi-x-lg"></i> Batal
                                </button>
                            </div>

                            <!-- Quick Reply Chips -->
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                <button type="button" class="chat-quick-chip" onclick="isiCepat('Saya sudah sampai titik temu')">
                                    <i class="bi bi-geo-alt me-1"></i>Saya sudah sampai titik temu
                                </button>
                                <button type="button" class="chat-quick-chip" onclick="isiCepat('Saya terlambat 10 menit')">
                                    <i class="bi bi-clock me-1"></i>Saya terlambat 10 menit
                                </button>
                                <button type="button" class="chat-quick-chip" onclick="isiCepat('Konfirmasi QR Code serah terima')">
                                    <i class="bi bi-qr-code me-1"></i>Konfirmasi QR Code
                                </button>
                            </div>

                            <form id="chatForm" class="d-flex align-items-center gap-2">
                                <input type="hidden" id="penerimaId" value="<?= (int)$active_user['id'] ?>">
                                <input type="hidden" id="cameraImageData" value="">
                                <input type="file" id="inputLampiranFoto" class="d-none" accept="image/png,image/jpeg,image/webp,image/gif" onchange="handlePilihFileFoto(this)">

                                <!-- Tombol Upload Foto -->
                                <button type="button" class="chat-icon-btn" onclick="document.getElementById('inputLampiranFoto').click()" title="Upload Foto">
                                    <i class="bi bi-image"></i>
                                </button>

                                <!-- Tombol Kamera -->
                                <button type="button" class="chat-icon-btn" onclick="bukaKameraModal()" title="Ambil Foto dari Kamera">
                                    <i class="bi bi-camera"></i>
                                </button>

                                <input type="text" id="inputPesan" class="form-control rounded-pill bg-light px-3"
                                       placeholder="Ketik pesan ke <?= e($active_user['nama_lengkap']) ?>..." autocomplete="off">

                                <button type="submit" class="chat-send-btn" title="Kirim Pesan">
                                    <i class="bi bi-send-fill"></i>
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="d-flex align-items-center justify-content-center h-100 text-muted small p-4 text-center">
                            Pilih mahasiswa di sebelah kiri untuk mulai mengobrol.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- KOLOM KANAN: Detail Pinjam & Pilih Topik Barang -->
                <div class="col-lg-3 chat-col-right bg-white p-3 d-flex flex-column gap-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold mb-0">Detail Pinjam</h6>
                        <span class="text-primary small fw-semibold">#Katalog</span>
                    </div>

                    <?php if ($detail_barang): ?>
                    <div>
                        <img id="detailBarangImg" src="<?= e($detail_barang['foto_url']) ?>" alt="<?= e($detail_barang['nama_barang']) ?>"
                             class="w-100 rounded-3 border mb-2" style="height:145px;object-fit:cover;">
                        <h6 id="detailBarangNama" class="fw-bold mb-1"><?= e($detail_barang['nama_barang']) ?></h6>
                        <p id="detailBarangDesk" class="text-muted small mb-2"><?= e($detail_barang['deskripsi']) ?></p>
                        <div class="d-flex justify-content-between small py-1 border-top">
                            <span class="text-muted">Fakultas</span>
                            <span id="detailBarangFak" class="fw-semibold"><?= e($detail_barang['fakultas'] ?: 'Unit Pusat / Umum') ?></span>
                        </div>
                        <div class="d-flex justify-content-between small py-1 border-top">
                            <span class="text-muted">Stok Tersedia</span>
                            <span id="detailBarangStok" class="fw-semibold text-success"><?= (int)$detail_barang['stok_tersedia'] ?> / <?= (int)$detail_barang['stok_total'] ?> unit</span>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div>
                        <label for="selectBarangChat" class="form-label small fw-bold mb-1">Lampirkan Topik Barang</label>
                        <select id="selectBarangChat" class="form-select form-select-sm bg-light">
                            <option value="">-- Pilih Barang (Opsional) --</option>
                            <?php foreach ($daftar_barang as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"
                                        data-foto="<?= e($b['foto_url']) ?>"
                                        data-nama="<?= e($b['nama_barang']) ?>"
                                        data-desk="<?= e($b['deskripsi']) ?>"
                                        data-fak="<?= e($b['fakultas'] ?: 'Unit Pusat / Umum') ?>"
                                        data-stok="<?= (int)$b['stok_tersedia'] ?> / <?= (int)$b['stok_total'] ?> unit"
                                        <?= ($preselect_barang_id === (int)$b['id']) ? 'selected' : '' ?>>
                                    <?= e($b['kode_barang']) ?> - <?= e($b['nama_barang']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="d-grid gap-2">
                        <a href="riwayat.php" class="btn btn-cs-primary btn-sm py-2">
                            <i class="bi bi-qr-code me-1"></i>Buka Tiket QR &amp; Riwayat
                        </a>
                        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm py-2 rounded-3">
                            <i class="bi bi-grid me-1"></i>Lihat Katalog Barang
                        </a>
                    </div>

                    <div class="p-3 rounded-3 mt-auto small" style="background-color: #eff6ff; border: 1px solid #dbeafe;">
                        <div class="fw-bold text-primary mb-1"><i class="bi bi-shield-lock me-1"></i>Protokol Keamanan</div>
                        <div class="text-muted" style="font-size:0.76rem;">
                            Pastikan cek fisik barang bersama dan lakukan scan QR Code saat serah terima di kampus.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Profil Pengirim -->
    <div class="modal fade" id="modalProfilPengirim" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-person-badge text-primary me-2"></i>Profil Pengirim</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4 text-center">
                    <img id="mp_foto" src="../img/people/user-icon.png" alt="Profil" class="rounded-circle border shadow-sm mb-3" style="width:90px;height:90px;object-fit:cover;">
                    <h5 id="mp_nama" class="fw-bold mb-1">-</h5>
                    <span class="cs-badge-verified mb-3"><i class="bi bi-patch-check-fill"></i> Mahasiswa Terverifikasi</span>
                    <div class="text-start bg-light rounded-3 p-3 border mt-2 d-flex flex-column gap-2 small">
                        <div><i class="bi bi-card-heading text-primary me-2"></i><strong>NIM / NIP:</strong> <span id="mp_nim">-</span></div>
                        <div><i class="bi bi-building text-primary me-2"></i><strong>Fakultas:</strong> <span id="mp_fakultas">-</span></div>
                        <div><i class="bi bi-envelope text-primary me-2"></i><strong>Email:</strong> <span id="mp_email">-</span></div>
                        <div><i class="bi bi-whatsapp text-success me-2"></i><strong>No. WhatsApp:</strong> <span id="mp_hp">-</span></div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 px-4 pb-4">
                    <a id="mp_wa_link" href="#" target="_blank" class="btn btn-success btn-sm rounded-pill px-3 d-none">
                        <i class="bi bi-whatsapp me-1"></i>Hubungi via WhatsApp
                    </a>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Kamera Live -->
    <div class="modal fade" id="modalKameraChat" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-camera text-primary me-2"></i>Ambil Foto Kamera</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3 text-center">
                    <div id="kameraError" class="alert alert-warning small d-none text-start">
                        Kamera browser tidak tersedia atau izin ditolak. Gunakan tombol pilih foto kamera perangkat di bawah.
                    </div>
                    <video id="videoKamera" autoplay playsinline class="w-100 rounded-3 bg-dark border" style="max-height:300px;object-fit:cover;"></video>
                    <canvas id="canvasKamera" class="d-none"></canvas>
                    <div class="mt-3 d-flex justify-content-center gap-2 flex-wrap">
                        <button type="button" id="btnJepret" class="btn btn-cs-primary px-4" onclick="jepretKamera()">
                            <i class="bi bi-camera-fill me-1"></i>Ambil Foto
                        </button>
                        <label class="btn btn-outline-secondary mb-0">
                            <i class="bi bi-phone me-1"></i>Kamera Perangkat
                            <input type="file" accept="image/*" capture="environment" class="d-none" onchange="handleKameraFallback(this)">
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Edit Pesan -->
    <div class="modal fade" id="modalEditPesan" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form id="formEditPesan" class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Pesan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" id="editPesanId">
                    <label for="editPesanTeks" class="form-label small fw-semibold">Isi Pesan</label>
                    <textarea id="editPesanTeks" class="form-control bg-light" rows="3" required></textarea>
                </div>
                <div class="modal-footer border-top-0 px-4 pb-4">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-cs-primary btn-sm rounded-pill px-4">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Zoom Foto Lampiran -->
    <div class="modal fade" id="modalZoomFoto" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 bg-transparent">
                <div class="modal-body text-center p-0 position-relative">
                    <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3 bg-dark rounded-circle p-2" data-bs-dismiss="modal"></button>
                    <img id="zoomFotoImg" src="" alt="Foto Lampiran" class="img-fluid rounded-4 shadow-lg">
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const searchInput = document.getElementById('cariMahasiswa');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const kw = this.value.toLowerCase().trim();
                document.querySelectorAll('.mhs-item').forEach(item => {
                    const text = item.getAttribute('data-search') || '';
                    item.style.display = text.includes(kw) ? '' : 'none';
                });
            });
        }

        function filterKontak(mode, btn) {
            document.querySelectorAll('.filter-tab-pill').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            document.querySelectorAll('.mhs-item').forEach(item => {
                if (mode === 'unread') {
                    item.style.display = item.getAttribute('data-unread') === '1' ? '' : 'none';
                } else {
                    item.style.display = '';
                }
            });
        }

        const penerimaInput = document.getElementById('penerimaId');
        const chatBox = document.getElementById('chatMessages');
        const chatForm = document.getElementById('chatForm');
        const inputPesan = document.getElementById('inputPesan');
        const selectBarangChat = document.getElementById('selectBarangChat');
        const selectedBarangBar = document.getElementById('selectedBarangBar');
        const selectedBarangText = document.getElementById('selectedBarangText');
        const selectedBarangImg = document.getElementById('selectedBarangImg');
        let latestMessagesMap = {};
        let latestMessagesArr = [];
        let cameraStream = null;

        function updateSelectedBarangBar() {
            if (!selectBarangChat || !selectedBarangBar || !selectedBarangText) return;
            if (selectBarangChat.value) {
                const opt = selectBarangChat.options[selectBarangChat.selectedIndex];
                selectedBarangText.textContent = opt.text;
                if (selectedBarangImg && opt.dataset.foto) selectedBarangImg.src = opt.dataset.foto;
                selectedBarangBar.classList.remove('d-none');
                selectedBarangBar.classList.add('d-flex');

                if (opt.dataset.nama) {
                    const imgEl = document.getElementById('detailBarangImg');
                    const namaEl = document.getElementById('detailBarangNama');
                    const deskEl = document.getElementById('detailBarangDesk');
                    const fakEl = document.getElementById('detailBarangFak');
                    const stokEl = document.getElementById('detailBarangStok');
                    if (imgEl && opt.dataset.foto) imgEl.src = opt.dataset.foto;
                    if (namaEl) namaEl.textContent = opt.dataset.nama;
                    if (deskEl) deskEl.textContent = opt.dataset.desk || '';
                    if (fakEl) fakEl.textContent = opt.dataset.fak || '';
                    if (stokEl) stokEl.textContent = opt.dataset.stok || '';
                }
            } else {
                selectedBarangBar.classList.add('d-none');
                selectedBarangBar.classList.remove('d-flex');
            }
        }

        function clearSelectedBarang() {
            if (!selectBarangChat) return;
            selectBarangChat.value = '';
            updateSelectedBarangBar();
        }

        if (selectBarangChat) {
            selectBarangChat.addEventListener('change', updateSelectedBarangBar);
            if (selectBarangChat.value) {
                updateSelectedBarangBar();
                if (inputPesan && !inputPesan.value.trim()) {
                    const optText = selectBarangChat.options[selectBarangChat.selectedIndex].text;
                    inputPesan.value = `Halo, saya ingin bertanya tentang ${optText}.`;
                }
            }
        }

        function isiCepat(teks) {
            if (!inputPesan) return;
            inputPesan.value = teks;
            inputPesan.focus();
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text ?? '';
            return div.innerHTML;
        }

        // Upload & Camera Attachment Handling
        function handlePilihFileFoto(input) {
            if (input.files && input.files[0]) {
                document.getElementById('cameraImageData').value = '';
                const reader = new FileReader();
                reader.onload = function(e) {
                    tampilkanPreviewLampiran(e.target.result, input.files[0].name);
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        function tampilkanPreviewLampiran(src, label) {
            document.getElementById('lampiranPreviewImg').src = src;
            document.getElementById('lampiranPreviewName').textContent = label || 'Foto siap dikirim';
            const bar = document.getElementById('lampiranPreviewBar');
            bar.classList.remove('d-none');
            bar.classList.add('d-flex');
        }

        function hapusLampiranPending() {
            const f = document.getElementById('inputLampiranFoto');
            if (f) f.value = '';
            const c = document.getElementById('cameraImageData');
            if (c) c.value = '';
            const bar = document.getElementById('lampiranPreviewBar');
            bar.classList.add('d-none');
            bar.classList.remove('d-flex');
        }

        function bukaKameraModal() {
            const errBox = document.getElementById('kameraError');
            const video = document.getElementById('videoKamera');
            errBox.classList.add('d-none');
            const modal = new bootstrap.Modal(document.getElementById('modalKameraChat'));
            modal.show();

            if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
                    .then(stream => {
                        cameraStream = stream;
                        video.srcObject = stream;
                    })
                    .catch(() => {
                        errBox.classList.remove('d-none');
                    });
            } else {
                errBox.classList.remove('d-none');
            }
        }

        function stopKamera() {
            if (cameraStream) {
                cameraStream.getTracks().forEach(t => t.stop());
                cameraStream = null;
            }
        }

        document.getElementById('modalKameraChat')?.addEventListener('hidden.bs.modal', stopKamera);

        function jepretKamera() {
            const video = document.getElementById('videoKamera');
            const canvas = document.getElementById('canvasKamera');
            if (!video || !video.videoWidth) {
                alert('Kamera belum siap. Gunakan tombol Kamera Perangkat atau Upload Foto.');
                return;
            }
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0);
            const dataUrl = canvas.toDataURL('image/jpeg', 0.85);
            document.getElementById('inputLampiranFoto').value = '';
            document.getElementById('cameraImageData').value = dataUrl;
            tampilkanPreviewLampiran(dataUrl, 'Foto dari Kamera');
            bootstrap.Modal.getInstance(document.getElementById('modalKameraChat'))?.hide();
        }

        function handleKameraFallback(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('cameraImageData').value = e.target.result;
                    tampilkanPreviewLampiran(e.target.result, input.files[0].name);
                    bootstrap.Modal.getInstance(document.getElementById('modalKameraChat'))?.hide();
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        function zoomFoto(src) {
            document.getElementById('zoomFotoImg').src = src;
            new bootstrap.Modal(document.getElementById('modalZoomFoto')).show();
        }

        // Profil Pengirim Modal
        function bukaModalProfilPengirim(profil) {
            document.getElementById('mp_foto').src = profil.foto || '../img/people/user-icon.png';
            document.getElementById('mp_nama').textContent = profil.nama || '-';
            document.getElementById('mp_nim').textContent = profil.nim || '-';
            document.getElementById('mp_fakultas').textContent = profil.fakultas || 'Belum diisi';
            document.getElementById('mp_email').textContent = profil.email || '-';
            document.getElementById('mp_hp').textContent = profil.no_hp || '-';

            const waLink = document.getElementById('mp_wa_link');
            const hpClean = (profil.no_hp || '').replace(/[^0-9]/g, '');
            if (hpClean.length >= 9) {
                const waNum = hpClean.startsWith('0') ? '62' + hpClean.slice(1) : hpClean;
                waLink.href = 'https://wa.me/' + waNum;
                waLink.classList.remove('d-none');
            } else {
                waLink.classList.add('d-none');
            }

            new bootstrap.Modal(document.getElementById('modalProfilPengirim')).show();
        }

        function bukaProfilDariPesan(msgId) {
            const m = latestMessagesMap[msgId];
            if (!m) return;
            bukaModalProfilPengirim({
                nama: m.nama_pengirim,
                nim: m.nim_pengirim,
                fakultas: m.fakultas_pengirim,
                email: m.email_pengirim,
                no_hp: m.no_hp_pengirim,
                foto: m.foto_pengirim
            });
        }

        // Edit & Hapus Pesan
        function bukaEditPesan(msgId) {
            const m = latestMessagesMap[msgId];
            if (!m) return;
            document.getElementById('editPesanId').value = m.id;
            document.getElementById('editPesanTeks').value = m.pesan;
            new bootstrap.Modal(document.getElementById('modalEditPesan')).show();
        }

        function editPesanTerakhirSaya() {
            const myMsgs = latestMessagesArr.filter(m => m.is_mine);
            if (myMsgs.length === 0) {
                alert('Anda belum mengirim pesan pada percakapan ini.');
                return;
            }
            bukaEditPesan(myMsgs[myMsgs.length - 1].id);
        }

        document.getElementById('formEditPesan')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const id = parseInt(document.getElementById('editPesanId').value, 10);
            const pesan = document.getElementById('editPesanTeks').value.trim();
            if (!id || !pesan) return;

            fetch('../api/chat_mahasiswa.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'edit', id: id, pesan: pesan })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    bootstrap.Modal.getInstance(document.getElementById('modalEditPesan'))?.hide();
                    muatPesan();
                } else {
                    alert(data.message || 'Gagal mengedit pesan.');
                }
            })
            .catch(() => alert('Terjadi kesalahan saat mengedit pesan.'));
        });

        function salinPesan(msgId) {
            const m = latestMessagesMap[msgId];
            if (!m || !navigator.clipboard) return;
            navigator.clipboard.writeText(m.pesan || '');
        }

        function hapusPesan(msgId) {
            if (!confirm('Hapus pesan ini?')) return;
            fetch('../api/chat_mahasiswa.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', id: msgId })
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    muatPesan();
                } else {
                    alert(data.message || 'Gagal menghapus pesan.');
                }
            })
            .catch(() => alert('Terjadi kesalahan saat menghapus pesan.'));
        }

        function bersihkanChatSaya() {
            if (!penerimaInput) return;
            if (!confirm('Hapus semua pesan yang Anda kirim dalam percakapan ini?')) return;
            fetch('../api/chat_mahasiswa.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'clear_chat', lawan_id: parseInt(penerimaInput.value, 10) })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    muatPesan();
                } else {
                    alert(data.message || 'Gagal menghapus chat.');
                }
            });
        }

        function renderMessages(messages) {
            if (!chatBox) return;
            latestMessagesMap = {};
            latestMessagesArr = messages || [];
            if (!messages || messages.length === 0) {
                chatBox.innerHTML = `<div class="text-center text-muted small my-auto">Belum ada pesan. Sapa rekan mahasiswa Anda terlebih dahulu!</div>`;
                return;
            }
            const shouldScrollBottom = (chatBox.scrollHeight - chatBox.scrollTop - chatBox.clientHeight) < 80;
            chatBox.innerHTML = messages.map(m => {
                latestMessagesMap[m.id] = m;
                const barangBadge = m.nama_barang
                    ? `<div class="mb-1 px-2 py-1 rounded bg-white text-primary border small" style="font-size: 0.75rem;">
                           <i class="bi bi-box-seam me-1"></i><strong>${escapeHtml(m.kode_barang || '')}</strong> - ${escapeHtml(m.nama_barang)}
                       </div>`
                    : '';
                const imgHtml = m.lampiran_foto
                    ? `<div class="mb-1"><img src="${escapeHtml(m.lampiran_foto)}" alt="Lampiran" class="chat-img-attach" onclick="zoomFoto('${escapeHtml(m.lampiran_foto)}')"></div>`
                    : '';
                const editedTag = m.is_edited ? `<span class="fst-italic text-muted ms-1">(diedit)</span>` : '';
                const fotoUrl = escapeHtml(m.foto_pengirim || '../img/people/user-icon.png');

                const menuBubble = `
                    <div class="dropdown d-inline-block ms-1">
                        <button class="btn btn-link btn-sm text-muted p-0" type="button" data-bs-toggle="dropdown" title="Opsi pesan">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 small">
                            ${m.is_mine ? `<li><button class="dropdown-item" type="button" onclick="bukaEditPesan(${m.id})"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Pesan</button></li>` : ''}
                            <li><button class="dropdown-item" type="button" onclick="salinPesan(${m.id})"><i class="bi bi-clipboard text-secondary me-2"></i>Salin Pesan</button></li>
                            ${m.is_mine ? `<li><button class="dropdown-item text-danger" type="button" onclick="hapusPesan(${m.id})"><i class="bi bi-trash me-2"></i>Hapus Pesan</button></li>` : ''}
                        </ul>
                    </div>`;

                return `
                <div class="d-flex align-items-end gap-2 ${m.is_mine ? 'flex-row-reverse' : ''}">
                    <img src="${fotoUrl}" alt="${escapeHtml(m.nama_pengirim)}"
                         class="chat-avatar-sm flex-shrink-0"
                         onclick="bukaProfilDariPesan(${m.id})"
                         title="Lihat profil ${escapeHtml(m.nama_pengirim)}">
                    <div class="d-flex flex-column ${m.is_mine ? 'align-items-end' : 'align-items-start'}" style="max-width: 78%;">
                        <div class="px-3 py-2 shadow-sm ${m.is_mine ? 'bubble-me' : 'bubble-other'}">
                            ${barangBadge}
                            ${imgHtml}
                            <div class="small">${escapeHtml(m.pesan)}</div>
                        </div>
                        <small class="text-muted mt-1 d-flex align-items-center" style="font-size: 0.7rem;">
                            <a href="javascript:void(0)" onclick="bukaProfilDariPesan(${m.id})" class="text-decoration-none fw-semibold text-dark me-1">
                                ${m.is_mine ? 'Anda' : escapeHtml(m.nama_pengirim)}
                            </a>
                            <span>• ${escapeHtml(m.waktu)}</span>
                            ${editedTag}
                            ${menuBubble}
                        </small>
                    </div>
                </div>
            `;
            }).join('');
            if (shouldScrollBottom) {
                chatBox.scrollTop = chatBox.scrollHeight;
            }
        }

        function muatPesan() {
            if (!penerimaInput) return;
            const lawanId = penerimaInput.value;
            fetch(`../api/chat_mahasiswa.php?lawan_id=${lawanId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        renderMessages(data.messages);
                    }
                })
                .catch(() => {});
        }

        if (chatForm) {
            chatForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const pesan = inputPesan.value.trim();
                const lawanId = parseInt(penerimaInput.value, 10);
                const barangId = selectBarangChat && selectBarangChat.value ? parseInt(selectBarangChat.value, 10) : '';
                const fileInput = document.getElementById('inputLampiranFoto');
                const camData = document.getElementById('cameraImageData').value;
                const hasFile = fileInput && fileInput.files && fileInput.files.length > 0;

                if (!lawanId || (!pesan && !hasFile && !camData)) {
                    return;
                }

                const formData = new FormData();
                formData.append('action', 'send');
                formData.append('penerima_id', lawanId);
                if (barangId) formData.append('barang_id', barangId);
                formData.append('pesan', pesan);
                if (hasFile) formData.append('lampiran', fileInput.files[0]);
                if (camData) formData.append('camera_image', camData);

                inputPesan.disabled = true;
                fetch('../api/chat_mahasiswa.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        inputPesan.value = '';
                        hapusLampiranPending();
                        clearSelectedBarang();
                        muatPesan();
                        setTimeout(() => { chatBox.scrollTop = chatBox.scrollHeight; }, 100);
                    } else {
                        alert(data.message || 'Gagal mengirim pesan.');
                    }
                })
                .finally(() => {
                    inputPesan.disabled = false;
                    inputPesan.focus();
                });
            });

            muatPesan();
            setInterval(muatPesan, 3500);
        }
    </script>
</body>
</html>
