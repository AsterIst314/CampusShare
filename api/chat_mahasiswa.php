<?php
require_once '../config/koneksi.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'peminjam') {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
    exit;
}

$my_id = (int)$_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

// Pastikan tabel chat_mahasiswa ada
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

// Pastikan kolom tambahan ada jika tabel sudah dibuat sebelumnya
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

function simpan_lampiran_chat($file_input_name, $camera_base64, $target_dir_fs) {
    if (!is_dir($target_dir_fs)) {
        @mkdir($target_dir_fs, 0775, true);
    }

    // 1. Cek upload file biasa
    if (isset($_FILES[$file_input_name]) && $_FILES[$file_input_name]['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES[$file_input_name];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Gagal mengunggah gambar lampiran.'];
        }
        if ($f['size'] > 4 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Ukuran gambar maksimal 4 MB.'];
        }
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            return ['ok' => false, 'error' => 'Format gambar harus JPG, PNG, WEBP, atau GIF.'];
        }
        $filename = 'chat_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = rtrim($target_dir_fs, '/\\') . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($f['tmp_name'], $dest)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan gambar ke server.'];
        }
        return ['ok' => true, 'filename' => $filename];
    }

    // 2. Cek hasil tangkapan kamera (base64 data URL)
    $camera_base64 = trim((string)$camera_base64);
    if ($camera_base64 !== '' && preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/', $camera_base64, $matches)) {
        $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
        $raw = base64_decode($matches[2], true);
        if ($raw === false || strlen($raw) > 4 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Data foto kamera tidak valid atau terlalu besar.'];
        }
        $filename = 'cam_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = rtrim($target_dir_fs, '/\\') . DIRECTORY_SEPARATOR . $filename;
        if (file_put_contents($dest, $raw) === false) {
            return ['ok' => false, 'error' => 'Gagal menyimpan foto kamera.'];
        }
        return ['ok' => true, 'filename' => $filename];
    }

    return ['ok' => true, 'filename' => null];
}

