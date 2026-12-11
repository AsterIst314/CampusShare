<?php
require_once '../config/koneksi.php';
cek_login('peminjam');

$user_id = $_SESSION['user_id'];

// Pastikan tabel chat_pesan dan kolom is_read tersedia
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `chat_pesan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `peminjaman_id` int(11) NOT NULL,
  `pengirim_id` int(11) NOT NULL,
  `pesan` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$col_cp = mysqli_query($conn, "SHOW COLUMNS FROM `chat_pesan` LIKE 'is_read'");
if ($col_cp && mysqli_num_rows($col_cp) === 0) {
    mysqli_query($conn, "ALTER TABLE `chat_pesan` ADD COLUMN `is_read` tinyint(1) NOT NULL DEFAULT 0 AFTER `pesan`");
}

// Pastikan tabel rating_ulasan tersedia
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

// Proses simpan rating & ulasan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_rating'])) {
    $pinjam_id = (int)$_POST['peminjaman_id'];
    $rating    = (int)$_POST['rating'];
    $ulasan    = mysqli_real_escape_string($conn, trim($_POST['ulasan'] ?? ''));

    if ($rating < 1 || $rating > 5) {
        $err_rating = "Pilih nilai bintang antara 1 sampai 5.";
    } else {
        $cek = mysqli_query($conn, "SELECT id, barang_id FROM peminjaman WHERE id = $pinjam_id AND user_id = $user_id AND status = 'dikembalikan' LIMIT 1");
        if ($p = mysqli_fetch_assoc($cek)) {
            $barang_id = (int)$p['barang_id'];
            $sudah = mysqli_query($conn, "SELECT id FROM rating_ulasan WHERE peminjaman_id = $pinjam_id");
            if (mysqli_num_rows($sudah) === 0) {
                mysqli_query($conn, "INSERT INTO rating_ulasan (peminjaman_id, user_id, barang_id, rating, ulasan) 
                                     VALUES ($pinjam_id, $user_id, $barang_id, $rating, '$ulasan')");
                header("Location: riwayat.php?rated=1");
                exit;
            } else {
                $err_rating = "Transaksi ini sudah pernah diberi rating.";
            }
        } else {
            $err_rating = "Rating hanya dapat diberikan setelah barang dikembalikan.";
        }
    }
}

$riwayat = mysqli_query($conn, "SELECT p.*, b.nama_barang, b.kode_barang, ru.rating AS nilai_rating, ru.ulasan AS isi_ulasan,
                                (SELECT COUNT(*) FROM chat_pesan cp WHERE cp.peminjaman_id = p.id AND cp.pengirim_id != $user_id AND cp.is_read = 0) AS unread_chat
                                FROM peminjaman p 
                                JOIN barang b ON p.barang_id = b.id 
                                LEFT JOIN rating_ulasan ru ON ru.peminjaman_id = p.id
                                WHERE p.user_id = $user_id 
                                ORDER BY p.created_at DESC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tiket QR & Riwayat Peminjaman - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        .star-rating {
            display: flex;
            flex-direction: row-reverse;
            justify-content: center;
            gap: 8px;
        }
        .star-rating input {
            display: none;
        }
        .star-rating label {
            font-size: 2rem;
            color: #dee2e6;
            cursor: pointer;
            transition: color 0.15s;
        }
        .star-rating input:checked ~ label,
        .star-rating label:hover,
        .star-rating label:hover ~ label {
            color: #ffc107;
        }
    </style>
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <h3 class="fw-bold mb-1">Tiket QR Code & Riwayat Peminjaman</h3>
        <p class="text-muted small mb-4">Tunjukkan <strong>QR Code</strong> kepada petugas saat pengambilan/pengembalian, dan beri <strong>Rating</strong> setelah barang dikembalikan.</p>

        <?php if (isset($_GET['baru'])): ?>
            <div class="alert alert-success">
                <i class="bi bi-check-circle-fill me-1"></i> Pengajuan berhasil dibuat dengan kode <strong><?= e($_GET['baru']) ?></strong>! Tunggu persetujuan petugas, lalu tunjukkan QR Code Anda.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['rated'])): ?>
            <div class="alert alert-success">
                <i class="bi bi-star-fill text-warning me-1"></i> Terima kasih! Rating dan ulasan kondisi barang berhasil dikirim.
            </div>
        <?php endif; ?>

        <?php if (isset($err_rating)): ?>
            <div class="alert alert-danger"><?= e($err_rating) ?></div>
        <?php endif; ?>

        <div class="row g-4">
            <?php while ($r = mysqli_fetch_assoc($riwayat)): ?>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body d-flex flex-column flex-sm-row align-items-center gap-4 p-4">
                        <!-- Kotak QR Code -->
                        <div class="text-center p-3 bg-white border rounded-3 shadow-sm">
                            <div id="qrcode-<?= $r['id'] ?>"></div>
                            <div class="mt-2 font-monospace small fw-bold text-primary"><?= e($r['kode_transaksi']) ?></div>
                        </div>

                        <!-- Detail Peminjaman -->
                        <div class="flex-grow-1">
                            <?php
                            $badge = [
                                'menunggu_persetujuan' => 'bg-warning text-dark',
                                'disetujui_siap_ambil' => 'bg-info text-dark',
                                'dipinjam'             => 'bg-primary',
                                'dikembalikan'         => 'bg-success',
                                'ditolak'              => 'bg-danger'
                            ][$r['status']] ?? 'bg-secondary';
                            ?>
                            <span class="badge <?= $badge ?> mb-2"><?= strtoupper(str_replace('_', ' ', $r['status'])) ?></span>
                            <h5 class="fw-bold mb-1"><?= e($r['nama_barang']) ?></h5>
                            <p class="small text-muted mb-2">Jumlah: <strong><?= $r['jumlah'] ?> Unit</strong></p>
                            <div class="small text-secondary">
                                <div><i class="bi bi-calendar-event me-1"></i> Ambil: <?= date('d M Y, H:i', strtotime($r['tgl_pinjam'])) ?></div>
                                <div><i class="bi bi-calendar-check me-1"></i> Kembali: <?= date('d M Y, H:i', strtotime($r['tgl_kembali_rencana'])) ?></div>
                            </div>

                            <?php if (!empty($r['nilai_rating'])): ?>
                                <div class="mt-2 p-2 bg-light rounded border small">
                                    <div class="text-warning">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="bi <?= $i <= (int)$r['nilai_rating'] ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                        <?php endfor; ?>
                                        <span class="text-dark fw-semibold ms-1">(<?= (int)$r['nilai_rating'] ?>/5)</span>
                                    </div>
                                    <?php if (!empty($r['isi_ulasan'])): ?>
                                        <div class="text-muted fst-italic mt-1">"<?= e($r['isi_ulasan']) ?>"</div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <div class="mt-3 d-flex flex-wrap gap-2">
                                <button class="btn btn-sm btn-outline-primary" onclick="perbesarQR('<?= e($r['qr_token']) ?>', '<?= e($r['kode_transaksi']) ?>', '<?= e(addslashes($r['nama_barang'])) ?>')">
                                    <i class="bi bi-arrows-fullscreen me-1"></i> Perbesar QR
                                </button>
                                <button class="btn btn-sm btn-outline-secondary position-relative" onclick="bukaChatTransaksi(<?= (int)$r['id'] ?>, '<?= e($r['kode_transaksi']) ?>', '<?= e(addslashes($r['nama_barang'])) ?>')">
                                    <i class="bi bi-chat-dots me-1"></i> Chat Transaksi
                                    <span data-chat-trx-dot="<?= (int)$r['id'] ?>" class="<?= ((int)$r['unread_chat'] > 0) ? '' : 'd-none' ?> position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-light rounded-circle" title="Ada pesan belum dibaca">
                                        <span class="visually-hidden">Pesan belum dibaca</span>
                                    </span>
                                </button>
                                <?php if ($r['status'] === 'dikembalikan' && empty($r['nilai_rating'])): ?>
                                    <button class="btn btn-sm btn-warning fw-semibold" onclick="bukaModalRating(<?= (int)$r['id'] ?>, '<?= e(addslashes($r['nama_barang'])) ?>', '<?= e($r['kode_transaksi']) ?>')">
                                        <i class="bi bi-star-fill me-1"></i> Beri Rating
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <script>
                    new QRCode(document.getElementById("qrcode-<?= $r['id'] ?>"), {
                        text: "<?= e($r['qr_token']) ?>",
                        width: 120,
                        height: 120,
                        colorDark : "#000000",
                        colorLight : "#ffffff",
                        correctLevel : QRCode.CorrectLevel.H
                    });
                </script>
            </div>
            <?php endwhile; ?>
        </div>
    </div>

    <!-- Modal Perbesar QR -->
    <div class="modal fade" id="modalQR" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content text-center p-4 rounded-4">
                <h6 class="fw-bold mb-1" id="modalQrBarang"></h6>
                <p class="small text-muted mb-3" id="modalQrKode"></p>
                <div id="modalQrContainer" class="d-flex justify-content-center my-2"></div>
                <p class="small text-muted mt-3 mb-0">Arahkan ke kamera petugas</p>
            </div>
        </div>
    </div>

    <!-- Modal Beri Rating -->
    <div class="modal fade" id="modalRating" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title fw-bold text-dark"><i class="bi bi-star-fill me-1"></i> Penilaian Kondisi & Layanan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <input type="hidden" name="peminjaman_id" id="ratingPinjamId">
                    <h6 class="fw-bold mb-0" id="ratingNamaBarang"></h6>
                    <small class="text-muted d-block mb-3" id="ratingKodeTrx"></small>

                    <div class="star-rating mb-3">
                        <input type="radio" name="rating" id="star5" value="5" required><label for="star5" title="Sangat Baik">&#9733;</label>
                        <input type="radio" name="rating" id="star4" value="4"><label for="star4" title="Baik">&#9733;</label>
                        <input type="radio" name="rating" id="star3" value="3"><label for="star3" title="Cukup">&#9733;</label>
                        <input type="radio" name="rating" id="star2" value="2"><label for="star2" title="Kurang">&#9733;</label>
                        <input type="radio" name="rating" id="star1" value="1"><label for="star1" title="Buruk">&#9733;</label>
                    </div>

                    <div class="text-start">
                        <label class="form-label small fw-semibold">Ulasan Kondisi Barang (Opsional)</label>
                        <textarea name="ulasan" class="form-control" rows="3" placeholder="Contoh: Barang berfungsi normal, baterai penuh, kelengkapan lengkap..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="kirim_rating" class="btn btn-primary w-100 fw-semibold">Kirim Rating</button>
                </div>
            </form>
        </div>
    </div>


    <!-- Modal Chat Per Transaksi (Tabel chat_pesan) -->
    <div class="modal fade" id="modalChatTransaksi" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 overflow-hidden">
                <div class="modal-header bg-primary text-white">
                    <div>
                        <h6 class="modal-title fw-bold mb-0" id="chatTrxTitle">Chat Transaksi</h6>
                        <small class="text-white-50" id="chatTrxSubtitle"></small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body bg-light d-flex flex-column gap-2" id="chatTrxMessages" style="height: 290px; overflow-y: auto;">
                    <div class="text-center text-muted small my-auto">Memuat pesan...</div>
                </div>
                <form id="formChatTransaksi" class="modal-footer bg-white d-flex gap-2">
                    <input type="hidden" id="chatTrxId">
                    <input type="text" id="inputChatTrx" class="form-control" placeholder="Tulis pesan konfirmasi transaksi..." autocomplete="off" required>
                    <button type="submit" class="btn btn-primary fw-semibold px-3"><i class="bi bi-send-fill"></i></button>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function perbesarQR(token, kode, barang) {
            document.getElementById('modalQrBarang').innerText = barang;
            document.getElementById('modalQrKode').innerText = kode + " (" + token + ")";
            const container = document.getElementById('modalQrContainer');
            container.innerHTML = "";
            new QRCode(container, {
                text: token,
                width: 210,
                height: 210
            });
            new bootstrap.Modal(document.getElementById('modalQR')).show();
        }

        function bukaModalRating(pinjamId, barang, kode) {
            document.getElementById('ratingPinjamId').value = pinjamId;
            document.getElementById('ratingNamaBarang').innerText = barang;
            document.getElementById('ratingKodeTrx').innerText = kode;
            new bootstrap.Modal(document.getElementById('modalRating')).show();
        }

        let activeTrxId = 0;
        let pollTrxInterval = null;

        function escapeTrxHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        let trxMessagesMap = {};

        function hapusPesanTransaksi(msgId) {
            if (!confirm('Hapus pesan ini?')) return;
            fetch('../api/chat_transaksi.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', id: msgId })
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' && activeTrxId) {
                    muatPesanTransaksi(activeTrxId);
                } else {
                    alert(data.message || 'Gagal menghapus pesan.');
                }
            })
            .catch(() => {});
        }

        function lihatProfilTrx(msgId) {
            const m = trxMessagesMap[msgId];
            if (!m) return;
            alert(
                `Profil Pengirim\n` +
                `Nama: ${m.nama_pengirim} (${m.role_pengirim})\n` +
                `NIM/NIP: ${m.nim_pengirim || '-'}\n` +
                `Fakultas: ${m.fakultas_pengirim || '-'}\n` +
                `Email: ${m.email_pengirim || '-'}\n` +
                `No. HP: ${m.no_hp_pengirim || '-'}`
            );
        }

        function muatPesanTransaksi(pinjamId) {
            const box = document.getElementById('chatTrxMessages');
            fetch(`../api/chat_transaksi.php?peminjaman_id=${pinjamId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        trxMessagesMap = {};
                        if (!data.messages || data.messages.length === 0) {
                            box.innerHTML = `<div class="text-center text-muted small my-auto">Belum ada pesan konfirmasi pada transaksi ini.</div>`;
                            return;
                        }
                        box.innerHTML = data.messages.map(m => {
                            trxMessagesMap[m.id] = m;
                            const btnDel = m.is_mine
                                ? `<button type="button" class="btn btn-link btn-sm text-danger p-0 ms-2 text-decoration-none" onclick="hapusPesanTransaksi(${m.id})" style="font-size:0.72rem;"><i class="bi bi-trash"></i> Hapus</button>`
                                : '';
                            return `
                            <div class="d-flex align-items-end gap-2 ${m.is_mine ? 'flex-row-reverse' : ''}">
                                <img src="${escapeTrxHtml(m.foto_pengirim || '../img/people/user-icon.png')}"
                                     onclick="lihatProfilTrx(${m.id})" title="Lihat profil pengirim"
                                     class="rounded-circle border flex-shrink-0" style="width:28px;height:28px;object-fit:cover;cursor:pointer;">
                                <div class="d-flex flex-column ${m.is_mine ? 'align-items-end' : 'align-items-start'}" style="max-width: 80%;">
                                    <div class="px-3 py-2 rounded-3 shadow-sm small ${m.is_mine ? 'bg-primary text-white' : 'bg-white border text-dark'}">
                                        ${escapeTrxHtml(m.pesan)}
                                    </div>
                                    <small class="text-muted mt-1" style="font-size: 0.7rem;">
                                        <a href="javascript:void(0)" onclick="lihatProfilTrx(${m.id})" class="text-decoration-none fw-semibold text-dark">${escapeTrxHtml(m.nama_pengirim)}</a>
                                        (${escapeTrxHtml(m.role_pengirim)}) • ${escapeTrxHtml(m.waktu)}${btnDel}
                                    </small>
                                </div>
                            </div>`;
                        }).join('');
                        box.scrollTop = box.scrollHeight;
                        if (window.refreshChatNotifications) window.refreshChatNotifications();
                    }
                })
                .catch(() => {});
        }

        function bukaChatTransaksi(pinjamId, kodeTrx, namaBarang) {
            activeTrxId = pinjamId;
            document.getElementById('chatTrxId').value = pinjamId;
            document.getElementById('chatTrxTitle').innerText = "Chat Transaksi • " + kodeTrx;
            document.getElementById('chatTrxSubtitle').innerText = namaBarang;
            document.getElementById('chatTrxMessages').innerHTML = `<div class="text-center text-muted small my-auto">Memuat pesan...</div>`;
            muatPesanTransaksi(pinjamId);
            if (pollTrxInterval) clearInterval(pollTrxInterval);
            pollTrxInterval = setInterval(() => {
                if (activeTrxId === pinjamId) muatPesanTransaksi(pinjamId);
            }, 3000);
            new bootstrap.Modal(document.getElementById('modalChatTransaksi')).show();
        }

        const modalTrxEl = document.getElementById('modalChatTransaksi');
        if (modalTrxEl) {
            modalTrxEl.addEventListener('hidden.bs.modal', function () {
                activeTrxId = 0;
                if (pollTrxInterval) clearInterval(pollTrxInterval);
            });
        }

        const formChatTrx = document.getElementById('formChatTransaksi');
        if (formChatTrx) {
            formChatTrx.addEventListener('submit', function(e) {
                e.preventDefault();
                const pinjamId = parseInt(document.getElementById('chatTrxId').value, 10);
                const inputEl = document.getElementById('inputChatTrx');
                const pesan = inputEl.value.trim();
                if (!pinjamId || !pesan) return;

                inputEl.disabled = true;
                fetch('../api/chat_transaksi.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ peminjaman_id: pinjamId, pesan: pesan })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        inputEl.value = '';
                        muatPesanTransaksi(pinjamId);
                    } else {
                        alert(data.message || 'Gagal mengirim pesan.');
                    }
                })
                .finally(() => {
                    inputEl.disabled = false;
                    inputEl.focus();
                });
            });
        }

    </script>
</body>
</html>
