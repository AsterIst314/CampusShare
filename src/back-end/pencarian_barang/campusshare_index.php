<?php include 'config.php'; ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CampusShare - Katalog Peminjaman Barang</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="navbar">
    <div class="container">
        <h1>CampusShare</h1>
        <span>Sistem Peminjaman Alat & Perlengkapan Kuliah</span>
    </div>
</header>

<main class="container">
    <!-- Section Pencarian & Filter -->
    <section class="filter-box">
        <form id="formPencarian" method="GET" action="">
            <div class="filter-grid">
                <!-- Task 1: Input kata kunci -->
                <div class="form-group search-input">
                    <label for="keyword">Cari Nama Barang</label>
                    <input type="text" id="keyword" name="keyword" placeholder="Ketik nama barang (misal: Proyektor, Spidol)...">
                </div>

                <!-- Task 2: Filter Kategori -->
                <div class="form-group">
                    <label for="kategori">Kategori</label>
                    <select id="kategori" name="kategori">
                        <option value="">Semua Kategori</option>
                        <option value="Alat Elektronik">Alat Elektronik</option>
                        <option value="Alat Tulis">Alat Tulis</option>
                        <option value="Perlengkapan Praktikum">Perlengkapan Praktikum</option>
                    </select>
                </div>

                <!-- User Story: Filter Kondisi -->
                <div class="form-group">
                    <label for="kondisi">Kondisi Barang</label>
                    <select id="kondisi" name="kondisi">
                        <option value="">Semua Kondisi</option>
                        <option value="Baru">Baru</option>
                        <option value="Baik">Baik</option>
                        <option value="Layak Pakai">Layak Pakai</option>
                    </select>
                </div>

                <!-- Task 3: Tombol Cari -->
                <div class="form-group btn-group">
                    <button type="submit" id="btnCari" class="btn-cari">Cari</button>
                </div>
            </div>
        </form>
    </section>

    <!-- Status Loading -->
    <div id="loading" class="loading" style="display: none;">Memuat katalog barang...</div>

    <!-- Container Hasil Pencarian -->
    <section id="hasilKatalog" class="katalog-grid">
        <?php include 'cari_barang.php'; ?>
    </section>
</main>

<script>
    const formPencarian = document.getElementById('formPencarian');
    const inputKeyword  = document.getElementById('keyword');
    const selectKategori = document.getElementById('kategori');
    const selectKondisi  = document.getElementById('kondisi');
    const hasilKatalog  = document.getElementById('hasilKatalog');
    const loading       = document.getElementById('loading');

    let debounceTimer;

    // Fungsi mengambil hasil pencarian secara otomatis / via tombol cari
    function updateHasilPencarian() {
        const keyword  = encodeURIComponent(inputKeyword.value);
        const kategori = encodeURIComponent(selectKategori.value);
        const kondisi  = encodeURIComponent(selectKondisi.value);

        loading.style.display = 'block';

        fetch(`cari_barang.php?keyword=${keyword}&kategori=${kategori}&kondisi=${kondisi}`)
            .then(response => response.text())
            .then(html => {
                hasilKatalog.innerHTML = html;
                loading.style.display = 'none';
            })
            .catch(error => {
                console.error('Error:', error);
                loading.style.display = 'none';
            });
    }

    // 1. Pembaruan otomatis saat mengetik kata kunci (dengan jeda 300ms agar ringan)
    inputKeyword.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(updateHasilPencarian, 300);
    });

    // 2. Pembaruan otomatis saat opsi kategori atau kondisi diubah
    selectKategori.addEventListener('change', updateHasilPencarian);
    selectKondisi.addEventListener('change', updateHasilPencarian);

    // 3. Pembaruan saat tombol "Cari" ditekan
    formPencarian.addEventListener('submit', function(e) {
        e.preventDefault();
        clearTimeout(debounceTimer);
        updateHasilPencarian();
    });

    // Fungsi reset saat barang tidak ditemukan
    function resetFilter() {
        inputKeyword.value = '';
        selectKategori.value = '';
        selectKondisi.value = '';
        updateHasilPencarian();
    }
</script>

</body>
</html>
