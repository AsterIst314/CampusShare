<?php
require_once '../config/koneksi.php';
cek_login('petugas');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scan QR Serah Terima - CampusShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Library HTML5-QRCode untuk Scan Kamera Langsung -->
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <style>
        #reader {
            width: 100%;
            border-radius: 12px;
            overflow: hidden;
            border: 2px solid #dee2e6;
        }
    </style>
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <div class="row justify-content-center">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-header bg-dark text-white py-3 rounded-top-4">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-qr-code-scan text-warning me-2"></i>Scanner QR Serah Terima & Pengembalian</h5>
                    </div>
                    <div class="card-body p-4">
                        <p class="text-muted small">
                            Arahkan kamera ke <strong>Tiket QR Code</strong> milik peminjam untuk memproses:
                            <br>• <strong>Pengambilan Barang</strong> (Status: Siap Ambil &rarr; Dipinjam)
                            <br>• <strong>Pengembalian Barang</strong> (Status: Dipinjam &rarr; Dikembalikan + Stok Otomatis Bertambah)
                        </p>

                        <!-- Area Kamera Scanner -->
                        <div id="reader" class="mb-3"></div>

                        <div class="text-center my-3 text-muted small">— ATAU INPUT TOKEN / KODE TRANSAKSI MANUAL —</div>

                        <form id="manualForm" class="input-group mb-3">
                            <input type="text" id="manualToken" class="form-control" placeholder="Masukkan Token QR atau Kode TRX..." required>
                            <button class="btn btn-primary fw-semibold" type="submit">Verifikasi</button>
                        </form>

                        <!-- Hasil Verifikasi AJAX -->
                        <div id="scanResult" class="mt-3"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let isProcessing = false;

        function prosesVerifikasiQR(qrToken) {
            if (isProcessing) return;
            isProcessing = true;

            const resultDiv = document.getElementById('scanResult');
            resultDiv.innerHTML = `<div class="alert alert-info"><span class="spinner-border spinner-border-sm me-2"></span>Memverifikasi QR Code...</div>`;

            fetch('../api/verifikasi_qr.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ token: qrToken })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    // Bunyi bip sukses sederhana
                    playBeep(880, 150);
                    resultDiv.innerHTML = `
                        <div class="alert alert-success border-success shadow-sm">
                            <h6 class="fw-bold mb-1"><i class="bi bi-check-circle-fill me-1"></i> ${data.title}</h6>
                            <p class="mb-2 small">${data.message}</p>
                            <div class="bg-white p-2 rounded border small text-dark">
                                <strong>Kode:</strong> ${data.detail.kode_transaksi}<br>
                                <strong>Peminjam:</strong> ${data.detail.nama_lengkap} (${data.detail.nim_nip})<br>
                                <strong>Barang:</strong> ${data.detail.nama_barang} (${data.detail.jumlah} unit)<br>
                                <strong>Status Baru:</strong> <span class="badge bg-success">${data.detail.status_baru}</span>
                            </div>
                            <button onclick="resetScanner()" class="btn btn-sm btn-success mt-3 w-100">Scan QR Berikutnya</button>
                        </div>
                    `;
                } else {
                    playBeep(300, 300);
                    resultDiv.innerHTML = `
                        <div class="alert alert-danger">
                            <h6 class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Gagal Verifikasi</h6>
                            <p class="mb-2 small">${data.message}</p>
                            <button onclick="resetScanner()" class="btn btn-sm btn-outline-danger">Coba Lagi</button>
                        </div>
                    `;
                }
            })
            .catch(err => {
                resultDiv.innerHTML = `<div class="alert alert-danger">Terjadi kesalahan jaringan: ${err}</div>`;
                isProcessing = false;
            });
        }

        function resetScanner() {
            document.getElementById('scanResult').innerHTML = '';
            document.getElementById('manualToken').value = '';
            isProcessing = false;
        }

        function playBeep(freq, duration) {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                osc.frequency.value = freq;
                osc.connect(ctx.destination);
                osc.start();
                setTimeout(() => osc.stop(), duration);
            } catch (e) {}
        }

        // Inisialisasi Kamera HTML5-QRCode
        function onScanSuccess(decodedText, decodedResult) {
            prosesVerifikasiQR(decodedText);
        }

        let html5QrcodeScanner = new Html5QrcodeScanner(
            "reader",
            { fps: 10, qrbox: { width: 250, height: 250 } },
            false
        );
        html5QrcodeScanner.render(onScanSuccess);

        // Submit Form Manual
        document.getElementById('manualForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const token = document.getElementById('manualToken').value.trim();
            if (token) {
                isProcessing = false;
                prosesVerifikasiQR(token);
            }
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
