-- =====================================================================
--  QUIZ BATTLE - struktur database + data awal
--  Cocok untuk MariaDB 10.4 (bawaan XAMPP) dan MySQL 8.
--
--  Cara impor: phpMyAdmin > tab Import > pilih file ini > Go.
--  Database "quiz_battle" dibuat otomatis.
--  File ini aman diimpor ulang: tabel dan data yang sudah ada tidak dihapus.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

CREATE DATABASE IF NOT EXISTS `quiz_battle`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `quiz_battle`;

-- ---------------------------------------------------------------------
-- 1. users: akun admin dan guru
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`                 VARCHAR(100) NOT NULL,
  `username`             VARCHAR(50)  NOT NULL,
  `password_hash`        VARCHAR(255) NOT NULL COMMENT 'hasil password_hash(), bukan password asli',
  `role`                 ENUM('admin','guru') NOT NULL DEFAULT 'guru',
  `is_active`            TINYINT(1) NOT NULL DEFAULT 1,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `last_login_at`        DATETIME NULL,
  `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. instagram_targets: daftar postingan Instagram milik guru
--    (tidak ada kolom password: aplikasi tidak pernah memintanya)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `instagram_targets` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NOT NULL,
  `username`    VARCHAR(30)  NOT NULL COMMENT 'username Instagram target, tanpa @',
  `post_url`    VARCHAR(255) NOT NULL,
  `description` VARCHAR(500) NOT NULL DEFAULT '',
  `is_default`  TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'dipakai bila kuis tidak memilih target sendiri',
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ig_user_default` (`user_id`, `is_default`),
  CONSTRAINT `fk_ig_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. quizzes: kuis buatan guru beserta aturannya
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quizzes` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`             INT UNSIGNED NOT NULL,
  `title`               VARCHAR(150) NOT NULL,
  `subject`             VARCHAR(80)  NOT NULL DEFAULT '',
  `class_level`         VARCHAR(50)  NOT NULL DEFAULT '',
  `description`         VARCHAR(1000) NOT NULL DEFAULT '',
  `cover_image`         VARCHAR(255) NULL,
  `question_limit`      SMALLINT UNSIGNED NULL COMMENT 'jumlah soal per permainan; NULL = semua soal',
  `default_duration`    SMALLINT UNSIGNED NOT NULL DEFAULT 20 COMMENT 'detik',
  `default_points`      SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  `wrong_penalty`       SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'poin dikurangi saat salah; 0 = tidak ada',
  `speed_bonus_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `speed_bonus_max`     SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  `shuffle_questions`   TINYINT(1) NOT NULL DEFAULT 1,
  `shuffle_options`     TINYINT(1) NOT NULL DEFAULT 1,
  `win_title`           VARCHAR(100) NOT NULL DEFAULT 'PERTANDINGAN SELESAI!',
  `win_message`         VARCHAR(500) NOT NULL DEFAULT 'Selamat kepada para pemenang! Kalian telah menunjukkan kemampuan terbaik.',
  `win_champion_text`   VARCHAR(300) NOT NULL DEFAULT 'Juara pertama hari ini adalah [NAMA] dengan perolehan [SKOR] poin!',
  `instagram_target_id` INT UNSIGNED NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_quizzes_user` (`user_id`, `updated_at`),
  KEY `idx_quizzes_ig` (`instagram_target_id`),
  CONSTRAINT `fk_quizzes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_quizzes_ig` FOREIGN KEY (`instagram_target_id`) REFERENCES `instagram_targets` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. questions: bank soal tiap kuis
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `questions` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `quiz_id`          INT UNSIGNED NOT NULL,
  `type`             ENUM('multiple_choice','true_false','multiple_answer','image_guess','short_answer') NOT NULL,
  `answer_mode`      ENUM('choice','text') NOT NULL DEFAULT 'choice' COMMENT 'choice = pilih opsi, text = mengetik',
  `question_text`    TEXT NOT NULL,
  `image`            VARCHAR(255) NULL,
  `explanation`      TEXT NULL COMMENT 'muncul di halaman pembahasan',
  `duration_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  `points`           SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  `position`         SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_questions_quiz_pos` (`quiz_id`, `position`),
  CONSTRAINT `fk_questions_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. question_options: pilihan jawaban, atau daftar jawaban yang
--    diterima untuk soal mengetik (is_correct selalu 1)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `question_options` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `question_id` INT UNSIGNED NOT NULL,
  `option_text` VARCHAR(500) NOT NULL,
  `is_correct`  TINYINT(1) NOT NULL DEFAULT 0,
  `position`    TINYINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_options_question_pos` (`question_id`, `position`),
  CONSTRAINT `fk_options_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. game_sessions: satu baris = satu pertandingan
--    Aturan kuis disalin ke sini supaya mengedit kuis tidak mengubah
--    pertandingan yang sedang berjalan atau riwayat lama.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `game_sessions` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `quiz_id`             INT UNSIGNED NULL COMMENT 'NULL bila kuis asalnya sudah dihapus',
  `user_id`             INT UNSIGNED NOT NULL,
  `quiz_title`          VARCHAR(150) NOT NULL,
  `code`                CHAR(6) NOT NULL,
  `status`              ENUM('waiting','question','reveal','finished','cancelled') NOT NULL DEFAULT 'waiting',
  `state_version`       INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'naik setiap kali status berubah; dipakai polling',
  `current_position`    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `total_questions`     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `question_starts_ms`  BIGINT UNSIGNED NULL COMMENT 'waktu server, milidetik sejak epoch',
  `question_ends_ms`    BIGINT UNSIGNED NULL,
  `reveal_started_ms`   BIGINT UNSIGNED NULL,
  `shuffle_seed`        CHAR(32) NOT NULL COMMENT 'rahasia; dasar pengacakan pilihan per siswa',
  `shuffle_options`     TINYINT(1) NOT NULL DEFAULT 1,
  `wrong_penalty`       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `speed_bonus_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `speed_bonus_max`     SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  `win_title`           VARCHAR(100) NOT NULL,
  `win_message`         VARCHAR(500) NOT NULL,
  `win_champion_text`   VARCHAR(300) NOT NULL,
  `auto_advance`        TINYINT(1) NOT NULL DEFAULT 0,
  `is_locked`           TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = tidak menerima peserta baru',
  `allow_late_join`     TINYINT(1) NOT NULL DEFAULT 0,
  `max_participants`    SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  `instagram_target_id` INT UNSIGNED NULL,
  `expires_at`          DATETIME NOT NULL COMMENT 'kode permainan tidak berlaku setelah waktu ini',
  `started_at`          DATETIME NULL,
  `finished_at`         DATETIME NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sessions_code` (`code`),
  KEY `idx_sessions_user_status` (`user_id`, `status`, `created_at`),
  KEY `idx_sessions_quiz` (`quiz_id`),
  KEY `idx_sessions_ig` (`instagram_target_id`),
  CONSTRAINT `fk_sessions_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sessions_ig` FOREIGN KEY (`instagram_target_id`) REFERENCES `instagram_targets` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. game_questions: salinan soal untuk satu pertandingan, sudah urut
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `game_questions` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id`       INT UNSIGNED NOT NULL,
  `question_id`      INT UNSIGNED NULL,
  `position`         SMALLINT UNSIGNED NOT NULL,
  `type`             ENUM('multiple_choice','true_false','multiple_answer','image_guess','short_answer') NOT NULL,
  `answer_mode`      ENUM('choice','text') NOT NULL,
  `question_text`    TEXT NOT NULL,
  `image`            VARCHAR(255) NULL,
  `explanation`      TEXT NULL,
  `options_json`     MEDIUMTEXT NOT NULL COMMENT '[{"text":"...","correct":true}] - hanya dibaca server',
  `duration_seconds` SMALLINT UNSIGNED NOT NULL,
  `points`           SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_game_questions_pos` (`session_id`, `position`),
  KEY `idx_game_questions_question` (`question_id`),
  CONSTRAINT `fk_gq_session` FOREIGN KEY (`session_id`) REFERENCES `game_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_gq_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. game_participants: siswa yang bergabung
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `game_participants` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id`         INT UNSIGNED NOT NULL,
  `name`               VARCHAR(30) NOT NULL,
  `token_hash`         CHAR(64) NOT NULL COMMENT 'sha256 dari token di cookie siswa',
  `status`             ENUM('active','kicked') NOT NULL DEFAULT 'active',
  `score`              INT NOT NULL DEFAULT 0,
  `correct_count`      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `wrong_count`        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `total_time_ms`      INT UNSIGNED NOT NULL DEFAULT 0,
  `ig_like_claimed_at` DATETIME NULL COMMENT 'pengakuan siswa, BUKAN verifikasi Instagram',
  `joined_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_seen_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_participants_name` (`session_id`, `name`),
  UNIQUE KEY `uq_participants_token` (`token_hash`),
  KEY `idx_participants_rank` (`session_id`, `status`, `score`),
  CONSTRAINT `fk_participants_session` FOREIGN KEY (`session_id`) REFERENCES `game_sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. participant_answers: satu siswa hanya punya satu baris per soal
