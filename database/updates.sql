-- Run after schema.sql.
-- schema.sql was exported early in development. These statements bring it in line with what the PHP code uses.
-- NOTE: reconstructed from the application code. For a guaranteed match, replace schema.sql and this file
-- with a fresh structure-only export of your live database (phpMyAdmin > Export > Custom > Structure).

ALTER TABLE `users`
  MODIFY `role` enum('admin','cashier','stocker','supervisor','dss_analyst','security') NOT NULL,
  ADD COLUMN `profile_image` varchar(255) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `calendar_notes` (
  `note_date` date NOT NULL,
  `note_text` text DEFAULT NULL,
  PRIMARY KEY (`note_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- dss_notes is created automatically by dss.php on first use.
