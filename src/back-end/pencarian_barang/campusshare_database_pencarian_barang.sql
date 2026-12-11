CREATE DATABASE IF NOT EXISTS db_campusshare;
USE db_campusshare;

CREATE TABLE `barang` (
  `id_barang` INT(11) NOT NULL AUTO_INCREMENT,
  `nama_barang` VARCHAR(100) NOT NULL,
  `kategori` ENUM('Alat Elektronik', 'Alat Tulis', 'Perlengkapan Praktikum') NOT NULL,
  `kondisi` ENUM('Baru', 'Baik', 'Layak Pakai') NOT NULL,
  `stok` INT(11) NOT NULL DEFAULT 1,
  `deskripsi` TEXT,
  PRIMARY KEY (`id_barang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `barang` (`nama_barang`, `kategori`, `kondisi`, `stok`, `deskripsi`) VALUES
('Proyektor Epson EB-X500', 'Alat Elektronik', 'Baik', 3, 'Proyektor HDMI/VGA untuk presentasi kelas'),
('Kabel HDMI 5 Meter', 'Alat Elektronik', 'Baru', 5, 'Kabel HDMI high-speed'),
('Spidol Whiteboard Snowman (Set)', 'Alat Tulis', 'Baru', 10, 'Paket 4 warna lengkap dengan penghapus'),
('Kalkulator Scientific Casio fx-991EX', 'Alat Elektronik', 'Layak Pakai', 4, 'Kalkulator teknik dan statistik'),
('Papan Jalan / Clipboard Kayu', 'Alat Tulis', 'Baik', 8, 'Ukuran folio untuk ujian/survey lapangan'),
('Multimeter Digital DT-830B', 'Perlengkapan Praktikum', 'Baik', 6, 'Alat ukur tegangan dan arus listrik');