--    (dijaga UNIQUE KEY, jadi kirim ganda pasti ditolak database)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `participant_answers` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id`       INT UNSIGNED NOT NULL,
  `participant_id`   INT UNSIGNED NOT NULL,
  `game_question_id` INT UNSIGNED NOT NULL,
  `answer_json`      TEXT NULL COMMENT 'indeks opsi asli atau teks; NULL = tidak menjawab',
  `is_answered`      TINYINT(1) NOT NULL DEFAULT 1,
  `is_correct`       TINYINT(1) NOT NULL DEFAULT 0,
  `base_points`      INT NOT NULL DEFAULT 0,
  `bonus_points`     INT NOT NULL DEFAULT 0,
  `points_awarded`   INT NOT NULL DEFAULT 0,
  `response_time_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `answered_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_answers_once` (`participant_id`, `game_question_id`),
  KEY `idx_answers_question` (`game_question_id`, `is_correct`),
  KEY `idx_answers_session` (`session_id`),
  CONSTRAINT `fk_answers_session` FOREIGN KEY (`session_id`) REFERENCES `game_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_answers_participant` FOREIGN KEY (`participant_id`) REFERENCES `game_participants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_answers_question` FOREIGN KEY (`game_question_id`) REFERENCES `game_questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10. game_results: peringkat akhir, diisi saat pertandingan selesai
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `game_results` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id`       INT UNSIGNED NOT NULL,
  `participant_id`   INT UNSIGNED NOT NULL,
  `final_rank`       SMALLINT UNSIGNED NOT NULL,
  `score`            INT NOT NULL,
  `correct_count`    SMALLINT UNSIGNED NOT NULL,
  `wrong_count`      SMALLINT UNSIGNED NOT NULL,
  `unanswered_count` SMALLINT UNSIGNED NOT NULL,
  `total_time_ms`    INT UNSIGNED NOT NULL,
  `accuracy`         DECIMAL(5,2) NOT NULL DEFAULT 0 COMMENT 'persen',
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_results_participant` (`session_id`, `participant_id`),
  KEY `idx_results_rank` (`session_id`, `final_rank`),
  KEY `idx_results_participant` (`participant_id`),
  CONSTRAINT `fk_results_session` FOREIGN KEY (`session_id`) REFERENCES `game_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_results_participant` FOREIGN KEY (`participant_id`) REFERENCES `game_participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11. activity_logs: catatan kejadian penting
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NULL,
  `session_id`  INT UNSIGNED NULL,
  `action`      VARCHAR(50)  NOT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `ip_address`  VARCHAR(45)  NOT NULL DEFAULT '',
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_user` (`user_id`, `created_at`),
  KEY `idx_logs_session` (`session_id`),
  CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_logs_session` FOREIGN KEY (`session_id`) REFERENCES `game_sessions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12. rate_limits: penghitung percobaan login dan tebakan kode
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rate_limits` (
  `bucket`       CHAR(64) NOT NULL COMMENT 'sha256 dari jenis aksi + alamat IP',
  `hits`         INT UNSIGNED NOT NULL DEFAULT 1,
  `window_start` INT UNSIGNED NOT NULL COMMENT 'detik sejak epoch',
  PRIMARY KEY (`bucket`),
  KEY `idx_rate_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 13. music_tracks: lagu yang diunggah guru
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `music_tracks` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `title`      VARCHAR(120) NOT NULL,
  `file_path`  VARCHAR(255) NOT NULL,
  `size_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_music_user` (`user_id`),
  CONSTRAINT `fk_music_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 14. music_choices: musik pilihan guru untuk tiap tahap
--     (track_id dan builtin sama-sama kosong = tanpa musik)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `music_choices` (
  `user_id`  INT UNSIGNED NOT NULL,
  `phase`    ENUM('lobby','question','winners') NOT NULL,
  `track_id` INT UNSIGNED NULL,
  `builtin`  VARCHAR(40) NULL,
  PRIMARY KEY (`user_id`, `phase`),
  KEY `idx_choice_track` (`track_id`),
  CONSTRAINT `fk_choice_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_choice_track` FOREIGN KEY (`track_id`) REFERENCES `music_tracks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 15. participant_avatars: karakter balap dan foto siswa
--     (photo_path kosong = memakai wajah bawaan karakter)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `participant_avatars` (
  `participant_id` INT UNSIGNED NOT NULL,
  `character_key`  VARCHAR(20) NOT NULL,
  `color`          TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `photo_path`     VARCHAR(255) NULL,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`participant_id`),
  CONSTRAINT `fk_avatar_participant` FOREIGN KEY (`participant_id`) REFERENCES `game_participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
--  DATA AWAL
--  Login pertama: username "admin", password "admin123".
--  Aplikasi langsung meminta password baru setelah login pertama.
-- =====================================================================

-- Data awal hanya masuk pada instalasi baru (tabel users masih kosong).
SET @instalasi_baru = (SELECT COUNT(*) = 0 FROM `users`);

INSERT INTO `users` (`id`, `name`, `username`, `password_hash`, `role`, `must_change_password`)
SELECT `id`, `name`, `username`, `password_hash`, `role`, `must_change_password` FROM (
  SELECT 1 AS `id`, 'Administrator' AS `name`, 'admin' AS `username`, '$2y$10$9BbGilVl5W9GlrnxcaZlQe5lVe2I1SQlz1neWhWkhmDG3WoYgGNT.' AS `password_hash`, 'admin' AS `role`, 1 AS `must_change_password`
) AS `awal` WHERE @instalasi_baru = 1;

INSERT INTO `quizzes` (`id`, `user_id`, `title`, `subject`, `class_level`, `description`, `cover_image`, `question_limit`, `default_duration`, `default_points`, `speed_bonus_enabled`, `speed_bonus_max`)
SELECT `id`, `user_id`, `title`, `subject`, `class_level`, `description`, `cover_image`, `question_limit`, `default_duration`, `default_points`, `speed_bonus_enabled`, `speed_bonus_max` FROM (
  SELECT 1 AS `id`, 1 AS `user_id`, 'Jelajah Tata Surya' AS `title`, 'IPA' AS `subject`, 'Kelas 7' AS `class_level`, 'Contoh kuis dengan kelima jenis soal. Silakan mainkan, ubah, atau hapus.' AS `description`, NULL AS `cover_image`, NULL AS `question_limit`, 20 AS `default_duration`, 100 AS `default_points`, 1 AS `speed_bonus_enabled`, 50 AS `speed_bonus_max`
) AS `awal` WHERE @instalasi_baru = 1;

INSERT INTO `questions` (`id`, `quiz_id`, `type`, `answer_mode`, `question_text`, `image`, `explanation`, `duration_seconds`, `points`, `position`)
SELECT `id`, `quiz_id`, `type`, `answer_mode`, `question_text`, `image`, `explanation`, `duration_seconds`, `points`, `position` FROM (
  SELECT 1 AS `id`, 1 AS `quiz_id`, 'multiple_choice' AS `type`, 'choice' AS `answer_mode`, 'Planet manakah yang paling dekat dengan Matahari?' AS `question_text`, NULL AS `image`, 'Merkurius mengorbit paling dekat, rata-rata sekitar 58 juta km dari Matahari.' AS `explanation`, 20 AS `duration_seconds`, 100 AS `points`, 1 AS `position`
  UNION ALL
  SELECT 2, 1, 'true_false', 'choice', 'Matahari adalah sebuah bintang.', NULL, 'Matahari menghasilkan cahaya sendiri lewat reaksi fusi, jadi termasuk bintang.', 15, 100, 2
  UNION ALL
  SELECT 3, 1, 'multiple_answer', 'choice', 'Pilih semua planet yang termasuk raksasa gas.', NULL, 'Jupiter dan Saturnus adalah raksasa gas. Mars dan Venus adalah planet berbatu.', 30, 150, 3
  UNION ALL
  SELECT 4, 1, 'image_guess', 'choice', 'Planet apakah yang ada pada gambar ini?', 'assets/img/demo/soal-gambar.png', 'Cincin lebar yang terlihat jelas adalah ciri khas Saturnus.', 20, 100, 4
  UNION ALL
  SELECT 5, 1, 'short_answer', 'text', 'Apa nama satelit alami Bumi?', NULL, 'Bumi hanya memiliki satu satelit alami, yaitu Bulan.', 25, 120, 5
) AS `awal` WHERE @instalasi_baru = 1;

INSERT INTO `question_options` (`id`, `question_id`, `option_text`, `is_correct`, `position`)
SELECT `id`, `question_id`, `option_text`, `is_correct`, `position` FROM (
  SELECT 1 AS `id`, 1 AS `question_id`, 'Merkurius' AS `option_text`, 1 AS `is_correct`, 1 AS `position`
  UNION ALL
  SELECT 2, 1, 'Venus', 0, 2
  UNION ALL
  SELECT 3, 1, 'Bumi', 0, 3
  UNION ALL
  SELECT 4, 1, 'Mars', 0, 4
  UNION ALL
  SELECT 5, 2, 'Benar', 1, 1
  UNION ALL
  SELECT 6, 2, 'Salah', 0, 2
  UNION ALL
  SELECT 7, 3, 'Jupiter', 1, 1
  UNION ALL
  SELECT 8, 3, 'Saturnus', 1, 2
  UNION ALL
  SELECT 9, 3, 'Mars', 0, 3
  UNION ALL
  SELECT 10, 3, 'Venus', 0, 4
  UNION ALL
  SELECT 11, 4, 'Saturnus', 1, 1
  UNION ALL
  SELECT 12, 4, 'Jupiter', 0, 2
  UNION ALL
  SELECT 13, 4, 'Neptunus', 0, 3
  UNION ALL
  SELECT 14, 4, 'Merkurius', 0, 4
  UNION ALL
  SELECT 15, 5, 'Bulan', 1, 1
  UNION ALL
  SELECT 16, 5, 'Rembulan', 1, 2
  UNION ALL
  SELECT 17, 5, 'Moon', 1, 3
) AS `awal` WHERE @instalasi_baru = 1;
