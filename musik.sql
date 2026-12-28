-- =====================================================================
--  QUIZ BATTLE - tabel untuk fitur musik
--  Aplikasi membuat kedua tabel ini sendiri saat menu Musik atau layar
--  permainan pertama kali dibuka. Impor manual hanya perlu bila user MySQL
--  Anda tidak boleh membuat tabel. Aman diimpor ulang.
-- =====================================================================
USE `quiz_battle`;

-- Lagu yang diunggah guru.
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

-- Musik pilihan guru untuk tiap tahap. Tidak ada baris = musik bawaan tahap itu.
-- track_id dan builtin sama-sama kosong = tahap itu tanpa musik.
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
