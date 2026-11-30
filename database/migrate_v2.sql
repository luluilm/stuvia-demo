-- =============================================================
-- STUVIA - Migrasi database LAMA → versi Bootstrap (v2)
-- -------------------------------------------------------------
-- Untuk database yang SUDAH BERISI DATA (mis. di InfinityFree).
-- Data lama TIDAK dihapus.
--
-- LANGKAH:
-- 1. phpMyAdmin → pilih database → tab "Export" → Go
--    (simpan backup dulu, untuk jaga-jaga!)
-- 2. Tab "SQL" → tempel seluruh isi file ini → Go
--    (atau tab "Import" → pilih file ini → Go)
-- 3. Jalankan SEKALI saja. Tabel baru dibuat lebih dulu (aman diulang).
--    Kalau muncul error "Duplicate column"
--    berarti langkah itu sudah pernah dijalankan → aman diabaikan.
-- =============================================================

SET time_zone = '+07:00';

-- 1) Token "Ingat saya" (persistent login)
CREATE TABLE IF NOT EXISTS remember_tokens (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    selector   CHAR(24) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_remember_selector (selector),
    KEY idx_remember_user (user_id),
    KEY idx_remember_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Catatan login gagal (anti brute force)
CREATE TABLE IF NOT EXISTS login_attempts (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email        VARCHAR(100) NOT NULL,
    ip           VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_attempts_email (email, attempted_at),
    KEY idx_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Deadline tugas sekarang punya JAM (DATE → DATETIME)
ALTER TABLE tasks MODIFY deadline DATETIME NULL;

-- Deadline lama (tanpa jam) dianggap berakhir pukul 23:59 di hari itu
UPDATE tasks
SET deadline = DATE_ADD(deadline, INTERVAL '23:59' HOUR_MINUTE)
WHERE deadline IS NOT NULL AND TIME(deadline) = '00:00:00';

-- 4) Jadwal kalender bisa punya jam
ALTER TABLE schedules ADD COLUMN jam TIME NULL AFTER tanggal;

-- 5) Versi sesi user (untuk "logout dari semua perangkat" & ganti password)
ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 0;

-- 6) Index agar pencarian deadline lebih cepat (abaikan kalau error "Duplicate key name")
ALTER TABLE tasks ADD INDEX idx_tasks_user_status_deadline (user_id, status, deadline);