if ($method === 'GET') {
    $lawan_id = isset($_GET['lawan_id']) ? (int)$_GET['lawan_id'] : 0;
    if ($lawan_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Pilih mahasiswa tujuan terlebih dahulu.']);
        exit;
    }

    mysqli_query($conn, "UPDATE chat_mahasiswa SET is_read = 1 WHERE pengirim_id = $lawan_id AND penerima_id = $my_id");

    $q = mysqli_query($conn, "SELECT c.*, u.nama_lengkap AS nama_pengirim, u.nim_nip AS nim_pengirim,
                                     u.fakultas AS fakultas_pengirim, u.email AS email_pengirim,
                                     u.no_hp AS no_hp_pengirim, u.foto_profil AS foto_pengirim,
                                     b.kode_barang, b.nama_barang, b.stok_tersedia
                          FROM chat_mahasiswa c 
                          JOIN users u ON c.pengirim_id = u.id 
                          LEFT JOIN barang b ON c.barang_id = b.id
                          WHERE (c.pengirim_id = $my_id AND c.penerima_id = $lawan_id) 
                             OR (c.pengirim_id = $lawan_id AND c.penerima_id = $my_id) 
                          ORDER BY c.created_at ASC, c.id ASC");

    $messages = [];
    while ($row = mysqli_fetch_assoc($q)) {
        $messages[] = [
            'id' => (int)$row['id'],
            'pengirim_id' => (int)$row['pengirim_id'],
            'penerima_id' => (int)$row['penerima_id'],
            'barang_id' => !empty($row['barang_id']) ? (int)$row['barang_id'] : null,
            'kode_barang' => $row['kode_barang'] ?? null,
            'nama_barang' => $row['nama_barang'] ?? null,
            'stok_tersedia' => isset($row['stok_tersedia']) ? (int)$row['stok_tersedia'] : null,
            'nama_pengirim' => $row['nama_pengirim'],
            'nim_pengirim' => $row['nim_pengirim'] ?? '',
            'fakultas_pengirim' => $row['fakultas_pengirim'] ?: 'Belum diisi',
            'email_pengirim' => $row['email_pengirim'] ?? '',
            'no_hp_pengirim' => $row['no_hp_pengirim'] ?? '-',
            'foto_pengirim' => user_foto_url($row['foto_pengirim'] ?? '', '../'),
            'pesan' => $row['pesan'],
            'lampiran_foto' => !empty($row['lampiran_foto']) ? '../img/chat/' . $row['lampiran_foto'] : null,
            'is_edited' => !empty($row['is_edited']) ? 1 : 0,
            'waktu' => date('H:i', strtotime($row['created_at'])),
            'tanggal' => date('d-m-Y', strtotime($row['created_at'])),
            'is_mine' => ((int)$row['pengirim_id'] === $my_id)
        ];
    }

    echo json_encode(['status' => 'success', 'messages' => $messages]);
    exit;
}

if ($method === 'DELETE') {
    $input = json_decode(file_get_contents('php://input'), true);
    $pesan_id = isset($input['id']) ? (int)$input['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
    if ($pesan_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID pesan tidak valid.']);
        exit;
    }

    $stmt_del = mysqli_prepare($conn, "DELETE FROM chat_mahasiswa WHERE id = ? AND pengirim_id = ?");
    mysqli_stmt_bind_param($stmt_del, "ii", $pesan_id, $my_id);
    mysqli_stmt_execute($stmt_del);
    $affected = mysqli_stmt_affected_rows($stmt_del);
    mysqli_stmt_close($stmt_del);

    if ($affected > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Pesan berhasil dihapus.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Pesan tidak ditemukan atau Anda tidak berhak menghapusnya.']);
    }
    exit;
}

if ($method === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $isJson = stripos($contentType, 'application/json') !== false;
    $input = $isJson ? (json_decode(file_get_contents('php://input'), true) ?? []) : $_POST;
    $action = $input['action'] ?? 'send';

    // Aksi Edit Pesan
    if ($action === 'edit') {
        $pesan_id = isset($input['id']) ? (int)$input['id'] : 0;
        $pesan_baru = trim($input['pesan'] ?? '');
        if ($pesan_id <= 0 || $pesan_baru === '') {
            echo json_encode(['status' => 'error', 'message' => 'ID pesan atau isi pesan baru tidak valid.']);
            exit;
        }
        $stmt_ed = mysqli_prepare($conn, "UPDATE chat_mahasiswa SET pesan = ?, is_edited = 1 WHERE id = ? AND pengirim_id = ?");
        mysqli_stmt_bind_param($stmt_ed, "sii", $pesan_baru, $pesan_id, $my_id);
        mysqli_stmt_execute($stmt_ed);
        $affected = mysqli_stmt_affected_rows($stmt_ed);
        mysqli_stmt_close($stmt_ed);

        if ($affected > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Pesan berhasil diperbarui.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Tidak ada perubahan atau pesan tidak ditemukan.']);
        }
        exit;
    }

    // Aksi Hapus Satu Pesan
    if ($action === 'delete') {
        $pesan_id = isset($input['id']) ? (int)$input['id'] : 0;
        if ($pesan_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ID pesan tidak valid.']);
            exit;
        }
        $stmt_del = mysqli_prepare($conn, "DELETE FROM chat_mahasiswa WHERE id = ? AND pengirim_id = ?");
        mysqli_stmt_bind_param($stmt_del, "ii", $pesan_id, $my_id);
        mysqli_stmt_execute($stmt_del);
        $affected = mysqli_stmt_affected_rows($stmt_del);
        mysqli_stmt_close($stmt_del);

        if ($affected > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Pesan berhasil dihapus.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Pesan tidak ditemukan atau Anda tidak berhak menghapusnya.']);
        }
        exit;
    }

    // Aksi Bersihkan Semua Pesan Saya di Percakapan Ini
    if ($action === 'clear_chat') {
        $lawan_id = isset($input['lawan_id']) ? (int)$input['lawan_id'] : 0;
        if ($lawan_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Tujuan percakapan tidak valid.']);
            exit;
        }
        $stmt_clr = mysqli_prepare($conn, "DELETE FROM chat_mahasiswa WHERE pengirim_id = ? AND penerima_id = ?");
        mysqli_stmt_bind_param($stmt_clr, "ii", $my_id, $lawan_id);
        mysqli_stmt_execute($stmt_clr);
        mysqli_stmt_close($stmt_clr);

        echo json_encode(['status' => 'success', 'message' => 'Semua pesan Anda dalam percakapan ini telah dihapus.']);
        exit;
    }

    // Aksi Kirim Pesan (mendukung teks + upload foto / kamera)
    $lawan_id = isset($input['penerima_id']) ? (int)$input['penerima_id'] : 0;
    $barang_id = isset($input['barang_id']) && (int)$input['barang_id'] > 0 ? (int)$input['barang_id'] : null;
    $pesan = trim($input['pesan'] ?? '');
    $camera_image = $input['camera_image'] ?? '';

    if ($lawan_id <= 0 || $lawan_id === $my_id) {
        echo json_encode(['status' => 'error', 'message' => 'Penerima tidak valid.']);
        exit;
    }

    $lampiran_res = simpan_lampiran_chat('lampiran', $camera_image, __DIR__ . '/../img/chat');
    if (!$lampiran_res['ok']) {
        echo json_encode(['status' => 'error', 'message' => $lampiran_res['error']]);
        exit;
    }
    $lampiran_filename = $lampiran_res['filename'];

    if ($pesan === '' && $lampiran_filename === null) {
        echo json_encode(['status' => 'error', 'message' => 'Pesan atau foto tidak boleh kosong.']);
        exit;
    }
    if ($pesan === '' && $lampiran_filename !== null) {
        $pesan = 'Mengirim lampiran foto';
    }

    $cek = mysqli_query($conn, "SELECT id FROM users WHERE id = $lawan_id AND role = 'peminjam' LIMIT 1");
    if (mysqli_num_rows($cek) === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Mahasiswa tujuan tidak ditemukan.']);
        exit;
    }

    $barang_val = $barang_id;
    $brg_info = null;
    if ($barang_id !== null) {
        $q_brg = mysqli_query($conn, "SELECT id, kode_barang, nama_barang, stok_tersedia FROM barang WHERE id = $barang_id LIMIT 1");
        if ($b_row = mysqli_fetch_assoc($q_brg)) {
            $barang_val = (int)$b_row['id'];
            $brg_info = $b_row;
        } else {
            $barang_val = null;
        }
    }

    $stmt_ins = mysqli_prepare($conn, "INSERT INTO chat_mahasiswa (pengirim_id, penerima_id, barang_id, pesan, lampiran_foto) VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt_ins, "iiiss", $my_id, $lawan_id, $barang_val, $pesan, $lampiran_filename);

    if (mysqli_stmt_execute($stmt_ins)) {
        $new_id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt_ins);
        echo json_encode([
            'status' => 'success',
            'message' => [
                'id' => $new_id,
                'pengirim_id' => $my_id,
                'penerima_id' => $lawan_id,
                'barang_id' => $brg_info ? (int)$brg_info['id'] : null,
                'kode_barang' => $brg_info['kode_barang'] ?? null,
                'nama_barang' => $brg_info['nama_barang'] ?? null,
                'stok_tersedia' => $brg_info ? (int)$brg_info['stok_tersedia'] : null,
                'nama_pengirim' => $_SESSION['nama'],
                'foto_pengirim' => user_foto_url($_SESSION['foto_profil'] ?? '', '../'),
                'pesan' => $pesan,
                'lampiran_foto' => $lampiran_filename ? '../img/chat/' . $lampiran_filename : null,
                'is_edited' => 0,
                'waktu' => date('H:i'),
                'is_mine' => true
            ]
        ]);
    } else {
        $err = mysqli_error($conn);
        mysqli_stmt_close($stmt_ins);
        echo json_encode(['status' => 'error', 'message' => 'Gagal mengirim pesan: ' . $err]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Metode tidak didukung.']);
?>
