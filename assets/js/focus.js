/* =============================================================
   STUVIA - Timer Focus Mode + Layar Penuh
   -------------------------------------------------------------
   - Timer dihitung dari "waktu selesai" (bukan dikurangi tiap detik)
     sehingga tetap akurat walau tab di-minimize.
   - Layar penuh memakai Fullscreen API. Di browser yang tidak
     mendukung (mis. Safari iPhone) dipakai "layar penuh tiruan"
     dengan CSS (class .is-pseudo-fullscreen).
   - Layar dijaga tetap menyala (Wake Lock API) selama timer berjalan.
   ============================================================= */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var stage = document.getElementById('focusStage');
    if (!stage) { return; }

    var elWaktu = document.getElementById('focusTime');
    var elRing = document.getElementById('focusRingBar');
    var tombolFs = document.getElementById('btnFullscreen');
    var formSelesai = document.getElementById('formSelesai');
    var statusSesi = document.getElementById('statusSesi');

    var total = parseInt(stage.dataset.total, 10);
    var waktuSelesai = Date.now() + parseInt(stage.dataset.remaining, 10) * 1000;
    var keliling = 2 * Math.PI * 54;
    var judulAsli = document.title;
    var sudahSelesai = false;

    /* ---------- Timer ---------- */
    function format(detik) {
        var j = Math.floor(detik / 3600);
        var m = Math.floor((detik % 3600) / 60);
        var d = detik % 60;
        var mmss = String(m).padStart(2, '0') + ':' + String(d).padStart(2, '0');
        return j > 0 ? j + ':' + mmss : mmss;
    }

    function tick() {
        var sisa = Math.max(0, Math.round((waktuSelesai - Date.now()) / 1000));
        var teks = format(sisa);

        elWaktu.textContent = teks;
        elRing.style.strokeDashoffset = String(keliling * (1 - sisa / total));
        document.title = teks + ' · Fokus — STUVIA';

        if (sisa <= 0 && !sudahSelesai) {
            sudahSelesai = true;
            selesai();
        }
    }

    function selesai() {
        document.title = '✅ Selesai! — STUVIA';
        bunyi();
        statusSesi.value = 'Completed';
        formSelesai.dataset.confirmed = '1';
        setTimeout(function () { formSelesai.submit(); }, 600);
    }

    // Bunyi "ding" singkat (tanpa file audio)
    function bunyi() {
        try {
            var ctx = new (window.AudioContext || window.webkitAudioContext)();
            [0, 0.25].forEach(function (jeda) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.frequency.value = 880;
                gain.gain.setValueAtTime(0.2, ctx.currentTime + jeda);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + jeda + 0.4);
                osc.connect(gain).connect(ctx.destination);
                osc.start(ctx.currentTime + jeda);
                osc.stop(ctx.currentTime + jeda + 0.4);
            });
        } catch (e) { /* browser tanpa Web Audio: lewati */ }
    }

    elRing.style.strokeDasharray = String(keliling);
    tick();
    setInterval(tick, 500);
    document.addEventListener('visibilitychange', tick);

    // Jaga session server tetap hidup selama sesi panjang
    setInterval(function () {
        fetch(window.location.href, { method: 'HEAD', credentials: 'same-origin', cache: 'no-store' }).catch(function () {});
    }, 5 * 60 * 1000);

    /* ---------- Layar tetap menyala ---------- */
    var wakeLock = null;
    function mintaWakeLock() {
        if ('wakeLock' in navigator && document.visibilityState === 'visible') {
            navigator.wakeLock.request('screen').then(function (lock) { wakeLock = lock; }).catch(function () {});
        }
    }
    mintaWakeLock();
    document.addEventListener('visibilitychange', mintaWakeLock);

    /* ---------- Layar penuh ---------- */
    function elemenFullscreen() {
        return document.fullscreenElement || document.webkitFullscreenElement || null;
    }

    function sedangFullscreen() {
        return !!elemenFullscreen() || stage.classList.contains('is-pseudo-fullscreen');
    }

    function perbaruiTombol() {
        var aktif = sedangFullscreen();
        stage.classList.toggle('is-fullscreen', aktif);
        tombolFs.querySelector('i').className = 'bi me-1 ' + (aktif ? 'bi-fullscreen-exit' : 'bi-arrows-fullscreen');
        tombolFs.querySelector('span').textContent = aktif ? 'Keluar Layar Penuh' : 'Layar Penuh';
        tombolFs.setAttribute('aria-pressed', aktif ? 'true' : 'false');
    }

    function masukPseudo() {
        stage.classList.add('is-pseudo-fullscreen');
        document.body.classList.add('overflow-hidden');
        perbaruiTombol();
    }

    function masuk() {
        var minta = stage.requestFullscreen || stage.webkitRequestFullscreen;

        if (!minta) {
            masukPseudo();
            return;
        }

        try {
            var hasil = minta.call(stage, { navigationUI: 'hide' });
            if (hasil && typeof hasil.catch === 'function') {
                hasil.catch(masukPseudo);
            }
        } catch (e) {
            masukPseudo();
            return;
        }

        // Sebagian browser (mis. di dalam aplikasi/iframe) diam saja tanpa error
        // → kalau 0,5 detik belum layar penuh, pakai layar penuh tiruan
        setTimeout(function () {
            if (!sedangFullscreen()) { masukPseudo(); }
        }, 500);

        // Kunci layar ke posisi saat ini di HP (kalau didukung)
        if (screen.orientation && screen.orientation.lock) {
            screen.orientation.lock(screen.orientation.type).catch(function () {});
        }
    }

    function keluar() {
        if (elemenFullscreen()) {
            (document.exitFullscreen || document.webkitExitFullscreen).call(document);
        }
        stage.classList.remove('is-pseudo-fullscreen');
        document.body.classList.remove('overflow-hidden');
        perbaruiTombol();
    }

    tombolFs.addEventListener('click', function () {
        sedangFullscreen() ? keluar() : masuk();
    });

    document.addEventListener('fullscreenchange', perbaruiTombol);
    document.addEventListener('webkitfullscreenchange', perbaruiTombol);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && stage.classList.contains('is-pseudo-fullscreen')) {
            keluar();
        }
    });

    // Modal konfirmasi berada di luar area layar penuh → keluar dulu
    formSelesai.addEventListener('submit', function () {
        if (formSelesai.dataset.confirmed !== '1' && sedangFullscreen()) {
            keluar();
        }
    });

    perbaruiTombol();
});
