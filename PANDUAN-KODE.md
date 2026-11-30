# Panduan Memahami Kode STUVIA v2

Panduan ini untuk tim, supaya bisa **menjelaskan isi kode** saat presentasi atau tanya jawab dengan dosen.
Bacanya berurutan: dari gambaran besar, lalu ke detail.

> Kalau ditanya, jawab jujur: versi v2 dibuat **dengan bantuan AI**, lalu tim mempelajari dan
> mengujinya. Versi awal (v1) adalah buatan tim sendiri.

**Daftar isi**
1. [Gambaran besar](#1-gambaran-besar)
2. [Alur satu halaman (dari klik sampai tampil)](#2-alur-satu-halaman)
3. [File inti di folder `includes/`](#3-file-inti-di-folder-includes)
4. [Lima masukan dan cara kerjanya](#4-lima-masukan-dan-cara-kerjanya)
5. [Bootstrap: komponen yang dipakai](#5-bootstrap-komponen-yang-dipakai)
6. [Keamanan](#6-keamanan)
7. [Database](#7-database)
8. [Fitur tambahan (ringkas)](#8-fitur-tambahan-ringkas)
9. [Perbandingan v1 vs v2](#9-perbandingan-v1-vs-v2)
10. [Latihan pertanyaan dosen](#10-latihan-pertanyaan-dosen)
11. [Usulan pembagian presentasi](#11-usulan-pembagian-presentasi)

---

## 1. Gambaran besar

| Lapisan | Teknologi | Tugasnya |
|---|---|---|
| Tampilan | HTML + **Bootstrap 5.3** (CSS & JS) + `assets/css/style.css` | Layout, warna, komponen (modal, offcanvas, toast) |
| Interaksi di browser | JavaScript biasa (`assets/js/app.js`, `focus.js`) | Checklist password, timer, layar penuh, tema gelap |
| Logika di server | **PHP 8** (native, tanpa framework) | Login, simpan tugas, validasi, hitung statistik |
| Penyimpanan | **MySQL** (lewat `mysqli` + prepared statement) | Tabel `users`, `tasks`, `schedules`, dll. |
| Hosting | InfinityFree (Apache + PHP + MySQL) | Menjalankan website |

**Struktur folder:**

```
index.php              ← Dashboard
pages/                 ← Satu file = satu halaman (planner.php, calendar.php, ...)
includes/              ← Kode yang dipakai bersama (tidak bisa dibuka dari browser)
  init.php             ← "Pintu masuk": dipanggil paling atas di SETIAP halaman
  config.php           ← Data koneksi database & pengaturan
  db.php               ← Fungsi query database
  auth.php             ← Login, session, "Ingat saya"
  csrf.php             ← Perlindungan form
  helpers.php          ← Fungsi kecil: format tanggal, pesan, validasi password
  tasks.php            ← Fungsi khusus tugas
  schedules.php        ← Fungsi khusus jadwal
  layout/              ← header.php, sidebar.php, footer.php (dipakai semua halaman)
assets/                ← CSS, JavaScript, logo
uploads/materials/     ← File PDF/gambar yang di-upload user
database/              ← schema.sql (struktur tabel)
```

**Ide utamanya:** di v1, kode yang sama (sidebar, cek login, koneksi database) ditulis ulang di setiap
file. Di v2, kode itu dipindah ke `includes/` dan cukup dipanggil. Prinsip ini disebut
**DRY: Don't Repeat Yourself**.

---

## 2. Alur satu halaman

Contoh: user membuka **Planner** lalu menambah tugas.

```
Browser                        Server (pages/planner.php)
  │  GET /pages/planner.php       │
  ├──────────────────────────────►│ 1. require init.php  → session, config, database, CSRF
  │                               │ 2. require_login()   → belum login? lempar ke login.php
  │                               │ 3. ambil daftar tugas dari database (SELECT)
  │                               │ 4. require layout/header.php  (head + sidebar)
  │                               │ 5. tampilkan HTML daftar tugas
  │◄──────────────────────────────┤ 6. require layout/footer.php  (toast + script)
  │
  │  user isi modal "Tambah Tugas", klik Simpan
  │  POST /pages/planner.php (aksi=tambah, csrf_token=...)
  ├──────────────────────────────►│ 1. init.php → csrf_verify() cek token
  │                               │ 2. validate_task_input() cek isian
  │                               │ 3. INSERT INTO tasks ...
  │                               │ 4. flash('success', '...')   ← simpan pesan di session
  │◄──────────────────────────────┤ 5. redirect ke planner.php   ← "Post/Redirect/Get"
  │  GET /pages/planner.php       │
  ├──────────────────────────────►│ tampilkan lagi + pesan sukses (toast) dari session
```

**Kenapa harus redirect setelah POST?** Supaya kalau user menekan **F5 (refresh)**, browser tidak
mengirim ulang form dan tugas tidak tersimpan dua kali. Pola ini namanya **Post/Redirect/Get (PRG)**.
Pesan suksesnya dititipkan di `$_SESSION` lewat fungsi `flash()` agar tetap muncul setelah redirect.

---

## 3. File inti di folder `includes/`

### `init.php` — pintu masuk
Isinya berurutan:
1. Baca `config.php`. Kalau dibuka dari `localhost`, nilai di `config.local.php` (XAMPP) menimpanya.
2. Atur zona waktu `Asia/Jakarta`.
3. Muat file fungsi (`helpers`, `db`, `csrf`, `auth`).
4. Mulai session dan pulihkan login "Ingat saya" → `start_secure_session()`, `auth_boot()`.
5. Untuk semua request POST, cek token CSRF → `csrf_verify()`.

Setiap halaman cukup menulis satu baris: `require_once __DIR__ . '/../includes/init.php';`

### `db.php` — fungsi database
Tetap memakai **prepared statement** seperti di v1, hanya dibungkus jadi fungsi supaya lebih pendek.

**v1 (5 baris):**
```php
$stmt = $conn->prepare("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status <> 'Completed'");
$stmt->bind_param('i', $userId);
$stmt->execute();
$stmt->bind_result($tugasAktif);
$stmt->fetch();
```
**v2 (1 baris, hasilnya sama):**
```php
$tugasAktif = db_value("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status <> 'Completed'", [$userId]);
```

| Fungsi | Mengembalikan | Dipakai untuk |
|---|---|---|
| `db_all($sql, $params)` | semua baris (array) | daftar tugas, daftar materi |
| `db_one($sql, $params)` | satu baris / `null` | data user, satu tugas |
| `db_value($sql, $params)` | satu nilai | `COUNT(*)`, `SUM(...)` |
| `db_exec($sql, $params)` | jumlah baris berubah | `INSERT`, `UPDATE`, `DELETE` |

Di dalam [`db_run()`](includes/db.php#L50), tipe `bind_param` (`i` untuk angka, `s` untuk teks)
ditentukan otomatis dari tipe data PHP-nya.

### `helpers.php` — fungsi kecil yang sering dipakai
| Fungsi | Gunanya |
|---|---|
| `e($teks)` | Singkatan `htmlspecialchars()`, mencegah XSS. **Semua** output dari user lewat sini |
| `base_url('pages/x.php')` | Membuat alamat yang benar, baik di root domain maupun subfolder XAMPP |
| `redirect($path)` | Pindah halaman lalu `exit` |
| `flash($tipe, $pesan)` | Menitipkan pesan untuk halaman berikutnya (jadi toast) |
| `old('nama')` + `back_with_error()` | Isian form tidak hilang kalau validasi gagal |
| `tgl_indo()`, `tgl_jam_indo()` | Format tanggal Indonesia: "Sen, 30 Nov 2026 · 23:59" |
| `deadline_info()` | Menentukan label deadline: terlambat / hari ini / sebentar lagi |
| `password_rules()`, `password_error()` | Aturan password (lihat bagian 4) |
| `paginate()`, `render_pagination()` | Membagi daftar panjang per halaman |

### `layout/header.php`, `sidebar.php`, `footer.php`
- **header**: `<head>`, CSS Bootstrap, font, ikon, script tema gelap, bar atas HP.
- **sidebar**: menu diambil dari array `$menuGroups`. Untuk menambah menu cukup tambah satu baris.
- **footer**: nama pembuat, wadah notifikasi (toast), modal konfirmasi hapus, dan script.

Di setiap halaman, cukup atur `$pageTitle` dan `$activeMenu`, lalu `require` header dan footer.

---

## 4. Lima masukan dan cara kerjanya

### 4.1 Syarat password saat registrasi
**File:** [`helpers.php` → `password_rules()`](includes/helpers.php#L388), [`pages/register.php`](pages/register.php), [`assets/js/app.js`](assets/js/app.js) bagian 6.

Dicek **dua kali**:
1. **Di browser (JavaScript):** checklist berubah hijau saat user mengetik, plus bar kekuatan. Ini untuk kenyamanan saja, karena JS bisa dimatikan user.
2. **Di server (PHP):** inilah yang menentukan. Kalau tidak lolos, akun tidak dibuat.

Aturannya memakai `preg_match` (regular expression):
```php
'length' => strlen($password) >= 8,              // minimal 8 karakter
'upper'  => preg_match('/[A-Z]/', $password),     // ada huruf besar
'lower'  => preg_match('/[a-z]/', $password),     // ada huruf kecil
'number' => preg_match('/[0-9]/', $password),     // ada angka
'symbol' => preg_match('/[^A-Za-z0-9]/', $password), // ada karakter selain huruf & angka
```
`^` di dalam `[ ]` artinya "**bukan**". Jadi `[^A-Za-z0-9]` = karakter yang bukan huruf dan bukan angka, alias simbol.

Ada juga **konfirmasi password** (`$password !== $konfirmasi`) dan larangan memakai nama email di dalam password.

### 4.2 Navigasi samping (Offcanvas) untuk HP
**File:** [`includes/layout/sidebar.php`](includes/layout/sidebar.php), [`header.php`](includes/layout/header.php).

Memakai komponen **Offcanvas** milik Bootstrap dengan class `offcanvas-lg`:
- Layar **≥ 992px (laptop)**: sidebar tampil biasa di kiri (CSS `position: fixed`).
- Layar **< 992px (HP/tablet)**: sidebar tersembunyi, muncul dari kiri saat tombol ☰ diklik.

Tombol ☰ cukup diberi atribut, **tanpa menulis JavaScript sendiri**:
```html
<button data-bs-toggle="offcanvas" data-bs-target="#appSidebar">☰</button>
```
Syaratnya: `bootstrap.bundle.min.js` dimuat (ada di `footer.php`). Di v1 file JS Bootstrap belum dimuat,
jadi komponen seperti ini tidak bisa jalan.

### 4.3 Deadline dengan tanggal + jam
**File:** [`includes/tasks.php` → `parse_deadline()`](includes/tasks.php#L14), [`helpers.php` → `deadline_info()`](includes/helpers.php#L282).

1. Input form diganti dari `type="date"` menjadi **`type="datetime-local"`**.
   Browser mengirim format `2026-12-01T23:59`.
2. `parse_deadline()` mengubahnya jadi format MySQL `2026-12-01 23:59:00`.
3. Kolom database `tasks.deadline` diubah dari `DATE` menjadi **`DATETIME`**.
4. `deadline_info()` menghitung selisih dengan waktu sekarang (`strtotime($deadline) - time()`), lalu memberi label:

| Kondisi | Label | Warna |
|---|---|---|
| selisih < 0 | "Terlambat 2 jam" | merah |
| tanggalnya hari ini | "Hari ini · 5 jam lagi" | merah |
| ≤ 2 hari | "1 hari lagi" | kuning |
| lebih jauh | "6 hari lagi" | coklat |

### 4.4 Persistent login ("Ingat saya", berlaku 24 jam)
**File:** [`includes/auth.php`](includes/auth.php), tabel `remember_tokens`.

**Masalah di v1:** session PHP hilang saat browser ditutup (`lifetime => 0`).

**Solusinya** memakai cookie tambahan yang berlaku 24 jam:

```
LOGIN (centang "Ingat saya")                       remember_issue()
 1. Buat 2 kode acak: selector (penanda) + validator (rahasia)
 2. Simpan ke tabel remember_tokens: selector + HASH(validator) + kedaluwarsa (sekarang + 24 jam)
 3. Kirim cookie ke browser: stuvia_remember = selector:validator  (berlaku 24 jam)

BROWSER DITUTUP → session hilang, tapi cookie masih ada

BUKA LAGI                                           remember_restore()
 1. Ambil selector dari cookie → cari barisnya di database
 2. Sudah lewat 24 jam?           → hapus, suruh login lagi
 3. HASH(validator) cocok?        → login otomatis ✅
    tidak cocok (cookie dipalsu)  → hapus semua token user itu
```

**Kenapa yang disimpan hash, bukan validator aslinya?** Sama seperti password: kalau database bocor,
pencuri tidak bisa langsung memakai isinya untuk login.

Lama berlakunya diatur di `config.php` → `'remember_hours' => 24`. Saat logout atau ganti password,
tokennya dihapus.

### 4.5 Layar penuh Focus Mode yang responsif
**File:** [`assets/js/focus.js`](assets/js/focus.js), CSS bagian 7 di `style.css`.

**Masalah di v1:** yang dibuat layar penuh adalah **seluruh halaman** (`document.documentElement`), jadi
sidebar ikut tampil dan timer tidak membesar. Di iPhone fiturnya tidak didukung sama sekali.

**Perbaikannya:**
1. Yang dibuat layar penuh hanya **kotak timer** (`#focusStage`).
2. CSS `:fullscreen` membesarkan lingkaran timer mengikuti ukuran layar memakai satuan `vmin`
   (persen dari sisi layar yang terpendek), jadi pas di laptop, HP tegak, maupun HP miring.
3. **Cadangan untuk iPhone:** kalau browser tidak mendukung Fullscreen API, ditambahkan class
   `.is-pseudo-fullscreen` yang membuat kotak timer `position: fixed` menutupi seluruh layar.
4. Timer dihitung dari **waktu selesai** (`Date.now()`), bukan dikurangi 1 tiap detik, jadi tetap
   akurat walaupun tab sempat di-minimize.
5. **Wake Lock API** membuat layar tidak mati selama fokus.
6. Waktu mulainya disimpan di **server** (`$_SESSION['focus_active']`), jadi timer tidak ter-reset
   kalau halaman di-refresh.

---

## 5. Bootstrap: komponen yang dipakai

| Komponen | Di mana | Cara pakainya |
|---|---|---|
| **Grid** (`row`, `col-6 col-xl-3`) | Semua halaman | Kartu statistik 2 kolom di HP, 4 kolom di laptop |
| **Offcanvas** | Sidebar | `offcanvas-lg` + `data-bs-toggle="offcanvas"` |
| **Modal** | Tambah tugas/jadwal/materi, konfirmasi hapus | `data-bs-toggle="modal" data-bs-target="#id"` |
| **Toast** | Pesan sukses/gagal | Dibuat dari `flash()`, ditampilkan oleh `app.js` |
| **Dropdown** | Menu ⋮ di tiap tugas/jadwal | `data-bs-toggle="dropdown"` |
| **Form validation** | Semua form | class `needs-validation`, `invalid-feedback` |
| **Nav pills** | Tab Aktif/Selesai/Semua | `nav nav-pills` |
| **Pagination** | Planner, Knowledge Hub, Statistik | `render_pagination()` |
| **Progress** | Progress tugas, kekuatan password | `progress` + `progress-bar` |
| **Badge** | Prioritas, status, label deadline | `badge text-bg-danger` |
| **Color mode** | Mode gelap | atribut `data-bs-theme="dark"` di `<html>` |

**Warna STUVIA:** `style.css` tidak membuat komponen dari nol. File itu hanya **mengganti variabel
warna** Bootstrap, misalnya `--bs-primary`, `--bs-body-bg`, dan `--bs-btn-bg`, menjadi coklat/krem STUVIA.
Itulah kenapa ukuran `style.css` relatif kecil untuk tampilan sebanyak ini.

---

## 6. Keamanan

| Ancaman | Penjelasan singkat | Pencegahan di STUVIA |
|---|---|---|
| **SQL Injection** | Penyerang memasukkan kode SQL lewat form | Prepared statement (`?` + `bind_param`) di semua query |
| **XSS** | Penyerang memasukkan `<script>` lewat isian | Semua output lewat `e()` / `htmlspecialchars` |
| **CSRF** | Situs lain diam-diam mengirim form atas nama user | Token acak di setiap form, dicek `csrf_verify()` |
| **Password bocor** | Database dicuri | `password_hash()` (bcrypt), tidak pernah disimpan asli |
| **Brute force** | Menebak password berkali-kali | Dikunci 15 menit setelah 5× salah (tabel `login_attempts`) |
| **Session fixation** | Penyerang memaksakan ID session | `session_regenerate_id(true)` saat login |
| **Upload berbahaya** | Upload file `.php` yang menyamar | Cek isi file (MIME), nama file diacak, folder diblokir `.htaccess`, unduh lewat `download.php` |
| **Akses data orang lain** | Mengganti `?id=5` di URL | Setiap query memakai `WHERE ... AND user_id = ?` |
| **File konfigurasi dibuka** | `config.php` berisi password database | Folder `includes/` diblokir `.htaccess`, `config.php` tidak masuk GitHub |

---

## 7. Database

File: [`database/schema.sql`](database/schema.sql)

```
users ──┬── tasks ─────── focus_sessions (task_id boleh NULL = belajar mandiri)
        ├── schedules
        ├── materials
        └── remember_tokens
login_attempts (berdiri sendiri, dicatat per email & IP)
```

| Tabel | Isi penting |
|---|---|
| `users` | nama, email (unik), password (hash), `session_version` |
| `tasks` | nama_tugas, **deadline (DATETIME)**, prioritas, estimasi_menit, status, progress |
| `schedules` | judul, tanggal, **jam**, catatan |
| `focus_sessions` | durasi, waktu mulai/selesai, status (Completed / Interrupted) |
| `materials` | judul, jenis (teks/pdf/gambar), isi teks atau nama file |
| `remember_tokens` | selector, token_hash, expires_at |
| `login_attempts` | email, ip, waktu percobaan gagal |

**`session_version` untuk apa?** Setiap kali user ganti password atau klik "Logout dari semua
perangkat", angkanya naik 1. Di setiap halaman, `require_login()` membandingkan angka di session dengan
di database. Kalau beda, session itu dianggap kedaluwarsa dan user harus login ulang.

**Foreign key `ON DELETE CASCADE`:** kalau user dihapus, semua tugas, jadwal, dan materinya ikut
terhapus otomatis.

---

## 8. Fitur tambahan (ringkas)

- **Smart Recommendation** (Dashboard): `smart_recommendation()` mengurutkan tugas: terlambat →
  deadline ≤ 24 jam → ≤ 48 jam → prioritas tinggi. Yang paling atas yang disarankan.
- **Workload:** sisa pengerjaan = `estimasi × (100% − progress)`, dijumlah untuk 7 hari ke depan,
  lalu dikategorikan Ringan / Sedang / Berat.
- **Statistics:** grafik Chart.js 7/30 hari, persentase sesi tuntas, dan **streak** (hitung mundur
  dari hari ini selama setiap hari ada sesi fokus).
- **Calendar:** grid 7 kolom memakai CSS Grid. Di HP, isi tanggal berubah jadi titik warna.
- **Knowledge Hub:** pencarian `LIKE`, filter jenis, pagination, dan preview gambar/PDF.
- **Profil:** ganti password, logout semua perangkat, hapus akun.
- **Mode gelap:** pilihan disimpan di `localStorage` browser.

---

## 9. Perbandingan v1 vs v2

| Aspek | v1 (buatan tim) | v2 |
|---|---|---|
| Bootstrap | Hanya CSS | CSS + **JavaScript** (offcanvas, modal, toast, dropdown) |
| Sidebar | Disalin di 10 file | 1 file `layout/sidebar.php` |
| Fungsi escape | `aman()`, `amanEdit()`, `amanFocus()`, ... di tiap file | Satu `e()` di `helpers.php` |
| Query | `prepare` + `bind_param` manual | Sama, dibungkus `db_one()`, `db_all()`, dst. |
| Setelah submit form | Langsung tampil (refresh = kirim ulang) | Redirect + pesan flash (PRG) |
| Konfirmasi hapus | `confirm()` bawaan browser | Modal Bootstrap |
| Password | Minimal 8 karakter | 5 syarat + konfirmasi + checklist |
| Deadline | Tanggal | Tanggal + jam |
| Login | Hilang saat browser ditutup | "Ingat saya" 24 jam + batas percobaan login |
| Fokus layar penuh | Seluruh halaman, tidak jalan di iPhone | Hanya timer, responsif, ada cadangan untuk iPhone |
| Password database | Ditulis di `db.php` | Di `config.php`, tidak ikut ke GitHub |

---

## 10. Latihan pertanyaan dosen

<details><summary><b>Kenapa pakai PHP native, bukan Laravel?</b></summary>

Sesuai materi kuliah dan hosting gratis (InfinityFree) yang mendukung PHP + MySQL langsung tanpa
instalasi Composer. Struktur `includes/` meniru ide framework (kode bersama dipisah) tapi tetap sederhana.
</details>

<details><summary><b>Apa itu prepared statement dan kenapa penting?</b></summary>

Query dan data dikirim **terpisah**: query berisi `?`, lalu datanya diisi lewat `bind_param`. Data
user tidak pernah dianggap sebagai perintah SQL, jadi SQL injection tidak bisa terjadi.
</details>

<details><summary><b>Bagaimana cara kerja "Ingat saya"? Bukankah cookie bisa dicuri?</b></summary>

Lihat bagian 4.4. Cookie berisi kode acak (bukan password). Di database hanya disimpan hash-nya, dan
berlaku 24 jam. Cookie diberi flag `HttpOnly` (tidak bisa dibaca JavaScript) dan `Secure` (hanya
dikirim lewat HTTPS). Logout atau ganti password langsung membatalkannya.
</details>

<details><summary><b>Kenapa password dicek di JavaScript DAN di PHP?</b></summary>

JavaScript hanya untuk kenyamanan (langsung kelihatan salahnya) dan bisa dimatikan atau diakali.
Pengecekan yang benar-benar menentukan ada di PHP (server).
</details>

<details><summary><b>Apa itu CSRF token?</b></summary>

Kode acak yang disimpan di session dan diselipkan di setiap form (`<?= csrf_field() ?>`). Saat form
dikirim, server membandingkannya. Situs lain tidak tahu kode ini, jadi tidak bisa memalsukan form
atas nama user.
</details>

<details><summary><b>Bagaimana sidebar bisa berubah jadi menu geser di HP?</b></summary>

Class `offcanvas-lg` dari Bootstrap: di layar ≥ 992px tampil biasa, di bawahnya jadi offcanvas.
Tombol ☰ memakai `data-bs-toggle="offcanvas"`. Semuanya fitur bawaan Bootstrap JS.
</details>

<details><summary><b>Kenapa timer tidak ter-reset kalau halaman di-refresh?</b></summary>

Waktu mulai disimpan di server (`$_SESSION['focus_active']['started_timestamp']`). Setiap halaman
dibuka, sisa waktu dihitung ulang: `durasi − (sekarang − waktu mulai)`.
</details>

<details><summary><b>Bagaimana upload file dibuat aman?</b></summary>

(1) Tipe file dicek dari **isi** file memakai `finfo`, bukan dari nama. (2) Maksimal 5 MB. (3) Nama
file diacak (`random_bytes`). (4) Folder `uploads/` diblokir dari akses langsung. (5) File hanya bisa
diunduh lewat `download.php`, yang mengecek pemiliknya.
</details>

<details><summary><b>Apa itu Post/Redirect/Get?</b></summary>

Setelah form diproses (POST), server mengalihkan ke halaman biasa (GET). Kalau user me-refresh, yang
terulang hanya GET, jadi data tidak tersimpan dua kali.
</details>

<details><summary><b>Kenapa ada GitHub dan InfinityFree? Bedanya apa?</b></summary>

GitHub untuk menyimpan kode dan riwayat perubahan. GitHub Pages tidak bisa menjalankan PHP/MySQL,
jadi website-nya berjalan di InfinityFree. `config.php` (berisi password database) sengaja tidak
di-upload ke GitHub.
</details>

---

## 11. Usulan pembagian presentasi

| Anggota | Bagian | Bahan |
|---|---|---|
| 1 | Gambaran sistem, struktur folder, alur halaman, database | Bagian 1, 2, 7 |
| 2 | Login & keamanan: syarat password, "Ingat saya", CSRF, SQL injection | Bagian 4.1, 4.4, 6 |
| 3 | Tampilan & Bootstrap: offcanvas, modal, deadline + jam, Focus Mode | Bagian 4.2, 4.3, 4.5, 5 |

**Tips latihan:** buka file yang disebut di tiap bagian, cari fungsinya (**Ctrl+F**), lalu coba ubah
sedikit di XAMPP. Misalnya ganti `remember_hours` jadi `1`, atau tambah satu menu di `$menuGroups`.
Mengubah langsung adalah cara tercepat untuk paham.
