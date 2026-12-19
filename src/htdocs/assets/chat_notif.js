(function () {
    let lastNotifiedTrxMaxId = null;
    let lastNotifiedMhsMaxId = null;
    let audioUnlocked = false;
    let sharedAudioCtx = null;

    function getAudioContext() {
        if (!sharedAudioCtx) {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (AudioCtx) {
                sharedAudioCtx = new AudioCtx();
            }
        }
        if (sharedAudioCtx && sharedAudioCtx.state === 'suspended') {
            sharedAudioCtx.resume().catch(() => { });
        }
        return sharedAudioCtx;
    }

    ['click', 'keydown', 'touchstart'].forEach(evt => {
        document.addEventListener(evt, function unlock() {
            audioUnlocked = true;
            getAudioContext();
        }, { passive: true });
    });

    window.playChatNotifSound = function () {
        try {
            const ctx = getAudioContext();
            if (!ctx) return;

            const now = ctx.currentTime;
            // Nada ting-tong lembut (2 nada harmonis)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(880, now); // A5
            gain1.gain.setValueAtTime(0.001, now);
            gain1.gain.exponentialRampToValueAtTime(0.18, now + 0.02);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.18);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.19);

            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(1174.66, now + 0.14); // D6
            gain2.gain.setValueAtTime(0.001, now + 0.14);
            gain2.gain.exponentialRampToValueAtTime(0.2, now + 0.16);
            gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.42);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.14);
            osc2.stop(now + 0.44);
        } catch (e) { }
    };

    function showToastNotif(title, bodyText) {
        let container = document.getElementById('csNotifToastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'csNotifToastContainer';
            container.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;display:flex;flex-direction:column;gap:8px;max-width:320px;';
            document.body.appendChild(container);
        }
        const toast = document.createElement('div');
        toast.className = 'bg-dark text-white px-3 py-2 rounded-3 shadow-lg border border-secondary d-flex align-items-start gap-2';
        toast.style.cssText = 'animation: fadeIn 0.25s ease; font-size: 0.85rem;';
        toast.innerHTML = `
            <span class="badge bg-danger rounded-circle p-1 mt-1" style="width:10px;height:10px;"></span>
            <div class="flex-grow-1">
                <div class="fw-bold">${title}</div>
                <div class="text-white-50 small">${bodyText}</div>
            </div>
        `;
        container.appendChild(toast);
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s';
            setTimeout(() => toast.remove(), 300);
        }, 4500);
    }

    window.refreshChatNotifications = function () {
        const apiUrl = window.CS_NOTIF_API || '../api/chat_transaksi.php?unread_summary=1';
        fetch(apiUrl)
            .then(r => r.json())
            .then(data => {
                if (!data || data.status !== 'success') return;

                const perTrx = data.per_transaksi || {};
                const totalTrxUnread = parseInt(data.total_unread || 0, 10);
                const maxTrxId = parseInt(data.max_unread_id || 0, 10);
                const mhsUnread = parseInt(data.mhs_unread || 0, 10);
                const mhsMaxId = parseInt(data.mhs_max_id || 0, 10);

                // Update titik merah pada setiap tombol Chat Transaksi
                document.querySelectorAll('[data-chat-trx-dot]').forEach(dotEl => {
                    const pid = dotEl.getAttribute('data-chat-trx-dot');
                    const count = parseInt(perTrx[pid] || 0, 10);
                    if (count > 0) {
                        dotEl.classList.remove('d-none');
                        dotEl.title = count + ' pesan belum dibaca';
                    } else {
                        dotEl.classList.add('d-none');
                    }
                });

                // Update titik merah di menu navbar (Tiket QR & Riwayat / Data Peminjaman)
                const navTrxDot = document.getElementById('navTrxUnreadDot');
                if (navTrxDot) {
                    if (totalTrxUnread > 0) {
                        navTrxDot.classList.remove('d-none');
                    } else {
                        navTrxDot.classList.add('d-none');
                    }
                }

                // Update titik merah di menu navbar Chat Mahasiswa
                const navMhsDot = document.getElementById('navMhsUnreadDot');
                if (navMhsDot) {
                    if (mhsUnread > 0) {
                        navMhsDot.classList.remove('d-none');
                    } else {
                        navMhsDot.classList.add('d-none');
                    }
                }

                // Cek apakah ada pesan baru masuk sejak pengecekan terakhir
                let adaPesanBaru = false;
                let jenisPesan = '';

                if (lastNotifiedTrxMaxId === null) {
                    lastNotifiedTrxMaxId = maxTrxId;
                } else if (maxTrxId > lastNotifiedTrxMaxId) {
                    lastNotifiedTrxMaxId = maxTrxId;
                    adaPesanBaru = true;
                    jenisPesan = 'Pesan baru pada Chat Transaksi';
                }

                if (lastNotifiedMhsMaxId === null) {
                    lastNotifiedMhsMaxId = mhsMaxId;
                } else if (mhsMaxId > lastNotifiedMhsMaxId) {
                    lastNotifiedMhsMaxId = mhsMaxId;
                    adaPesanBaru = true;
                    jenisPesan = 'Pesan baru di Chat Mahasiswa';
                }

                if (adaPesanBaru) {
                    window.playChatNotifSound();
                    showToastNotif('Notifikasi Chat Masuk', jenisPesan);
                }
            })
            .catch(() => { });
    };

    document.addEventListener('DOMContentLoaded', function () {
        window.refreshChatNotifications();
        setInterval(window.refreshChatNotifications, 3000);
    });
})();