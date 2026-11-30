/* =============================================================
   STUVIA - JavaScript umum (dipakai semua halaman)
   Membutuhkan bootstrap.bundle.min.js
   ============================================================= */
(function () {
    'use strict';

    var STUVIA = window.STUVIA = window.STUVIA || {};

    /* ---------- 1. Tema terang / gelap ---------- */
    function aturTema(tema) {
        document.documentElement.setAttribute('data-bs-theme', tema);
        try { localStorage.setItem('stuvia-theme', tema); } catch (e) {}
        document.dispatchEvent(new CustomEvent('stuvia:theme', { detail: tema }));
    }

    document.querySelectorAll('[data-theme-toggle]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            var sekarang = document.documentElement.getAttribute('data-bs-theme');
            aturTema(sekarang === 'dark' ? 'light' : 'dark');
        });
    });

    /* ---------- 2. Notifikasi (toast) ---------- */
    document.querySelectorAll('#toastContainer .toast').forEach(function (el) {
        bootstrap.Toast.getOrCreateInstance(el).show();
    });

    /** Tampilkan toast dari JavaScript: STUVIA.toast('Pesan', 'success') */
    STUVIA.toast = function (pesan, tipe) {
        tipe = tipe || 'info';
        var ikon = { success: 'bi-check-circle-fill', danger: 'bi-exclamation-octagon-fill', warning: 'bi-exclamation-triangle-fill', info: 'bi-info-circle-fill' };
        var el = document.createElement('div');
        el.className = 'toast stuvia-toast toast-' + tipe;
        el.setAttribute('role', 'status');
        el.innerHTML = '<div class="d-flex align-items-start gap-2 p-3"><i class="bi ' + ikon[tipe] + ' toast-icon"></i>' +
            '<div class="toast-body p-0 flex-grow-1"></div>' +
            '<button type="button" class="btn-close btn-sm" data-bs-dismiss="toast" aria-label="Tutup"></button></div>';
        el.querySelector('.toast-body').textContent = pesan;
        document.getElementById('toastContainer').appendChild(el);
        bootstrap.Toast.getOrCreateInstance(el, { delay: 5000 }).show();
    };

    /* ---------- 3. Buka modal otomatis (mis. setelah validasi gagal) ---------- */
    STUVIA.openModal = function (id) {
        var el = document.getElementById(id);
        if (el) {
            bootstrap.Modal.getOrCreateInstance(el).show();
        }
    };

    /* ---------- 4. Konfirmasi sebelum hapus ----------
       Pakai: <form data-confirm="Hapus tugas ini?" data-confirm-title="Hapus Tugas"> */
    var modalKonfirmasi = document.getElementById('confirmModal');
    var formMenunggu = null;

    document.addEventListener('submit', function (e) {
        var form = e.target;

        if (form.hasAttribute('data-confirm') && form.dataset.confirmed !== '1' && modalKonfirmasi) {
            e.preventDefault();
            formMenunggu = form;
            document.getElementById('confirmModalTitle').textContent = form.dataset.confirmTitle || 'Yakin?';
            document.getElementById('confirmModalText').textContent = form.dataset.confirm;
            document.getElementById('confirmModalOk').textContent = form.dataset.confirmButton || 'Ya, hapus';
            bootstrap.Modal.getOrCreateInstance(modalKonfirmasi).show();
            return;
        }

        // Validasi bawaan Bootstrap untuk form dengan class .needs-validation
        if (form.classList.contains('needs-validation') && !form.checkValidity()) {
            e.preventDefault();
            e.stopPropagation();
            form.classList.add('was-validated');
            var salah = form.querySelector(':invalid');
            if (salah) { salah.focus(); }
            return;
        }

        // Cegah klik dua kali: tombol kirim dinonaktifkan + spinner
        var tombol = e.submitter || form.querySelector('[type="submit"]');
        if (tombol && !tombol.hasAttribute('data-no-loading')) {
            setTimeout(function () {
                tombol.disabled = true;
                tombol.dataset.originalHtml = tombol.innerHTML;
                tombol.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' +
                    '<span role="status">Memproses…</span>';
            }, 0);
        }
    });

    if (modalKonfirmasi) {
        document.getElementById('confirmModalOk').addEventListener('click', function () {
            if (formMenunggu) {
                formMenunggu.dataset.confirmed = '1';
                bootstrap.Modal.getOrCreateInstance(modalKonfirmasi).hide();
                formMenunggu.requestSubmit ? formMenunggu.requestSubmit() : formMenunggu.submit();
            }
        });
    }

    // Halaman dibuka lagi lewat tombol Back → aktifkan kembali tombol
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            document.querySelectorAll('button[data-original-html]').forEach(function (b) {
                b.disabled = false;
                b.innerHTML = b.dataset.originalHtml;
            });
        }
    });

    /* ---------- 5. Tampilkan / sembunyikan password ---------- */
    document.querySelectorAll('[data-toggle-password]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            var input = document.querySelector(tombol.dataset.togglePassword);
            var tampil = input.type === 'password';
            input.type = tampil ? 'text' : 'password';
            tombol.innerHTML = tampil ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            tombol.setAttribute('aria-label', tampil ? 'Sembunyikan password' : 'Tampilkan password');
        });
    });

    /* ---------- 6. Checklist syarat password ----------
       Aturan sama dengan password_rules() di includes/helpers.php */
    var aturanPassword = {
        length: function (p) { return p.length >= 8; },
        upper: function (p) { return /[A-Z]/.test(p); },
        lower: function (p) { return /[a-z]/.test(p); },
        number: function (p) { return /[0-9]/.test(p); },
        symbol: function (p) { return /[^A-Za-z0-9]/.test(p); }
    };

    document.querySelectorAll('[data-password-rules]').forEach(function (input) {
        var daftar = document.querySelector(input.dataset.passwordRules);
        var bar = document.querySelector(input.dataset.strengthBar);
        var labelKekuatan = document.querySelector(input.dataset.strengthLabel);
        var konfirmasi = document.querySelector(input.dataset.confirmInput);

        function cekKonfirmasi() {
            if (!konfirmasi) { return; }
            var cocok = konfirmasi.value === '' || konfirmasi.value === input.value;
            konfirmasi.setCustomValidity(cocok ? '' : 'Konfirmasi password tidak sama.');
            konfirmasi.classList.toggle('is-invalid', !cocok);
            konfirmasi.classList.toggle('is-valid', konfirmasi.value !== '' && cocok);
        }

        function perbarui() {
            var p = input.value;
            var lolos = 0;
            var wajibLolos = true;

            Object.keys(aturanPassword).forEach(function (kunci) {
                var ok = aturanPassword[kunci](p);
                var li = daftar && daftar.querySelector('[data-rule="' + kunci + '"]');
                if (li) { li.classList.toggle('is-valid', ok); }
                if (ok) { lolos++; }
                if (!ok) { wajibLolos = false; }
            });

            // Bonus kalau password panjang
            if (p.length >= 12 && wajibLolos) { lolos++; }

            input.setCustomValidity(p === '' || wajibLolos ? '' : 'Password belum memenuhi syarat.');

            if (bar) {
                var persen = p === '' ? 0 : Math.min(100, lolos * 100 / 6);
                var tingkat = lolos <= 2 ? ['Lemah', 'bg-danger']
                    : (!wajibLolos ? ['Sedang', 'bg-warning']
                    : (lolos >= 6 ? ['Sangat kuat', 'bg-success'] : ['Kuat', 'bg-success']));
                bar.style.width = persen + '%';
                bar.className = 'progress-bar ' + tingkat[1];
                bar.parentElement.setAttribute('aria-valuenow', Math.round(persen));
                if (labelKekuatan) { labelKekuatan.textContent = p === '' ? '' : tingkat[0]; }
            }

            cekKonfirmasi();
        }

        input.addEventListener('input', perbarui);
        if (konfirmasi) { konfirmasi.addEventListener('input', cekKonfirmasi); }
        perbarui();
    });

    /* ---------- 7. Form tugas: status ↔ progress saling menyesuaikan ---------- */
    document.querySelectorAll('.js-task-form').forEach(function (form) {
        var status = form.querySelector('[name="status"]');
        var progress = form.querySelector('[name="progress"]');
        var output = form.querySelector('[data-progress-output]');

        function tampilkan() {
            if (output) { output.textContent = progress.value + '%'; }
        }

        status.addEventListener('change', function () {
            if (status.value === 'Completed') { progress.value = 100; }
            if (status.value === 'Pending') { progress.value = 0; }
            if (status.value === 'In Progress' && (progress.value === '0' || progress.value === '100')) { progress.value = 50; }
            tampilkan();
        });

        progress.addEventListener('input', function () {
            var nilai = parseInt(progress.value, 10);
            if (nilai === 100) { status.value = 'Completed'; }
            else if (nilai === 0) { status.value = 'Pending'; }
            else { status.value = 'In Progress'; }
            tampilkan();
        });

        tampilkan();
    });

    /* ---------- 8. Cek ukuran file sebelum upload ---------- */
    document.querySelectorAll('input[type="file"][data-max-mb]').forEach(function (input) {
        input.addEventListener('change', function () {
            var maks = parseFloat(input.dataset.maxMb) * 1024 * 1024;
            var file = input.files[0];
            if (file && file.size > maks) {
                input.value = '';
                STUVIA.toast('Ukuran file maksimal ' + input.dataset.maxMb + ' MB.', 'danger');
            }
        });
    });

    /* ---------- 9. Tooltip Bootstrap ---------- */
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        bootstrap.Tooltip.getOrCreateInstance(el);
    });

    /* ---------- 10. Tutup menu samping (HP) setelah memilih menu ---------- */
    var sidebar = document.getElementById('appSidebar');
    if (sidebar) {
        sidebar.querySelectorAll('.sidebar-link').forEach(function (link) {
            link.addEventListener('click', function () {
                var oc = bootstrap.Offcanvas.getInstance(sidebar);
                if (oc) { oc.hide(); }
            });
        });
    }
})();
