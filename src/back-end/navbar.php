<?php
$curr_page = basename($_SERVER['PHP_SELF'] ?? '');
?>
<link rel="stylesheet" href="../assets/style.css">
<nav class="navbar navbar-expand-lg cs-navbar sticky-top">
    <div class="container">
        <div class="d-flex align-items-center gap-2">
            <a class="navbar-brand" href="dashboard.php">
                <img src="../img/CampusShare Logo.png" alt="CampusShare">
                <span>CampusShare</span>
            </a>
            <span class="cs-badge-verified d-none d-md-inline-flex">
                <i class="bi bi-patch-check-fill"></i> Universitas Terverifikasi
            </span>
        </div>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navPeminjam">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navPeminjam">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-1">
                <li class="nav-item">
                    <a class="nav-link <?= $curr_page === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php">
                        <i class="bi bi-grid me-1"></i>Katalog Barang
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link position-relative d-inline-flex align-items-center <?= $curr_page === 'riwayat.php' ? 'active' : '' ?>" href="riwayat.php">
                        <i class="bi bi-qr-code me-1"></i>Riwayat &amp; QR
                        <span id="navTrxUnreadDot" class="d-none ms-1 bg-danger border border-light rounded-circle" style="width: 8px; height: 8px; display: inline-block;" title="Ada pesan chat transaksi belum dibaca"></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $curr_page === 'sedang_dipinjam.php' ? 'active' : '' ?>" href="../sedang_dipinjam.php">
                        <i class="bi bi-hourglass-split me-1"></i>Sedang Dipinjam
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link position-relative d-inline-flex align-items-center <?= $curr_page === 'chat.php' ? 'active' : '' ?>" href="chat.php">
                        <i class="bi bi-chat-dots me-1"></i>Pesan / Chat
                        <span id="navMhsUnreadDot" class="d-none ms-1 bg-danger border border-light rounded-circle" style="width: 8px; height: 8px; display: inline-block;" title="Ada pesan mahasiswa belum dibaca"></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $curr_page === 'profil.php' ? 'active' : '' ?>" href="profil.php">
                        <i class="bi bi-person-gear me-1"></i>Edit Profil
                    </a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-2">
                <a href="profil.php" class="cs-user-chip" title="Edit Profil Saya">
                    <img src="<?= e(user_foto_url($_SESSION['foto_profil'] ?? '', '../')) ?>" alt="Profil">
                    <span><?= e($_SESSION['nama']) ?></span>
                </a>
                <a href="../auth/logout.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold">
                    Keluar
                </a>
            </div>
        </div>
    </div>
</nav>
<script>window.CS_NOTIF_API = '../api/chat_transaksi.php?unread_summary=1';</script>
<script src="../assets/chat_notif.js"></script>
