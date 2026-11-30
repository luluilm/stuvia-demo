# STUVIA — Study. Visualize. Improve. Achieve.

Planner belajar untuk mahasiswa: tugas & deadline, kalender, Focus Mode (Pomodoro),
Knowledge Hub, statistik, dan analisis beban tugas.

**Teknologi:** PHP 8 (native, tanpa framework) · MySQL/MariaDB (mysqli + prepared statement) ·
Bootstrap 5.3 (CSS **dan** JavaScript) · Bootstrap Icons · Chart.js

Dibuat oleh Deandra Azzahra Fadani, Faradina Bunga Ramadhany & Wikky Fawwaz Al Maki.

---

## Yang baru di versi Bootstrap (v2)

| Masukan / kekurangan | Solusi |
|---|---|
| Password register belum ada syarat | Wajib 8+ karakter, huruf besar, huruf kecil, angka, simbol + konfirmasi password, checklist & indikator kekuatan langsung saat mengetik (dicek di browser **dan** server) |
| Navigasi kurang nyaman di HP | Sidebar Bootstrap **Offcanvas**: tetap di kiri di laptop, jadi menu geser (☰) di HP |
| Deadline hanya tanggal | Deadline pakai **tanggal + jam** (`datetime-local`), label "Terlambat 2 jam / Hari ini / 5 jam lagi" |
| Belum ada persistent login | Centang **"Ingat saya"** → tetap login walau browser ditutup, otomatis berakhir setelah 24 jam (bisa diatur) |
| Layar penuh Focus Mode tidak responsif | Hanya timer yang dibuat layar penuh, ukuran mengikuti layar, ada mode cadangan untuk iPhone, layar tidak mati selama fokus |
| Tidak ada batas percobaan login | Dikunci 15 menit setelah 5x salah password |
| Tidak bisa ganti password | Profil: ganti password, logout semua perangkat, hapus akun |
| Sidebar disalin di 10 file | Satu file `includes/layout/sidebar.php` |
| `confirm()` bawaan browser | Modal konfirmasi Bootstrap |
| Daftar panjang tanpa batas | Pagination, pencarian, filter |
| — | Dark mode, notifikasi Toast, kalender responsif, grafik 7/30 hari, streak belajar, saran beban harian |

---

## Struktur folder

```
stuvia-bootstrap/
├── index.php                 Dashboard
├── pages/                    Halaman lain (planner, calendar, focus, ...)
├── includes/
│   ├── init.php              Dipanggil paling atas di setiap halaman
│   ├── config.example.php    Contoh konfigurasi → salin jadi config.php
│   ├── config.php            Konfigurasi asli (TIDAK ikut ke GitHub)
│   ├── config.local.php      Konfigurasi XAMPP (hanya aktif di localhost)
│   ├── helpers.php           Fungsi bantu (format tanggal, flash, pagination, ...)
│   ├── db.php                Koneksi & fungsi query database
│   ├── auth.php              Session, login, "Ingat saya", anti brute force
│   ├── csrf.php              Perlindungan CSRF
│   ├── tasks.php             Validasi & tampilan tugas
│   ├── schedules.php         Validasi & tampilan jadwal
│   └── layout/               header, sidebar, footer
├── assets/css/style.css      Tema warna STUVIA untuk Bootstrap
├── assets/js/app.js          JS umum (tema, toast, modal, checklist password)
├── assets/js/focus.js        Timer & layar penuh Focus Mode
├── uploads/materials/        File materi (diblokir dari akses langsung)
└── database/
    ├── schema.sql            Struktur database lengkap (instalasi baru)
    └── migrate_v2.sql        Upgrade database lama tanpa menghapus data
```

---

## Menjalankan di komputer (XAMPP)

1. Salin folder `stuvia-bootstrap` ke `C:\xampp\htdocs\stuvia`.
2. Nyalakan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin` → buat database `stuvia` → tab **Import** → pilih `database/schema.sql`.
4. Cek `includes/config.local.php` (default XAMPP: user `root`, tanpa password, port 3306).
5. Buka `http://localhost/stuvia`.

---

## Upload ke InfinityFree (hosting yang sekarang)

1. **Backup dulu**: phpMyAdmin InfinityFree → database → **Export** → Go.
2. Tab **SQL** → tempel isi `database/migrate_v2.sql` → Go.
   (Deadline lama otomatis diberi jam 23:59, data tidak hilang.)
3. Pastikan `includes/config.php` berisi data database InfinityFree.
4. Upload semua file ke folder `htdocs/` lewat **File Manager** atau FTP (FileZilla).
   File materi lama di `uploads/materials/` jangan dihapus.

> ⚠️ Password database lama sempat ikut di file zip. Sebaiknya ganti password database
> di panel InfinityFree, lalu perbarui `includes/config.php`.

---

## Tentang GitHub

**GitHub Pages tidak bisa menjalankan PHP & MySQL** (hanya untuk website statis HTML/CSS/JS).
Jadi pembagiannya:

- **GitHub** = tempat menyimpan kode (portofolio, kerja kelompok, riwayat perubahan).
- **InfinityFree** = tempat website berjalan (PHP + MySQL).

Supaya aman:
- `includes/config.php` sudah masuk `.gitignore` → password database tidak ikut ter-upload.
- Kalau repository-nya **publik**, jangan pernah commit file berisi password.

### Deploy otomatis (opsional)

File `.github/workflows/deploy.yml` meng-upload kode ke InfinityFree setiap `git push` ke `main`.
Isi 3 secret di **GitHub → Settings → Secrets and variables → Actions**:

| Secret | Contoh |
|---|---|
| `FTP_SERVER` | `ftpupload.net` |
| `FTP_USERNAME` | `if0_xxxxxxxx` |
| `FTP_PASSWORD` | password akun hosting |

`config.php` tetap di-upload manual sekali saja (tidak ada di GitHub).

---

## Pengaturan

Di `includes/config.php`:

```php
'auth' => [
    'remember_hours'     => 24,  // lama "Ingat saya" (jam). 168 = 7 hari
    'login_max_attempts' => 5,   // salah password sebelum dikunci
    'login_lock_minutes' => 15,  // lama penguncian
],
'upload' => ['max_mb' => 5],
```

Mode `debug => true` menampilkan detail error dan opsi Focus 1 menit (untuk uji coba).
**Matikan di hosting.**

---

## Catatan keamanan

- Semua query memakai prepared statement (aman dari SQL injection).
- Semua output di-escape dengan `e()` (aman dari XSS).
- Semua form POST memakai token CSRF.
- Password di-hash (`password_hash`), token "Ingat saya" disimpan dalam bentuk hash SHA-256.
- File upload dicek dari isinya (MIME), diberi nama acak, dan hanya bisa diunduh pemiliknya.
- Login dibatasi (anti brute force); ganti password otomatis me-logout perangkat lain.
