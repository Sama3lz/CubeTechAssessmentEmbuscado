-- CubeTech Events - database schema (MySQL 5.7+/8 or MariaDB 10.2+)
-- Times are DATETIME values stored in Cebu local time (Asia/Manila, UTC+8).
-- The app sets the session time zone to +08:00 on every connection.
--
-- Use either:  php database/install.php          (creates the DB, tables and demo data)
--          or: import this file in phpMyAdmin, then run install.php to seed.

CREATE DATABASE IF NOT EXISTS `cubetech_events` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `cubetech_events`;

CREATE TABLE IF NOT EXISTS `staff_users` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(120) NOT NULL,
  `username`      VARCHAR(60)  NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,                       -- bcrypt via password_hash()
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
  `ticket_prefix` VARCHAR(5)   NOT NULL DEFAULT 'EVT',         -- e.g. CDM-xxxx-xxxx-xxxx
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
  `email`              VARCHAR(190) NOT NULL,                  -- stored lower-case
  `mobile`             VARCHAR(11)  NOT NULL,                  -- 09XXXXXXXXX
  `ticket_code`        VARCHAR(32)  NOT NULL,                  -- long random code, also the QR content
  `status`             ENUM('confirmed','checked_in','waitlisted','cancelled') NOT NULL DEFAULT 'confirmed',
  `registered_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `promoted_at`        DATETIME NULL,
  `cancelled_at`       DATETIME NULL,
  `cancelled_by`       INT UNSIGNED NULL,                      -- NULL + cancelled_at = cancelled by the attendee
  `checked_in_at`      DATETIME NULL,
  `checked_in_by`      INT UNSIGNED NULL,
  `checkin_undone_at`  DATETIME NULL,
  `checkin_undone_by`  INT UNSIGNED NULL,
  -- Non-NULL only while the registration is active. UNIQUE on it = one active registration per
  -- email per event, enforced by the database even if two requests race. Cancelled rows are NULL,
  -- so a cancelled attendee can register again.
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
  `staff_user_id`  INT UNSIGNED NULL,                          -- NULL = an attendee (or the system) did it
  `action`         VARCHAR(40)  NOT NULL,
  `event_id`       INT UNSIGNED NULL,
  `target_id`      BIGINT UNSIGNED NULL,                       -- registration / event / staff id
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
