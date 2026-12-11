<?php
require_once '../config/koneksi.php';
cek_login('petugas');

$pesan_sukses = '';
$pesan_error  = '';

if (isset($_GET['sukses'])) {
    $pesan_sukses = "Barang baru berhasil ditambahkan ke inventaris.";
} elseif (isset($_GET['edit_ok'])) {
    $pesan_sukses = "Data barang dan stok berhasil diperbarui.";
} elseif (isset($_GET['hapus_ok'])) {
    $pesan_sukses = "Barang berhasil dihapus dari inventaris.";
}

function proses_upload_foto_barang($input_name, $target_dir) {
    if (!isset($_FILES[$input_name]) || $_FILES[$input_name]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => null];
    }
    $f = $_FILES[$input_name];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah foto barang.'];
    }
    if ($f['size'] > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran foto barang maksimal 3 MB.'];
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return ['ok' => false, 'error' => 'Format foto barang harus JPG, PNG, atau WEBP.'];
    }
    if (!is_dir($target_dir)) {
        @mkdir($target_dir, 0775, true);
    }
    $filename = 'item_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], rtrim($target_dir, '/\\') . DIRECTORY_SEPARATOR . $filename)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file foto barang.'];
    }
    return ['ok' => true, 'filename' => $filename];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_barang'])) {
    $kode     = trim($_POST['kode_barang'] ?? '');
    $kat_id   = (int)($_POST['kategori_id'] ?? 1);
    $fakultas = trim($_POST['fakultas'] ?? 'Unit Pusat / Umum');
    if ($fakultas === '') {
        $fakultas = 'Unit Pusat / Umum';
    }
    $nama     = trim($_POST['nama_barang'] ?? '');
    $desk     = trim($_POST['deskripsi'] ?? '');
    $stok     = max(0, (int)($_POST['stok_total'] ?? 1));
    $kondisi  = trim($_POST['kondisi'] ?? 'Baik');
    $foto_val = trim($_POST['foto_preset'] ?? 'item-1.png');

    $up = proses_upload_foto_barang('foto_upload', __DIR__ . '/../img/items');
    if (!$up['ok']) {
        $pesan_error = $up['error'];
    } else {
        if (!empty($up['filename'])) {
            $foto_val = $up['filename'];
        }
        $stmt_ins = mysqli_prepare($conn, "INSERT INTO barang (kode_barang, kategori_id, fakultas, nama_barang, deskripsi, stok_total, stok_tersedia, kondisi, foto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt_ins, "sisssiiss", $kode, $kat_id, $fakultas, $nama, $desk, $stok, $stok, $kondisi, $foto_val);
        if (mysqli_stmt_execute($stmt_ins)) {
            mysqli_stmt_close($stmt_ins);
            header("Location: barang.php?sukses=1");
            exit;
        } else {
            $pesan_error = "Gagal menambah barang: " . mysqli_error($conn);
            mysqli_stmt_close($stmt_ins);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_barang'])) {
    $id            = (int)($_POST['barang_id'] ?? 0);
    $kode          = trim($_POST['kode_barang'] ?? '');
    $kat_id        = (int)($_POST['kategori_id'] ?? 1);
    $fakultas      = trim($_POST['fakultas'] ?? 'Unit Pusat / Umum');
    if ($fakultas === '') {
        $fakultas = 'Unit Pusat / Umum';
    }
    $nama          = trim($_POST['nama_barang'] ?? '');
    $desk          = trim($_POST['deskripsi'] ?? '');
    $stok_total    = max(0, (int)($_POST['stok_total'] ?? 0));
    $stok_tersedia = max(0, (int)($_POST['stok_tersedia'] ?? 0));
    if ($stok_tersedia > $stok_total) {
        $stok_tersedia = $stok_total;
    }
    $kondisi       = trim($_POST['kondisi'] ?? 'Baik');
    $foto_lama     = trim($_POST['foto_lama'] ?? 'item-1.png');
    $foto_preset   = trim($_POST['foto_preset'] ?? '');
    $foto_final    = $foto_preset !== '' ? $foto_preset : $foto_lama;

    $up = proses_upload_foto_barang('foto_upload', __DIR__ . '/../img/items');
    if (!$up['ok']) {
        $pesan_error = $up['error'];
    } else {
        if (!empty($up['filename'])) {
            $foto_final = $up['filename'];
        }
        $stmt_upd = mysqli_prepare($conn, "UPDATE barang SET kode_barang = ?, kategori_id = ?, fakultas = ?, nama_barang = ?, deskripsi = ?, stok_total = ?, stok_tersedia = ?, kondisi = ?, foto = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt_upd, "sisssiissi", $kode, $kat_id, $fakultas, $nama, $desk, $stok_total, $stok_tersedia, $kondisi, $foto_final, $id);
        if (mysqli_stmt_execute($stmt_upd)) {
            mysqli_stmt_close($stmt_upd);
            header("Location: barang.php?edit_ok=1");
            exit;
        } else {
            $pesan_error = "Gagal memperbarui barang: " . mysqli_error($conn);
            mysqli_stmt_close($stmt_upd);
        }
    }
}

if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];

    $stmt_cek = mysqli_prepare($conn, "SELECT foto FROM barang WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_cek, "i", $id);
    mysqli_stmt_execute($stmt_cek);
    $res_cek = mysqli_stmt_get_result($stmt_cek);
    $brg_del = mysqli_fetch_assoc($res_cek);
    mysqli_stmt_close($stmt_cek);

    if ($brg_del) {
        $stmt_del = mysqli_prepare($conn, "DELETE FROM barang WHERE id = ?");
        mysqli_stmt_bind_param($stmt_del, "i", $id);
        if (mysqli_stmt_execute($stmt_del)) {
            $foto_hapus  = $brg_del['foto'];
            $preset_aman = ['default.png', 'item-1.png', 'item-2.png', 'item-3.png', 'item-4.png', 'item-5.png', 'item-6.png'];
            if (!in_array($foto_hapus, $preset_aman, true)) {
                $file_path = __DIR__ . '/../img/items/' . basename($foto_hapus);
                if (file_exists($file_path)) {
                    @unlink($file_path);
                }
            }
        }
        mysqli_stmt_close($stmt_del);
    }
    header("Location: barang.php?hapus_ok=1");
    exit;
}

$kategori_rows = [];
$res_kat = mysqli_query($conn, "SELECT * FROM kategori ORDER BY nama_kategori ASC");
if ($res_kat) {
    while ($rk = mysqli_fetch_assoc($res_kat)) {
        $kategori_rows[] = $rk;
    }
}
$fakultas_list = daftar_fakultas();
$foto_presets  = ['item-1.png', 'item-2.png', 'item-3.png', 'item-4.png', 'item-5.png', 'item-6.png'];

$barang = mysqli_query($conn, "SELECT b.*, k.nama_kategori, ROUND(AVG(ru.rating), 1) AS avg_rating, COUNT(ru.id) AS total_ulasan 
    FROM barang b 
    JOIN kategori k ON b.kategori_id = k.id 
    LEFT JOIN rating_ulasan ru ON ru.barang_id = b.id 
    GROUP BY b.id 
    ORDER BY b.id DESC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Barang - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
            <div>
                <h3 class="fw-bold mb-1">Data Inventaris Barang</h3>
                <p class="text-muted small mb-0">Kelola stok, kondisi, foto, dan label QR Code inventaris kampus.</p>
            </div>
            <button class="btn btn-cs-primary px-3" data-bs-toggle="modal" data-bs-target="#modalTambah">
                <i class="bi bi-plus-lg me-1"></i> Tambah Barang
            </button>
        </div>

        <?php if ($pesan_sukses): ?>
            <div class="alert alert-success py-2 px-3 small rounded-3"><i class="bi bi-check-circle-fill me-1"></i><?= e($pesan_sukses) ?></div>
        <?php endif; ?>
        <?php if ($pesan_error): ?>
            <div class="alert alert-danger py-2 px-3 small rounded-3"><i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($pesan_error) ?></div>
        <?php endif; ?>

        <div class="cs-card overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr class="small text-uppercase text-muted">
                            <th>Kode</th>
                            <th>Foto</th>
                            <th>QR Label</th>
                            <th>Nama Barang</th>
                            <th>Kategori &amp; Fakultas</th>
                            <th>Stok</th>
                            <th>Rating</th>
                            <th>Kondisi</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($b = mysqli_fetch_assoc($barang)):
                            $foto_url = barang_foto_url($b['foto'] ?? '', $b['id'], '../');
                        ?>
                        <tr>
                            <td class="fw-bold small"><?= e($b['kode_barang']) ?></td>
                            <td>
                                <img src="<?= e($foto_url) ?>" alt="<?= e($b['nama_barang']) ?>" class="rounded-3 border" style="width:58px;height:48px;object-fit:cover;">
                            </td>
                            <td>
                                <div id="qr-brg-<?= (int)$b['id'] ?>" class="p-1 bg-white d-inline-block border rounded"></div>
                                <script>
                                    new QRCode(document.getElementById("qr-brg-<?= (int)$b['id'] ?>"), {
                                        text: "<?= e($b['kode_barang']) ?>",
                                        width: 48,
                                        height: 48
                                    });
                                </script>
                            </td>
                            <td>
                                <strong class="small d-block"><?= e($b['nama_barang']) ?></strong>
                                <small class="text-muted"><?= e($b['deskripsi']) ?></small>
                            </td>
                            <td>
                                <div class="small fw-semibold"><?= e($b['nama_kategori']) ?></div>
                                <span class="badge rounded-pill" style="background-color: var(--cs-primary-soft); color: var(--cs-primary); font-size:0.7rem;">
                                    <?= e($b['fakultas'] ?? 'Unit Pusat / Umum') ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $b['stok_tersedia'] > 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                    <?= (int)$b['stok_tersedia'] ?> / <?= (int)$b['stok_total'] ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($b['total_ulasan'] > 0): ?>
                                    <span class="text-warning fw-bold small"><i class="bi bi-star-fill"></i> <?= $b['avg_rating'] ?></span>
                                    <small class="text-muted d-block">(<?= $b['total_ulasan'] ?> ulasan)</small>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $kond_cls = 'bg-success-subtle text-success';
                                if ($b['kondisi'] === 'Rusak Ringan') $kond_cls = 'bg-warning-subtle text-warning-emphasis';
                                if ($b['kondisi'] === 'Perbaikan') $kond_cls = 'bg-danger-subtle text-danger';
                                ?>
                                <span class="badge <?= $kond_cls ?>"><?= e($b['kondisi']) ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary me-1"
                                        title="Edit Barang & Stok"
                                        onclick='bukaModalEdit(<?= json_encode([
                                            "id" => (int)$b["id"],
                                            "kode_barang" => $b["kode_barang"],
                                            "kategori_id" => (int)$b["kategori_id"],
                                            "fakultas" => $b["fakultas"] ?? "Unit Pusat / Umum",
                                            "nama_barang" => $b["nama_barang"],
                                            "deskripsi" => $b["deskripsi"] ?? "",
                                            "stok_total" => (int)$b["stok_total"],
                                            "stok_tersedia" => (int)$b["stok_tersedia"],
                                            "kondisi" => $b["kondisi"],
                                            "foto" => $b["foto"] ?? "default.png",
                                            "foto_url" => $foto_url
                                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                    <i class="bi bi-pencil-square"></i> Edit
                                </button>
                                <a href="?hapus=<?= (int)$b['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus barang ini?')">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Barang -->
    <div class="modal fade" id="modalTambah" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form method="POST" enctype="multipart/form-data" class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle text-primary me-2"></i>Tambah Inventaris Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Kode Barang</label>
                            <input type="text" name="kode_barang" class="form-control bg-light" value="BRG-<?= rand(100,999) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Kategori</label>
                            <select name="kategori_id" class="form-select bg-light" required>
                                <?php foreach ($kategori_rows as $k): ?>
                                    <option value="<?= (int)$k['id'] ?>"><?= e($k['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Fakultas</label>
                            <select name="fakultas" class="form-select bg-light" required>
                                <?php foreach ($fakultas_list as $fak): ?>
                                    <option value="<?= e($fak) ?>"><?= e($fak) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Nama Barang</label>
                            <input type="text" name="nama_barang" class="form-control bg-light" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Deskripsi / Kelengkapan</label>
                            <textarea name="deskripsi" class="form-control bg-light" rows="2"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Jumlah Stok Total</label>
                            <input type="number" name="stok_total" class="form-control bg-light" value="1" min="0" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Kondisi</label>
                            <select name="kondisi" class="form-select bg-light">
                                <option value="Baik">Baik</option>
                                <option value="Rusak Ringan">Rusak Ringan</option>
                                <option value="Perbaikan">Perbaikan</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Pilih Foto Bawaan</label>
                            <select name="foto_preset" class="form-select bg-light">
                                <?php foreach ($foto_presets as $fp): ?>
                                    <option value="<?= e($fp) ?>"><?= e($fp) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Atau Upload Foto Barang</label>
                            <input type="file" name="foto_upload" class="form-control bg-light" accept="image/png,image/jpeg,image/webp">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 px-4 pb-4">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="tambah_barang" class="btn btn-cs-primary px-4">Simpan Barang</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Barang -->
    <div class="modal fade" id="modalEdit" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form method="POST" enctype="multipart/form-data" class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Barang &amp; Stok</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="barang_id" id="edit_id">
                    <input type="hidden" name="foto_lama" id="edit_foto_lama">
                    <div class="row g-3">
                        <div class="col-12 d-flex align-items-center gap-3 p-3 rounded-3 bg-light border">
                            <img id="edit_preview_foto" src="../img/items/item-1.png" alt="Preview" class="rounded-3 border" style="width:76px;height:60px;object-fit:cover;">
                            <div class="small text-muted">
                                <div class="fw-bold text-dark">Foto Barang Saat Ini</div>
                                Anda dapat memilih foto bawaan atau mengunggah foto baru di bawah.
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Kode Barang</label>
                            <input type="text" name="kode_barang" id="edit_kode" class="form-control bg-light" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Kategori</label>
                            <select name="kategori_id" id="edit_kategori" class="form-select bg-light" required>
                                <?php foreach ($kategori_rows as $k): ?>
                                    <option value="<?= (int)$k['id'] ?>"><?= e($k['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Fakultas</label>
                            <select name="fakultas" id="edit_fakultas" class="form-select bg-light" required>
                                <?php foreach ($fakultas_list as $fak): ?>
                                    <option value="<?= e($fak) ?>"><?= e($fak) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Nama Barang</label>
                            <input type="text" name="nama_barang" id="edit_nama" class="form-control bg-light" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Deskripsi / Kelengkapan</label>
                            <textarea name="deskripsi" id="edit_deskripsi" class="form-control bg-light" rows="2"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Stok Total</label>
                            <input type="number" name="stok_total" id="edit_stok_total" class="form-control bg-light" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Stok Tersedia</label>
                            <input type="number" name="stok_tersedia" id="edit_stok_tersedia" class="form-control bg-light" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Kondisi</label>
                            <select name="kondisi" id="edit_kondisi" class="form-select bg-light">
                                <option value="Baik">Baik</option>
                                <option value="Rusak Ringan">Rusak Ringan</option>
                                <option value="Perbaikan">Perbaikan</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Ganti dengan Foto Bawaan (Opsional)</label>
                            <select name="foto_preset" id="edit_foto_preset" class="form-select bg-light">
                                <option value="">-- Pertahankan Foto Saat Ini --</option>
                                <?php foreach ($foto_presets as $fp): ?>
                                    <option value="<?= e($fp) ?>"><?= e($fp) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Atau Upload Foto Baru</label>
                            <input type="file" name="foto_upload" class="form-control bg-light" accept="image/png,image/jpeg,image/webp">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 px-4 pb-4">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="edit_barang" class="btn btn-cs-primary px-4">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function bukaModalEdit(data) {
            document.getElementById('edit_id').value = data.id;
            document.getElementById('edit_kode').value = data.kode_barang;
            document.getElementById('edit_kategori').value = data.kategori_id;
            document.getElementById('edit_fakultas').value = data.fakultas;
            document.getElementById('edit_nama').value = data.nama_barang;
            document.getElementById('edit_deskripsi').value = data.deskripsi;
            document.getElementById('edit_stok_total').value = data.stok_total;
            document.getElementById('edit_stok_tersedia').value = data.stok_tersedia;
            document.getElementById('edit_kondisi').value = data.kondisi;
            document.getElementById('edit_foto_lama').value = data.foto;
            document.getElementById('edit_foto_preset').value = '';
            document.getElementById('edit_preview_foto').src = data.foto_url;
            new bootstrap.Modal(document.getElementById('modalEdit')).show();
        }
    </script>
</body>
</html>
