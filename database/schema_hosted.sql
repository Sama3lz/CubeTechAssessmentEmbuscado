-- CubeTech Events - tables only, for hosts where you cannot create databases.
-- Use this when your host has already created a database for you (for example in cPanel).
--
-- How to use:
--   1. In phpMyAdmin, click YOUR database in the left sidebar so it is selected.
--   2. Go to Import, choose this file, and click Go.
--   3. Set DB_NAME in the server's .env file to the same database name.
--
-- The CREATE TABLE statements below do not name a database, so they go into the one selected.
-- Same tables as schema.sql; keep the two files in step if you change the schema.

CREATE TABLE IF NOT EXISTS `staff_users` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(120) NOT NULL,
  `username`      VARCHAR(60)  NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role`          ENUM('organizer','door') NOT NULL DEFAULT 'door',
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_staff_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `events` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`         VARCHAR(160) NOT NULL,
  `description`   TEXT         NOT NULL,
  `venue`         VARCHAR(200) NOT NULL,
  `starts_at`     DATETIME     NOT NULL,
  `ends_at`       DATETIME     NOT NULL,
  `capacity`      INT UNSIGNED NOT NULL,
  `status`        ENUM('draft','published','closed') NOT NULL DEFAULT 'draft',
  `ticket_prefix` VARCHAR(5)   NOT NULL DEFAULT 'EVT',
  `created_by`    INT UNSIGNED NULL,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_events_status_start` (`status`,`starts_at`),
  CONSTRAINT `chk_events_capacity` CHECK (`capacity` >= 1),
  CONSTRAINT `chk_events_times` CHECK (`ends_at` > `starts_at`),
  CONSTRAINT `fk_events_creator` FOREIGN KEY (`created_by`) REFERENCES `staff_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `registrations` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id`           INT UNSIGNED NOT NULL,
  `full_name`          VARCHAR(120) NOT NULL,
  `email`              VARCHAR(190) NOT NULL,
  `mobile`             VARCHAR(11)  NOT NULL,
  `ticket_code`        VARCHAR(32)  NOT NULL,
  `status`             ENUM('confirmed','checked_in','waitlisted','cancelled') NOT NULL DEFAULT 'confirmed',
  `registered_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `promoted_at`        DATETIME NULL,
  `cancelled_at`       DATETIME NULL,
  `cancelled_by`       INT UNSIGNED NULL,
  `checked_in_at`      DATETIME NULL,
  `checked_in_by`      INT UNSIGNED NULL,
  `checkin_undone_at`  DATETIME NULL,
  `checkin_undone_by`  INT UNSIGNED NULL,
  `active_key`         VARCHAR(220) GENERATED ALWAYS AS (IF(`status` = 'cancelled', NULL, CONCAT(`event_id`, ':', `email`))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_code` (`ticket_code`),
  UNIQUE KEY `uq_active_email` (`active_key`),
  KEY `idx_reg_event_status` (`event_id`,`status`),
  KEY `idx_reg_event_name` (`event_id`,`full_name`),
  CONSTRAINT `fk_reg_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reg_checked_in_by` FOREIGN KEY (`checked_in_by`) REFERENCES `staff_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reg_cancelled_by` FOREIGN KEY (`cancelled_by`) REFERENCES `staff_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reg_undone_by` FOREIGN KEY (`checkin_undone_by`) REFERENCES `staff_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_user_id`  INT UNSIGNED NULL,
  `action`         VARCHAR(40)  NOT NULL,
  `event_id`       INT UNSIGNED NULL,
  `target_id`      BIGINT UNSIGNED NULL,
  `details`        VARCHAR(500) NOT NULL DEFAULT '',
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_event` (`event_id`),
  CONSTRAINT `fk_audit_staff` FOREIGN KEY (`staff_user_id`) REFERENCES `staff_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `bucket`       VARCHAR(190) NOT NULL,
  `hits`         INT UNSIGNED NOT NULL DEFAULT 0,
  `window_start` DATETIME NOT NULL,
  PRIMARY KEY (`bucket`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
