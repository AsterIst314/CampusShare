<?php
include 'config.php';

$keyword  = isset($_GET['keyword']) ? mysqli_real_escape_string($conn, trim($_GET['keyword'])) : '';
$kategori = isset($_GET['kategori']) ? mysqli_real_escape_string($conn, trim($_GET['kategori'])) : '';
$kondisi  = isset($_GET['kondisi']) ? mysqli_real_escape_string($conn, trim($_GET['kondisi'])) : '';

// Menyusun query dinamis
$query = "SELECT * FROM barang WHERE 1=1";

if ($keyword !== '') {
    $query .= " AND (nama_barang LIKE '%$keyword%' OR deskripsi LIKE '%$keyword%')";
}
if ($kategori !== '') {
    $query .= " AND kategori = '$kategori'";
}
if ($kondisi !== '') {
    $query .= " AND kondisi = '$kondisi'";
}

$query .= " ORDER BY id_barang DESC";
$result = mysqli_query($conn, $query);

// TASK 4: Menampilkan pesan jika barang yang dicari tidak ditemukan
if (mysqli_num_rows($result) > 0) {
    while ($row = mysqli_fetch_assoc($result)) {
        $badgeClass = strtolower(str_replace(' ', '-', $row['kondisi']));
        echo '
        <div class="card-barang">
            <div class="card-header">
                <span class="tag-kategori">' . htmlspecialchars($row['kategori']) . '</span>
                <span class="tag-kondisi ' . $badgeClass . '">' . htmlspecialchars($row['kondisi']) . '</span>
            </div>
            <h3>' . htmlspecialchars($row['nama_barang']) . '</h3>
            <p class="deskripsi">' . htmlspecialchars($row['deskripsi']) . '</p>
            <div class="card-footer">
                <span class="stok">Tersedia: <strong>' . $row['stok'] . ' unit</strong></span>
                <button class="btn-pinjam">Ajukan Pinjam</button>
            </div>
        </div>';
    }
} else {
    // Pesan saat hasil kosong
    $detailPencarian = [];
    if ($keyword !== '')  $detailPencarian[] = 'kata kunci "<strong>' . htmlspecialchars($keyword) . '</strong>"';
    if ($kategori !== '') $detailPencarian[] = 'kategori <strong>' . htmlspecialchars($kategori) . '</strong>';
    if ($kondisi !== '')  $detailPencarian[] = 'kondisi <strong>' . htmlspecialchars($kondisi) . '</strong>';
    
    $infoFilter = count($detailPencarian) > 0 ? ' dengan ' . implode(', ', $detailPencarian) : '';

    echo '
    <div class="empty-state">
        <div class="empty-icon">🔍</div>
        <h3>Barang Tidak Ditemukan</h3>
        <p>Maaf, barang yang Anda cari' . $infoFilter . ' tidak tersedia di katalog CampusShare saat ini.</p>
        <button type="button" onclick="resetFilter()" class="btn-reset">Reset Pencarian & Filter</button>
    </div>';
}
?>
