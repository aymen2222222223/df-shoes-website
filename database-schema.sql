CREATE DATABASE IF NOT EXISTS `child_registration`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `child_registration`;

CREATE TABLE IF NOT EXISTS `child_details` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `guardian_name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(254) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(50) NOT NULL,
  `address` VARCHAR(500) NOT NULL,
  `child_name` VARCHAR(255) NOT NULL,
  `birth_date` DATE NOT NULL,
  `wilaya` CHAR(2) NOT NULL,
  `gender` VARCHAR(10) NOT NULL,
  `child_photo_path` VARCHAR(255) NOT NULL,
  `birth_certificate_path` VARCHAR(255) NOT NULL,
  `father_name` VARCHAR(255) NOT NULL,
  `mother_name` VARCHAR(255) NOT NULL,
  `child_health` VARCHAR(32) NULL,
  `medical_conditions` TEXT NULL,
  `parents_status` VARCHAR(20) NULL,
  `emergency_contacts` TEXT NULL,
  `guardian_signature` MEDIUMBLOB NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_child_details_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_details` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `guardian_name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(254) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(50) NOT NULL,
  `address` VARCHAR(500) NOT NULL,
  `student_name` VARCHAR(255) NOT NULL,
  `birth_date` DATE NOT NULL,
  `wilaya` CHAR(2) NOT NULL,
  `gender` VARCHAR(10) NOT NULL,
  `student_photo_path` VARCHAR(255) NOT NULL,
  `birth_certificate_path` VARCHAR(255) NOT NULL,
  `father_name` VARCHAR(255) NOT NULL,
  `mother_name` VARCHAR(255) NOT NULL,
  `student_health` VARCHAR(32) NULL,
  `medical_conditions` TEXT NULL,
  `parents_status` VARCHAR(20) NULL,
  `emergency_contacts` TEXT NULL,
  `guardian_signature` MEDIUMBLOB NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_details_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_registrations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_detail_id` BIGINT UNSIGNED NOT NULL,
  `student_name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(254) NOT NULL,
  `registered_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_registration_detail` (`student_detail_id`),
  UNIQUE KEY `uq_student_registration_email` (`email`),
  CONSTRAINT `fk_student_registration_detail`
    FOREIGN KEY (`student_detail_id`) REFERENCES `student_details` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_pledges` (
  `user_id` BIGINT UNSIGNED NOT NULL,
  `guardian_name` VARCHAR(255) NOT NULL,
  `student_name` VARCHAR(255) NOT NULL,
  `relationship` VARCHAR(120) NOT NULL,
  `pledge_date` DATE NOT NULL,
  `accepted_rules` TINYINT(1) NOT NULL DEFAULT 1,
  `signature_png` MEDIUMBLOB NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_student_pledges_student`
    FOREIGN KEY (`user_id`) REFERENCES `student_details` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `child_pledges` (
  `user_id` BIGINT UNSIGNED NOT NULL,
  `guardian_name` VARCHAR(255) NOT NULL,
  `student_name` VARCHAR(255) NOT NULL,
  `relationship` VARCHAR(120) NOT NULL,
  `pledge_date` DATE NOT NULL,
  `accepted_rules` TINYINT(1) NOT NULL DEFAULT 1,
  `signature_png` MEDIUMBLOB NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_child_pledges_child`
    FOREIGN KEY (`user_id`) REFERENCES `child_details` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff_users` (
`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
`full_name` VARCHAR(255) NOT NULL,
`email` VARCHAR(254) NOT NULL,
`password_hash` VARCHAR(255) NOT NULL,
`role` ENUM('admin', 'teacher') NOT NULL DEFAULT 'teacher',
`is_active` TINYINT(1) NOT NULL DEFAULT 1,
`created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY (`id`),
UNIQUE KEY `uq_staff_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `academic_results` (
`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
`student_detail_id` BIGINT UNSIGNED NULL,
`child_detail_id` BIGINT UNSIGNED NULL,
`staff_user_id` BIGINT UNSIGNED NOT NULL,
`subject` VARCHAR(120) NOT NULL,
`evaluation` ENUM('excellent', 'very_good', 'good', 'average', 'needs_follow_up') NOT NULL,
`notes` TEXT NULL,
`term` ENUM('first', 'second', 'third') NOT NULL,
`school_year` CHAR(9) NOT NULL,
`created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY (`id`),
KEY `idx_academic_results_student` (`student_detail_id`),
KEY `idx_academic_results_child` (`child_detail_id`),
CONSTRAINT `fk_academic_result_student`
  FOREIGN KEY (`student_detail_id`) REFERENCES `student_details` (`id`) ON DELETE CASCADE,
CONSTRAINT `fk_academic_result_child`
  FOREIGN KEY (`child_detail_id`) REFERENCES `child_details` (`id`) ON DELETE CASCADE,
CONSTRAINT `fk_academic_result_staff`
  FOREIGN KEY (`staff_user_id`) REFERENCES `staff_users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
