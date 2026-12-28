-- =====================================================================
--  QUIZ BATTLE - tabel untuk karakter dan foto siswa
--  Aplikasi membuat tabel ini sendiri saat siswa pertama kali bergabung.
--  Impor manual hanya perlu bila user MySQL Anda tidak boleh membuat
--  tabel. Aman diimpor ulang.
-- =====================================================================
USE `quiz_battle`;

-- Karakter balap tiap peserta. photo_path kosong = memakai wajah bawaan karakter.
CREATE TABLE IF NOT EXISTS `participant_avatars` (
  `participant_id` INT UNSIGNED NOT NULL,
  `character_key`  VARCHAR(20) NOT NULL,
  `color`          TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `photo_path`     VARCHAR(255) NULL,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`participant_id`),
  CONSTRAINT `fk_avatar_participant` FOREIGN KEY (`participant_id`) REFERENCES `game_participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
