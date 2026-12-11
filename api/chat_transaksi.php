<?php
require_once '../config/koneksi.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Silakan login terlebih dahulu.']);
    exit;
}

$my_id = (int)$_SESSION['user_id'];
$my_role = $_SESSION['role'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `chat_pesan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `peminjaman_id` int(11) NOT NULL,
  `pengirim_id` int(11) NOT NULL,
  `pesan` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`pengirim_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Pastikan kolom is_read ada pada database lama
$col_check = mysqli_query($conn, "SHOW COLUMNS FROM `chat_pesan` LIKE 'is_read'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    mysqli_query($conn, "ALTER TABLE `chat_pesan` ADD COLUMN `is_read` tinyint(1) NOT NULL DEFAULT 0 AFTER `pesan`");
}

function cek_akses_transaksi($conn, $pinjam_id, $my_id, $my_role) {
    $q = mysqli_query($conn, "SELECT p.id, p.user_id, p.kode_transaksi, b.nama_barang, u.nama_lengkap AS nama_peminjam
                          FROM peminjaman p
                          JOIN barang b ON p.barang_id = b.id
                          JOIN users u ON p.user_id = u.id
                          WHERE p.id = $pinjam_id LIMIT 1");
    $trx = mysqli_fetch_assoc($q);
    if (!$trx) {
        return null;
    }
    if ($my_role === 'petugas' || (int)$trx['user_id'] === $my_id) {
        return $trx;
    }
    return false;
}

if ($method === 'GET') {
    // Endpoint ringkasan notifikasi pesan belum dibaca
    if (isset($_GET['unread_summary'])) {
        if ($my_role === 'petugas') {
            $q_un = mysqli_query($conn, "SELECT cp.peminjaman_id, COUNT(*) AS jml, MAX(cp.id) AS last_id
                                      FROM chat_pesan cp
                                      JOIN users u ON cp.pengirim_id = u.id
                                      WHERE cp.is_read = 0 AND cp.pengirim_id != $my_id
                                      GROUP BY cp.peminjaman_id");
        } else {
            $q_un = mysqli_query($conn, "SELECT cp.peminjaman_id, COUNT(*) AS jml, MAX(cp.id) AS last_id
                                      FROM chat_pesan cp
                                      JOIN peminjaman p ON cp.peminjaman_id = p.id
                                      WHERE cp.is_read = 0 AND cp.pengirim_id != $my_id AND p.user_id = $my_id
                                      GROUP BY cp.peminjaman_id");
        }

        $per_trx = [];
        $total_unread = 0;
        $max_id = 0;
        if ($q_un) {
            while ($r = mysqli_fetch_assoc($q_un)) {
                $pid = (int)$r['peminjaman_id'];
                $jml = (int)$r['jml'];
                $lid = (int)$r['last_id'];
                $per_trx[$pid] = $jml;
                $total_unread += $jml;
                if ($lid > $max_id) {
                    $max_id = $lid;
                }
            }
        }

        // Hitung juga unread chat sesama mahasiswa jika role peminjam
        $mhs_unread = 0;
        $mhs_max_id = 0;
        if ($my_role === 'peminjam') {
            $cek_mhs_tbl = mysqli_query($conn, "SHOW TABLES LIKE 'chat_mahasiswa'");
            if ($cek_mhs_tbl && mysqli_num_rows($cek_mhs_tbl) > 0) {
                $q_mhs = mysqli_query($conn, "SELECT COUNT(*) AS jml, COALESCE(MAX(id), 0) AS last_id FROM chat_mahasiswa WHERE penerima_id = $my_id AND is_read = 0");
                if ($rm = mysqli_fetch_assoc($q_mhs)) {
                    $mhs_unread = (int)$rm['jml'];
                    $mhs_max_id = (int)$rm['last_id'];
                }
            }
        }

        echo json_encode([
            'status' => 'success',
            'total_unread' => $total_unread,
            'max_unread_id' => $max_id,
            'per_transaksi' => $per_trx,
            'mhs_unread' => $mhs_unread,
            'mhs_max_id' => $mhs_max_id
        ]);
        exit;
    }

    $pinjam_id = isset($_GET['peminjaman_id']) ? (int)$_GET['peminjaman_id'] : 0;
    if ($pinjam_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID transaksi tidak valid.']);
        exit;
    }

    $trx = cek_akses_transaksi($conn, $pinjam_id, $my_id, $my_role);
    if ($trx === null) {
        echo json_encode(['status' => 'error', 'message' => 'Transaksi tidak ditemukan.']);
        exit;
    }
    if ($trx === false) {
        echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki akses ke chat transaksi ini.']);
        exit;
    }

    // Tandai pesan masuk pada transaksi ini sebagai sudah dibaca
    mysqli_query($conn, "UPDATE chat_pesan SET is_read = 1 WHERE peminjaman_id = $pinjam_id AND pengirim_id != $my_id AND is_read = 0");

    $q = mysqli_query($conn, "SELECT cp.*, u.nama_lengkap AS nama_pengirim, u.role AS role_pengirim,
                                     u.nim_nip AS nim_pengirim, u.fakultas AS fakultas_pengirim,
                                     u.email AS email_pengirim, u.no_hp AS no_hp_pengirim, u.foto_profil AS foto_pengirim
                          FROM chat_pesan cp
                          JOIN users u ON cp.pengirim_id = u.id
                          WHERE cp.peminjaman_id = $pinjam_id
                          ORDER BY cp.waktu ASC, cp.id ASC");

    $messages = [];
    while ($row = mysqli_fetch_assoc($q)) {
        $messages[] = [
            'id' => (int)$row['id'],
            'peminjaman_id' => (int)$row['peminjaman_id'],
            'pengirim_id' => (int)$row['pengirim_id'],
            'nama_pengirim' => $row['nama_pengirim'],
            'role_pengirim' => $row['role_pengirim'],
            'nim_pengirim' => $row['nim_pengirim'] ?? '',
            'fakultas_pengirim' => $row['fakultas_pengirim'] ?: 'Belum diisi',
            'email_pengirim' => $row['email_pengirim'] ?? '',
            'no_hp_pengirim' => $row['no_hp_pengirim'] ?? '-',
            'foto_pengirim' => user_foto_url($row['foto_pengirim'] ?? '', '../'),
            'pesan' => $row['pesan'],
            'is_read' => (int)$row['is_read'],
            'waktu' => date('d M H:i', strtotime($row['waktu'])),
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
    $stmt_del = mysqli_prepare($conn, "DELETE FROM chat_pesan WHERE id = ? AND pengirim_id = ?");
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
    $input = json_decode(file_get_contents('php://input'), true);
    if (($input['action'] ?? '') === 'delete') {
        $pesan_id = isset($input['id']) ? (int)$input['id'] : 0;
        if ($pesan_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ID pesan tidak valid.']);
            exit;
        }
        $stmt_del = mysqli_prepare($conn, "DELETE FROM chat_pesan WHERE id = ? AND pengirim_id = ?");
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
    $pinjam_id = isset($input['peminjaman_id']) ? (int)$input['peminjaman_id'] : 0;
    $pesan = trim($input['pesan'] ?? '');

    if ($pinjam_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID transaksi tidak valid.']);
        exit;
    }
    if ($pesan === '') {
        echo json_encode(['status' => 'error', 'message' => 'Pesan tidak boleh kosong.']);
        exit;
    }

    $trx = cek_akses_transaksi($conn, $pinjam_id, $my_id, $my_role);
    if ($trx === null) {
        echo json_encode(['status' => 'error', 'message' => 'Transaksi tidak ditemukan.']);
        exit;
    }
    if ($trx === false) {
        echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki akses ke chat transaksi ini.']);
        exit;
    }

    $pesan_esc = mysqli_real_escape_string($conn, $pesan);
    $ins = mysqli_query($conn, "INSERT INTO chat_pesan (peminjaman_id, pengirim_id, pesan, is_read) VALUES ($pinjam_id, $my_id, '$pesan_esc', 0)");

    if ($ins) {
        echo json_encode([
            'status' => 'success',
            'message' => [
                'id' => mysqli_insert_id($conn),
                'peminjaman_id' => $pinjam_id,
                'pengirim_id' => $my_id,
                'nama_pengirim' => $_SESSION['nama'],
                'role_pengirim' => $my_role,
                'pesan' => $pesan,
                'is_read' => 0,
                'waktu' => date('d M H:i'),
                'is_mine' => true
            ]
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan pesan: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Metode tidak didukung.']);
?>
