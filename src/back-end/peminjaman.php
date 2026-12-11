<?php
require_once '../config/koneksi.php';
cek_login('petugas');

// Aksi Setujui atau Tolak (Menggunakan Prepared Statement & DB Transaction)
if (isset($_GET['aksi'], $_GET['id'])) {
    $id   = (int)$_GET['id'];
    $aksi = $_GET['aksi'];

    $stmt_p = mysqli_prepare($conn, "SELECT barang_id, jumlah, status FROM peminjaman WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_p, "i", $id);
    mysqli_stmt_execute($stmt_p);
    $res_p = mysqli_stmt_get_result($stmt_p);
    $p = mysqli_fetch_assoc($res_p);
    mysqli_stmt_close($stmt_p);

    if ($p && $p['status'] === 'menunggu_persetujuan') {
        $barang_id = (int)$p['barang_id'];
        $jumlah    = (int)$p['jumlah'];

        if ($aksi === 'setujui') {
            mysqli_begin_transaction($conn);
            try {
                // Kunci baris barang (FOR UPDATE) agar stok tidak bentrok saat diproses bersamaan
                $stmt_b = mysqli_prepare($conn, "SELECT stok_tersedia FROM barang WHERE id = ? FOR UPDATE");
                mysqli_stmt_bind_param($stmt_b, "i", $barang_id);
                mysqli_stmt_execute($stmt_b);
                $brg = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_b));
                mysqli_stmt_close($stmt_b);

                if ($brg && (int)$brg['stok_tersedia'] >= $jumlah) {
                    $stmt_upd_brg = mysqli_prepare($conn, "UPDATE barang SET stok_tersedia = stok_tersedia - ? WHERE id = ?");
                    mysqli_stmt_bind_param($stmt_upd_brg, "ii", $jumlah, $barang_id);
                    mysqli_stmt_execute($stmt_upd_brg);
                    mysqli_stmt_close($stmt_upd_brg);

                    $stmt_upd_pinjam = mysqli_prepare($conn, "UPDATE peminjaman SET status = 'disetujui_siap_ambil' WHERE id = ?");
                    mysqli_stmt_bind_param($stmt_upd_pinjam, "i", $id);
                    mysqli_stmt_execute($stmt_upd_pinjam);
                    mysqli_stmt_close($stmt_upd_pinjam);

                    mysqli_commit($conn);
                    $msg = "Peminjaman disetujui! QR Code peminjam kini aktif untuk pengambilan barang.";
                } else {
                    mysqli_rollback($conn);
                    $err = "Stok barang tidak mencukupi!";
                }
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $err = "Terjadi kesalahan sistem saat memproses persetujuan.";
            }
        } elseif ($aksi === 'tolak') {
            $stmt_tolak = mysqli_prepare($conn, "UPDATE peminjaman SET status = 'ditolak' WHERE id = ?");
            mysqli_stmt_bind_param($stmt_tolak, "i", $id);
            mysqli_stmt_execute($stmt_tolak);
            mysqli_stmt_close($stmt_tolak);
            $msg = "Pengajuan peminjaman ditolak.";
        }
    }
}

$my_admin_id = (int)$_SESSION['user_id'];

