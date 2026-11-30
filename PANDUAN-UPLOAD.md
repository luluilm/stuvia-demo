# Panduan Upload STUVIA v2 ke InfinityFree (Manual)

Panduan ini untuk mengganti website lama di **https://stuvia-study.free.nf** dengan versi baru,
**tanpa kehilangan data** (akun, tugas, jadwal, materi).

Total waktu: ± 20–30 menit.

---

## Yang perlu disiapkan

- [ ] Login ke **Client Area InfinityFree** (situs infinityfree.com → *Login*)
- [ ] File **`stuvia-upload.zip`** (isi website yang siap di-upload, sudah termasuk `config.php`)
      — atau folder `stuvia-bootstrap` dari GitHub + file `includes/config.php`
- [ ] File **`database/migrate_v2.sql`** (ada di repo GitHub, folder `database`)
- [ ] Aplikasi **FileZilla** (gratis: https://filezilla-project.org → *Download FileZilla Client*)
      — opsional, tapi paling lancar untuk upload banyak file

> ⚠️ `stuvia-upload.zip` dan `config.php` berisi password database.
> **Jangan** dikirim ke grup / di-upload ke GitHub.

---

## Langkah 1 — Backup (wajib!)

Kalau ada yang salah, backup ini yang menyelamatkan data.

### 1a. Backup database

1. Client Area → pilih akun hosting → **MySQL Databases**.
2. Di database `if0_43539532_STUVIA` klik **phpMyAdmin**.
3. Klik nama database di kiri → tab **Export** → biarkan *Quick* & *SQL* → **Go**.
4. Simpan file `.sql` yang ter-download di tempat aman.

### 1b. Backup file lama

Cara paling mudah: buka **FileZilla** (lihat Langkah 3a untuk cara connect),
lalu klik kanan folder **`htdocs`** di panel kanan → **Download**.
Folder lama akan tersimpan di komputermu.

---

## Langkah 2 — Upgrade database

Versi baru butuh beberapa kolom & tabel tambahan (jam deadline, "Ingat saya", dll.).

1. Buka **phpMyAdmin** lagi (seperti langkah 1a) → klik nama database di kiri.
2. Klik tab **SQL**.
3. Buka file `database/migrate_v2.sql` dengan Notepad → **Ctrl+A** → **Ctrl+C**.
4. Tempel (**Ctrl+V**) di kotak SQL → klik **Go** (kanan bawah).
5. Berhasil kalau muncul beberapa kotak hijau ✅ dan tidak ada kotak merah.

**Cek hasilnya:** klik tabel `tasks` → tab **Structure** → kolom `deadline` bertipe `datetime`.

| Kalau muncul error… | Artinya |
|---|---|
| `#1060 - Duplicate column name 'jam'` | Migrasi sudah pernah dijalankan. Aman, lanjut ke langkah 3. |
| `#1061 - Duplicate key name` | Sama, sudah pernah dijalankan. Aman. |
| `#1146 - Table '...schedules' doesn't exist` | Database-nya salah pilih. Klik nama database yang benar di kiri dulu. |

> Jalankan **sekali saja**. Deadline lama otomatis diberi jam **23:59**.

---

## Langkah 3 — Upload file website

Pilih **salah satu** cara: 3A (FileZilla, disarankan) atau 3B (File Manager di browser).

### 3A. Pakai FileZilla (disarankan)

**Ambil data FTP:**
Client Area → akun hosting → **FTP Details**. Catat:

| Kolom FileZilla | Isi |
|---|---|
| Host | `ftpupload.net` |
| Username | `if0_…` (username hosting) |
| Password | **password akun hosting** (bukan password database). Klik *Show* di FTP Details |
| Port | `21` |

**Upload:**
1. Ekstrak `stuvia-upload.zip` di komputer (klik kanan → *Extract All*).
2. Buka FileZilla → isi Host, Username, Password, Port di bar atas → **Quickconnect**.
3. Panel **kanan** (server): klik dua kali folder **`htdocs`**.
4. Panel **kiri** (komputer): buka folder hasil ekstrak sampai terlihat
   `index.php`, `assets`, `includes`, `pages`, `uploads`, `.htaccess`.
5. Pilih **semua** isi folder itu di panel kiri (**Ctrl+A**) → seret ke panel kanan (`htdocs`).
6. Kalau muncul jendela *"Target file already exists"* → pilih **Overwrite** →
   centang **Always use this action** → **OK**.
7. Tunggu sampai antrean di bawah kosong (tab *Failed transfers* harus 0).

> File `.htaccess` diawali titik, jadi kadang tersembunyi. Di FileZilla:
> menu **Server → Force showing hidden files** agar terlihat dan ikut ter-upload.

### 3B. Pakai File Manager (tanpa aplikasi)

1. Client Area → akun hosting → **File Manager** → masuk folder **`htdocs`**.
2. Upload sesuai struktur di bawah. Kalau File Manager punya fitur **Extract**,
   kamu bisa upload `stuvia-upload.zip` ke `htdocs` lalu klik kanan → **Extract**,
   lalu hapus file zip-nya. Kalau tidak ada fitur itu, upload per folder
   (buat foldernya dulu kalau belum ada), atau pakai FileZilla saja.

**Struktur akhir di `htdocs` harus seperti ini:**

```
htdocs/
├── .htaccess
├── index.php
├── assets/
│   ├── logo-stuvia.png
│   ├── css/style.css
│   └── js/app.js, focus.js
├── includes/
│   ├── .htaccess
│   ├── config.php          ← WAJIB ada (berisi data database)
│   ├── init.php, helpers.php, db.php, auth.php, csrf.php
│   ├── tasks.php, schedules.php
│   └── layout/header.php, sidebar.php, footer.php
├── pages/
│   └── login.php, register.php, planner.php, ... (13 file)
└── uploads/
    ├── .htaccess
    └── materials/
        ├── .htaccess
        └── (file materi lama — JANGAN DIHAPUS)
```

Yang **tidak perlu** di-upload: folder `database/`, `.git/`, `README.md`, `PANDUAN-UPLOAD.md`,
`includes/config.local.php`.

File lama seperti `includes/session.php` boleh dibiarkan (tidak dipakai lagi, dan folder
`includes` sudah diblokir dari akses luar).

---

## Langkah 4 — Cek website

Buka **https://stuvia-study.free.nf** lalu tekan **Ctrl+F5** (supaya tampilan lama di cache hilang).

- [ ] Halaman login tampil **dua kolom** dengan logo & pilihan **"Ingat saya selama 24 jam"**
- [ ] Bisa login dengan akun lama (semua user perlu login ulang sekali — itu normal)
- [ ] Dashboard tampil, tugas lama masih ada, deadline lama jam **23:59**
- [ ] Tambah tugas baru dengan tanggal + jam → muncul di Planner & Calendar
- [ ] Knowledge Hub: file materi lama masih bisa dibuka / diunduh
- [ ] Buka di HP: menu ☰ di kiri atas bisa dibuka
- [ ] Focus Mode → mulai sesi → **Layar Penuh** memenuhi layar
- [ ] Coba buka https://stuvia-study.free.nf/includes/config.php → harus **403 Forbidden** (artinya aman)

---

## Kalau ada masalah

| Masalah | Penyebab & solusi |
|---|---|
| Halaman putih / **500 Internal Server Error** | Buka `includes/config.php` di File Manager → ubah `'debug' => false` jadi `true` → refresh untuk melihat pesan error → **kembalikan ke `false`** setelah selesai. |
| **"Database Tidak Tersedia"** | Isi `includes/config.php` salah. Cocokkan host, user, password, dan nama database dengan menu **MySQL Databases** di Client Area. |
| Error **Unknown column 'jam'** / **'session_version'** / tabel **remember_tokens** tidak ada | Langkah 2 (migrasi) belum dijalankan atau gagal. Ulangi langkah 2. |
| `Failed opening required '.../config.php'` | `includes/config.php` belum ter-upload. |
| Tampilan masih versi lama / berantakan | Tekan **Ctrl+F5**, atau buka di mode Incognito. Pastikan `assets/css/style.css` ter-overwrite. |
| Upload materi gagal "ukuran terlalu besar" | Batas file 5 MB (bisa diubah di `config.php` → `upload.max_mb`, tapi InfinityFree punya batas sendiri ± 10 MB). |
| Ikon tidak muncul | Koneksi ke CDN (jsdelivr) terblokir sementara. Coba refresh / jaringan lain. |
| Login "Terlalu banyak percobaan" | Salah password 5x → tunggu 15 menit. |

**Kembali ke versi lama (darurat):**
1. Upload lagi folder backup dari langkah 1b ke `htdocs` (overwrite).
2. Di phpMyAdmin: centang semua tabel → *With selected* → **Drop** → konfirmasi.
   Lalu tab **Import** → pilih file `.sql` backup dari langkah 1a → **Go**.
   (Versi lama tidak cocok dengan kolom deadline yang sudah berisi jam.)
   Catatan: data yang dibuat setelah backup akan hilang.

---

## Update berikutnya

Setiap kali ada perubahan kode:

1. Simpan ke GitHub (`git add -A` → `git commit -m "..."` → `git push`).
2. Upload **hanya file yang berubah** ke `htdocs` lewat FileZilla (overwrite).
   Kalau ragu, upload ulang folder `assets`, `includes` (kecuali `config.php` kalau tidak
   berubah), `pages`, dan `index.php`.
3. Kalau ada file `.sql` baru di folder `database`, jalankan di phpMyAdmin seperti langkah 2.
