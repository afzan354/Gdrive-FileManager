-- =====================================================================
-- DOCSDRIVE - STRUKTUR DATABASE
-- Import file ini ke database baru (contoh nama: docsdrive)
-- lewat phpMyAdmin / HeidiSQL / perintah: mysql -u root docsdrive < database.sql
-- =====================================================================

CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` mediumtext DEFAULT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Isi yang akan tersimpan otomatis dari aplikasi:
--   gdrive_credentials_json : isi file credentials.json (OAuth Client)
--   gdrive_refresh_token    : refresh token hasil "Hubungkan Akun Google"
--   gdrive_account_email    : email akun Google yang terhubung (informasi saja)

CREATE TABLE IF NOT EXISTS `gdrive_folders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `folder_name` varchar(100) NOT NULL,
  `gdrive_folder_id` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_gdrive_folder_id` (`gdrive_folder_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_files` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `folder_id` int(11) NOT NULL,
  `gdrive_file_id` varchar(255) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_mime_type` varchar(150) DEFAULT NULL,
  `file_size_bytes` bigint(20) DEFAULT NULL,
  `gdrive_webview_link` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_folder` (`folder_id`),
  CONSTRAINT `fk_user_files_folder` FOREIGN KEY (`folder_id`) REFERENCES `gdrive_folders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