$stmt_list = mysqli_prepare($conn, "SELECT p.*, u.nama_lengkap, u.nim_nip, u.no_hp, b.nama_barang,
                             (SELECT COUNT(*) FROM chat_pesan cp WHERE cp.peminjaman_id = p.id AND cp.pengirim_id != ? AND cp.is_read = 0) AS unread_chat 
                             FROM peminjaman p 
                             JOIN users u ON p.user_id = u.id 
                             JOIN barang b ON p.barang_id = b.id 
                             ORDER BY p.created_at DESC");
mysqli_stmt_bind_param($stmt_list, "i", $my_admin_id);
mysqli_stmt_execute($stmt_list);
$list = mysqli_stmt_get_result($stmt_list);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Peminjaman - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <h3 class="fw-bold mb-3">Daftar Pengajuan & Transaksi Peminjaman</h3>

        <?php if (isset($msg)): ?><div class="alert alert-success"><?= e($msg) ?></div><?php endif; ?>
        <?php if (isset($err)): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>

        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Kode & Token QR</th>
                            <th>Peminjam</th>
                            <th>Barang & Jml</th>
                            <th>Jadwal Pinjam</th>
                            <th>Keperluan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = mysqli_fetch_assoc($list)): ?>
                        <tr>
                            <td>
                                <span class="badge bg-dark"><?= e($row['kode_transaksi']) ?></span><br>
                                <small class="text-muted font-monospace"><?= e($row['qr_token']) ?></small>
                            </td>
                            <td>
                                <strong><?= e($row['nama_lengkap']) ?></strong><br>
                                <small class="text-muted"><?= e($row['nim_nip']) ?> | <?= e($row['no_hp']) ?></small>
                            </td>
                            <td>
                                <?= e($row['nama_barang']) ?><br>
                                <span class="badge bg-secondary"><?= $row['jumlah'] ?> Unit</span>
                            </td>
                            <td class="small">
                                Pinjam: <?= date('d/m/Y H:i', strtotime($row['tgl_pinjam'])) ?><br>
                                Kembali: <?= date('d/m/Y H:i', strtotime($row['tgl_kembali_rencana'])) ?>
                            </td>
                            <td class="small"><?= e($row['keperluan']) ?></td>
                            <td>
                                <?php
                                $badge = [
                                    'menunggu_persetujuan' => 'bg-warning text-dark',
                                    'disetujui_siap_ambil' => 'bg-info text-dark',
                                    'dipinjam'             => 'bg-primary',
                                    'dikembalikan'         => 'bg-success',
                                    'ditolak'              => 'bg-danger'
                                ][$row['status']] ?? 'bg-secondary';
                                ?>
                                <span class="badge <?= $badge ?>"><?= strtoupper(str_replace('_', ' ', $row['status'])) ?></span>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                <?php if ($row['status'] === 'menunggu_persetujuan'): ?>
                                    <a href="?aksi=setujui&id=<?= $row['id'] ?>" class="btn btn-sm btn-success" onclick="return confirm('Setujui peminjaman ini?')">Setujui</a>
                                    <a href="?aksi=tolak&id=<?= $row['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Tolak peminjaman ini?')">Tolak</a>
                                <?php elseif ($row['status'] === 'disetujui_siap_ambil' || $row['status'] === 'dipinjam'): ?>
                                    <a href="scan_qr.php" class="btn btn-sm btn-warning fw-semibold"><i class="bi bi-qr-code-scan"></i> Scan QR</a>
                                <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary position-relative" onclick="bukaAdminChatTrx(<?= (int)$row['id'] ?>, '<?= e($row['kode_transaksi']) ?>', '<?= e(addslashes($row['nama_barang'] . ' - ' . $row['nama_lengkap'])) ?>')">
                                        <i class="bi bi-chat-dots"></i> Chat
                                        <span data-chat-trx-dot="<?= (int)$row['id'] ?>" class="<?= ((int)$row['unread_chat'] > 0) ? '' : 'd-none' ?> position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-light rounded-circle" title="Ada pesan belum dibaca">
                                            <span class="visually-hidden">Pesan belum dibaca</span>
                                        </span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Chat Transaksi Petugas (Tabel chat_pesan) -->
    <div class="modal fade" id="modalAdminChatTrx" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 overflow-hidden">
                <div class="modal-header bg-dark text-white">
                    <div>
                        <h6 class="modal-title fw-bold mb-0" id="adminChatTitle">Chat Transaksi</h6>
                        <small class="text-white-50" id="adminChatSub"></small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body bg-light d-flex flex-column gap-2" id="adminChatBox" style="height: 280px; overflow-y: auto;">
                    <div class="text-center text-muted small my-auto">Memuat pesan...</div>
                </div>
                <form id="formAdminChatTrx" class="modal-footer bg-white d-flex gap-2">
                    <input type="hidden" id="adminChatTrxId">
                    <input type="text" id="inputAdminChatTrx" class="form-control" placeholder="Balas pesan peminjam..." autocomplete="off" required>
                    <button type="submit" class="btn btn-primary fw-semibold px-3"><i class="bi bi-send-fill"></i></button>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let adminActiveTrx = 0;
        let adminTrxTimer = null;

        function escHtmlAdmin(t) {
            const d = document.createElement('div');
            d.textContent = t;
            return d.innerHTML;
        }

        let adminTrxMsgMap = {};

        function hapusAdminPesanTrx(msgId) {
            if (!confirm('Hapus pesan ini?')) return;
            fetch('../api/chat_transaksi.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', id: msgId })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success' && adminActiveTrx) {
                    muatAdminChatTrx(adminActiveTrx);
                } else {
                    alert(data.message || 'Gagal menghapus pesan.');
                }
            })
            .catch(() => {});
        }

        function lihatProfilAdminTrx(msgId) {
            const m = adminTrxMsgMap[msgId];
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

        function muatAdminChatTrx(id) {
            const box = document.getElementById('adminChatBox');
            fetch(`../api/chat_transaksi.php?peminjaman_id=${id}`)
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'success') {
                        adminTrxMsgMap = {};
                        if (!data.messages || data.messages.length === 0) {
                            box.innerHTML = `<div class="text-center text-muted small my-auto">Belum ada pesan pada transaksi ini.</div>`;
                            return;
                        }
                        box.innerHTML = data.messages.map(m => {
                            adminTrxMsgMap[m.id] = m;
                            const btnDel = m.is_mine
                                ? `<button type="button" class="btn btn-link btn-sm text-danger p-0 ms-2 text-decoration-none" onclick="hapusAdminPesanTrx(${m.id})" style="font-size:0.72rem;"><i class="bi bi-trash"></i> Hapus</button>`
                                : '';
                            return `
                            <div class="d-flex align-items-end gap-2 ${m.is_mine ? 'flex-row-reverse' : ''}">
                                <img src="${escHtmlAdmin(m.foto_pengirim || '../img/people/user-icon.png')}"
                                     onclick="lihatProfilAdminTrx(${m.id})" title="Lihat profil pengirim"
                                     class="rounded-circle border flex-shrink-0" style="width:28px;height:28px;object-fit:cover;cursor:pointer;">
                                <div class="d-flex flex-column ${m.is_mine ? 'align-items-end' : 'align-items-start'}" style="max-width: 80%;">
                                    <div class="px-3 py-2 rounded-3 shadow-sm small ${m.is_mine ? 'bg-primary text-white' : 'bg-white border text-dark'}">
                                        ${escHtmlAdmin(m.pesan)}
                                    </div>
                                    <small class="text-muted mt-1" style="font-size: 0.7rem;">
                                        <a href="javascript:void(0)" onclick="lihatProfilAdminTrx(${m.id})" class="text-decoration-none fw-semibold text-dark">${escHtmlAdmin(m.nama_pengirim)}</a>
                                        • ${escHtmlAdmin(m.waktu)}${btnDel}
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

        function bukaAdminChatTrx(id, kode, info) {
            adminActiveTrx = id;
            document.getElementById('adminChatTrxId').value = id;
            document.getElementById('adminChatTitle').innerText = "Chat Transaksi • " + kode;
            document.getElementById('adminChatSub').innerText = info;
            document.getElementById('adminChatBox').innerHTML = `<div class="text-center text-muted small my-auto">Memuat pesan...</div>`;
            muatAdminChatTrx(id);
            if (adminTrxTimer) clearInterval(adminTrxTimer);
            adminTrxTimer = setInterval(() => {
                if (adminActiveTrx === id) muatAdminChatTrx(id);
            }, 3000);
            new bootstrap.Modal(document.getElementById('modalAdminChatTrx')).show();
        }

        const adminModalEl = document.getElementById('modalAdminChatTrx');
        if (adminModalEl) {
            adminModalEl.addEventListener('hidden.bs.modal', () => {
                adminActiveTrx = 0;
                if (adminTrxTimer) clearInterval(adminTrxTimer);
            });
        }

        const formAdminChat = document.getElementById('formAdminChatTrx');
        if (formAdminChat) {
            formAdminChat.addEventListener('submit', function(e) {
                e.preventDefault();
                const id = parseInt(document.getElementById('adminChatTrxId').value, 10);
                const inp = document.getElementById('inputAdminChatTrx');
                const msg = inp.value.trim();
                if (!id || !msg) return;
                inp.disabled = true;
                fetch('../api/chat_transaksi.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ peminjaman_id: id, pesan: msg })
                })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'success') {
                        inp.value = '';
                        muatAdminChatTrx(id);
                    } else {
                        alert(data.message || 'Gagal mengirim pesan.');
                    }
                })
                .finally(() => {
                    inp.disabled = false;
                    inp.focus();
                });
            });
        }
    </script>

</body>
</html>
