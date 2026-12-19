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
})();