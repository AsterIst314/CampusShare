-- Database: campus_share
CREATE DATABASE IF NOT EXISTS `campus_share` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `campus_share`;

-- Tabel Users (Role: petugas & peminjam)
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_lengkap` varchar(100) NOT NULL,
  `nim_nip` varchar(30) NOT NULL UNIQUE,
  `email` varchar(100) NOT NULL UNIQUE,
  `password` varchar(255) NOT NULL,
  `role` enum('petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_hp` varchar(20) DEFAULT NULL,
  `fakultas` varchar(100) DEFAULT NULL,
  `foto_profil` varchar(255) NOT NULL DEFAULT 'people/user-icon.png',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Akun Default (Password: 123456)
INSERT INTO `users` (`nama_lengkap`, `nim_nip`, `email`, `password`, `role`, `no_hp`, `fakultas`) VALUES
('Admin Petugas Kampus', '199001012020', 'petugas@kampus.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'petugas', '081234567890', 'Unit Pusat / Umum'),
('Saiful Rokhim', '2413020001', 'saiful@student.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'peminjam', '085712345678', 'Fakultas Teknik');

-- Tabel Kategori Barang
CREATE TABLE `kategori` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `kategori` (`nama_kategori`) VALUES
('Multimedia & Kamera'),
('Audio & Sound System'),
('Jaringan & Komputer'),
('Peralatan Acara');

-- Tabel Barang
CREATE TABLE `barang` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_barang` varchar(30) NOT NULL UNIQUE,
  `kategori_id` int(11) NOT NULL,
  `fakultas` varchar(100) NOT NULL DEFAULT 'Unit Pusat / Umum',
  `nama_barang` varchar(150) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `stok_total` int(11) NOT NULL DEFAULT 1,
  `stok_tersedia` int(11) NOT NULL DEFAULT 1,
  `kondisi` enum('Baik','Rusak Ringan','Perbaikan') NOT NULL DEFAULT 'Baik',
  `foto` varchar(255) DEFAULT 'default.png',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`kategori_id`) REFERENCES `kategori`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `barang` (`kode_barang`, `kategori_id`, `fakultas`, `nama_barang`, `deskripsi`, `stok_total`, `stok_tersedia`, `kondisi`, `foto`) VALUES
('BRG-001', 1, 'Fakultas Ilmu Komputer', 'Proyektor Epson EB-X500', 'Proyektor XGA 3600 Lumens lengkap dengan kabel HDMI & tas', 5, 5, 'Baik', 'item-1.png'),
('BRG-002', 1, 'Unit Pusat / Umum', 'Kamera DSLR Canon EOS 600D', 'Lensa Kit 18-55mm, baterai, charger, tas kamera', 3, 3, 'Baik', 'item-2.png'),
('BRG-003', 2, 'Fakultas Ekonomi & Bisnis', 'Wireless Mic Shure Dual', '2 Mic Wireless + Receiver + Adaptor', 4, 4, 'Baik', 'item-3.png'),
('BRG-004', 3, 'Fakultas Teknik', 'Kabel LAN Roll 50 Meter Cat6', 'Sudah terpasang konektor RJ45 siap pakai', 6, 6, 'Baik', 'item-4.png'),
('BRG-005', 4, 'Fakultas Hukum', 'Podium Portable & Stand Banner', 'Podium lipat aluminium + stand X-Banner untuk seminar', 2, 2, 'Baik', 'item-5.png'),
('BRG-006', 2, 'Fakultas Keguruan & Ilmu Pendidikan', 'Speaker Portable Bluetooth 15 Inch', 'Speaker aktif dengan baterai isi ulang dan 2 mic kabel', 3, 3, 'Baik', 'item-6.png');

-- Tabel Peminjaman (Dengan Token QR Unik)
CREATE TABLE `peminjaman` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_transaksi` varchar(50) NOT NULL UNIQUE,
  `qr_token` varchar(100) NOT NULL UNIQUE,
  `user_id` int(11) NOT NULL,
  `barang_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `tgl_pinjam` datetime NOT NULL,
  `tgl_kembali_rencana` datetime NOT NULL,
  `tgl_kembali_aktual` datetime DEFAULT NULL,
  `keperluan` text NOT NULL,
  `status` enum('menunggu_persetujuan','disetujui_siap_ambil','dipinjam','dikembalikan','ditolak') NOT NULL DEFAULT 'menunggu_persetujuan',
  `catatan_petugas` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_tgl_kembali` (`tgl_kembali_rencana`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`barang_id`) REFERENCES `barang`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Chat / Pesan Konfirmasi Peminjaman
CREATE TABLE `chat_pesan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `peminjaman_id` int(11) NOT NULL,
  `pengirim_id` int(11) NOT NULL,
  `pesan` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`pengirim_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Chat Sesama Mahasiswa (Peer-to-Peer)
CREATE TABLE IF NOT EXISTS `chat_mahasiswa` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tambah satu akun mahasiswa contoh agar langsung bisa tes chat sesama mahasiswa
INSERT IGNORE INTO `users` (`nama_lengkap`, `nim_nip`, `email`, `password`, `role`, `no_hp`, `fakultas`) VALUES
('Rizky Pratama', '2413020015', 'rizky@student.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'peminjam', '085698765432', 'Fakultas Ilmu Komputer');

-- Tabel Rating & Ulasan Barang setelah dikembalikan
CREATE TABLE IF NOT EXISTS `rating_ulasan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `peminjaman_id` int(11) NOT NULL UNIQUE,
  `user_id` int(11) NOT NULL,
  `barang_id` int(11) NOT NULL,
  `rating` tinyint(1) NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
  `ulasan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`barang_id`) REFERENCES `barang`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
