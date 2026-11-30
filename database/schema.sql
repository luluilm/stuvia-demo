-- =============================================================
-- STUVIA - Struktur database LENGKAP (untuk instalasi baru)
-- -------------------------------------------------------------
-- Pakai file ini kalau membuat database dari NOL
-- (mis. di XAMPP atau akun hosting baru).
-- Kalau database lama sudah berisi data, pakai migrate_v2.sql.
--
-- Cara: phpMyAdmin → pilih database → tab "Import" → pilih file ini → Go
-- =============================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ---------- Pengguna ----------
CREATE TABLE IF NOT EXISTS users (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama            VARCHAR(100) NOT NULL,
    email           VARCHAR(100) NOT NULL,
    password        VARCHAR(255) NOT NULL,
    session_version INT UNSIGNED NOT NULL DEFAULT 0,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Tugas (Planner) ----------
CREATE TABLE IF NOT EXISTS tasks (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        INT UNSIGNED NOT NULL,
    nama_tugas     VARCHAR(150) NOT NULL,
    deskripsi      TEXT NULL,
    deadline       DATETIME NULL,
    prioritas      ENUM('High','Medium','Low') NOT NULL DEFAULT 'Medium',
    estimasi_menit INT UNSIGNED NOT NULL DEFAULT 0,
    status         ENUM('Pending','In Progress','Completed') NOT NULL DEFAULT 'Pending',
    progress       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_tasks_user_status_deadline (user_id, status, deadline),
    CONSTRAINT fk_tasks_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Jadwal (Calendar) ----------
CREATE TABLE IF NOT EXISTS schedules (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    judul      VARCHAR(150) NOT NULL,
    tanggal    DATE NOT NULL,
    jam        TIME NULL,
    catatan    TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_schedules_user_tanggal (user_id, tanggal),
    CONSTRAINT fk_schedules_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Sesi fokus ----------
CREATE TABLE IF NOT EXISTS focus_sessions (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          INT UNSIGNED NOT NULL,
    task_id          INT UNSIGNED NULL,
    duration_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    started_at       DATETIME NOT NULL,
    ended_at         DATETIME NULL,
    status           ENUM('Completed','Interrupted') NOT NULL DEFAULT 'Completed',
    PRIMARY KEY (id),
    KEY idx_focus_user_started (user_id, started_at),
    KEY idx_focus_task (task_id),
    CONSTRAINT fk_focus_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_focus_task FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Materi (Knowledge Hub) ----------
CREATE TABLE IF NOT EXISTS materials (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NOT NULL,
    subject_id   INT UNSIGNED NULL,
    judul        VARCHAR(150) NOT NULL,
    deskripsi    VARCHAR(255) NULL,
    jenis_materi ENUM('teks','pdf','gambar') NOT NULL,
    isi_materi   MEDIUMTEXT NULL,
    nama_file    VARCHAR(255) NULL,
    path_file    VARCHAR(255) NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_materials_user (user_id, created_at),
    CONSTRAINT fk_materials_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Token "Ingat saya" (persistent login) ----------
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

-- ---------- Catatan login gagal (anti brute force) ----------
CREATE TABLE IF NOT EXISTS login_attempts (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email        VARCHAR(100) NOT NULL,
    ip           VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_attempts_email (email, attempted_at),
    KEY idx_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
