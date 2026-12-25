-- ============================================================
-- CareConnect: Anonymous Mental Health Support & Counseling
-- MySQL Database Schema (XAMPP / MariaDB / MySQL 8+)
-- Import this file in phpMyAdmin or run via mysql CLI
-- ============================================================

CREATE DATABASE IF NOT EXISTS `careconnect`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `careconnect`;

-- ------------------------------------------------------------
-- 1. users (Identity & Authentication - strictly separated from public view)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `first_name` VARCHAR(80) NOT NULL,
  `last_name` VARCHAR(80) NOT NULL,
  `username` VARCHAR(80) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('user','psychologist','org_admin','admin','super_admin') NOT NULL DEFAULT 'user',
  `organization_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('active','pending','suspended','inactive') NOT NULL DEFAULT 'active',
  `verification_status` ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified',
  `id_type` VARCHAR(50) DEFAULT NULL,
  `id_number` VARCHAR(80) DEFAULT NULL,
  `id_document_path` VARCHAR(255) DEFAULT NULL,
  `verified_at` DATETIME DEFAULT NULL,
  `verified_by` INT UNSIGNED DEFAULT NULL,
  `verification_note` TEXT DEFAULT NULL,
  `avatar_path` VARCHAR(255) DEFAULT NULL,
  `bio` TEXT DEFAULT NULL,
  `date_of_birth` DATE DEFAULT NULL,
  `gender` VARCHAR(30) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `emergency_contact` VARCHAR(100) DEFAULT NULL,
  `wellness_score` TINYINT UNSIGNED NOT NULL DEFAULT 75,
  -- Psychologist-specific fields
  `license_number` VARCHAR(80) DEFAULT NULL,
  `specialization` VARCHAR(255) DEFAULT NULL,
  `qualification` VARCHAR(255) DEFAULT NULL,
  `experience_years` TINYINT UNSIGNED DEFAULT NULL,
  `consultation_fee` DECIMAL(10,2) DEFAULT 0.00,
  `availability` VARCHAR(255) DEFAULT NULL,
  `rating` DECIMAL(3,2) DEFAULT 0.00,
  -- Notification / Privacy preferences
  `notify_replies` TINYINT(1) NOT NULL DEFAULT 1,
  `notify_appointments` TINYINT(1) NOT NULL DEFAULT 1,
  `notify_system` TINYINT(1) NOT NULL DEFAULT 1,
  `default_anonymous` TINYINT(1) NOT NULL DEFAULT 1,
  -- Two-Factor Authentication (RFC 6238 TOTP, AES-256-GCM encrypted using .env TOTP_ENC_KEY)
  `totp_secret_enc` VARCHAR(255) DEFAULT NULL,
  `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `totp_recovery_hashes` TEXT DEFAULT NULL,
  `totp_enabled_at` DATETIME DEFAULT NULL,
  `google_id` VARCHAR(64) DEFAULT NULL,
  `auth_provider` VARCHAR(20) NOT NULL DEFAULT 'local',
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_phone` (`phone`),
  UNIQUE KEY `uq_users_id_number` (`id_number`),
  UNIQUE KEY `uq_users_license_number` (`license_number`),
  UNIQUE KEY `uq_users_google_id` (`google_id`),
  KEY `idx_users_role_status` (`role`, `status`),
  KEY `idx_users_verification` (`verification_status`),
  CONSTRAINT `fk_users_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. posts (Anonymous / Public mental health posts)
--    anon_post_code is the public identifier; user_id is NEVER shown
--    to psychologists when is_anonymous = 1.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `posts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `anon_post_code` VARCHAR(24) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `category` ENUM('Anxiety','Depression','Stress','Sleep Issues','Relationships','Academic Pressure','Other') NOT NULL,
  `content` TEXT NOT NULL,
  `is_anonymous` TINYINT(1) NOT NULL DEFAULT 1,
  `status` ENUM('new','pending','replied','flagged','hidden') NOT NULL DEFAULT 'new',
  `views_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_posts_anon_code` (`anon_post_code`),
  KEY `idx_posts_user_id` (`user_id`),
  KEY `idx_posts_status_cat` (`status`, `category`),
  KEY `idx_posts_created` (`created_at`),
  CONSTRAINT `fk_posts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. replies (Psychologist guidance linked to posts)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `replies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` INT UNSIGNED NOT NULL,
  `psychologist_id` INT UNSIGNED NOT NULL,
  `content` TEXT NOT NULL,
  `is_helpful` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('published','flagged','hidden') NOT NULL DEFAULT 'published',
  `is_read_by_user` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_replies_post` (`post_id`),
  KEY `idx_replies_psych` (`psychologist_id`),
  CONSTRAINT `fk_replies_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_replies_psych` FOREIGN KEY (`psychologist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. appointments (Counseling sessions between users & verified psychologists)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_code` VARCHAR(24) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `psychologist_id` INT UNSIGNED NOT NULL,
  `appointment_date` DATE NOT NULL,
  `appointment_time` VARCHAR(20) NOT NULL,
  `session_type` ENUM('Video Consultation','Audio Consultation','Chat Counseling','In-Person') NOT NULL DEFAULT 'Video Consultation',
  `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 45,
  `is_anonymous` TINYINT(1) NOT NULL DEFAULT 1,
  `reason` TEXT DEFAULT NULL,
  `meeting_link` VARCHAR(255) DEFAULT NULL,
  `psychologist_notes` TEXT DEFAULT NULL,
  `status` ENUM('pending','confirmed','completed','cancelled','rescheduled') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appointments_code` (`booking_code`),
  KEY `idx_appt_user` (`user_id`),
  KEY `idx_appt_psych` (`psychologist_id`),
  KEY `idx_appt_status_date` (`status`, `appointment_date`),
  CONSTRAINT `fk_appt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appt_psych` FOREIGN KEY (`psychologist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. notifications (User, Psychologist, and Admin notifications)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `type` ENUM('reply','appointment','verification','system','report','mood') NOT NULL DEFAULT 'system',
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`, `is_read`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. reports (Flagged content / moderation reports)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reporter_id` INT UNSIGNED NOT NULL,
  `target_type` ENUM('post','reply','user') NOT NULL,
  `target_id` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(120) NOT NULL,
  `details` TEXT DEFAULT NULL,
  `status` ENUM('open','reviewed','resolved','dismissed') NOT NULL DEFAULT 'open',
  `admin_note` TEXT DEFAULT NULL,
  `resolved_by` INT UNSIGNED DEFAULT NULL,
  `resolved_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reports_status` (`status`),
  KEY `idx_reports_target` (`target_type`, `target_id`),
  CONSTRAINT `fk_reports_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reports_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. mood_logs (Daily wellness check-in powering Wellness Score)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mood_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `mood` ENUM('Great','Good','Okay','Stressed','Low','Anxious') NOT NULL,
  `score` TINYINT UNSIGNED NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mood_user_date` (`user_id`, `created_at`),
  CONSTRAINT `fk_mood_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. contact_messages (Public Contact Us inquiries)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('unread','read','replied') NOT NULL DEFAULT 'unread',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contact_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. settings (Admin-configurable platform settings)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. audit_logs (Admin safety & moderation activity trail)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(120) NOT NULL,
  `entity_type` VARCHAR(50) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_actor` (`actor_id`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 11. password_resets (Hashed single-use password reset tokens)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `requested_ip` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token_hash`),
  KEY `idx_password_resets_user` (`user_id`),
  CONSTRAINT `fk_pw_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 12. session_messages (In-app private anonymous counseling chat)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `session_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appointment_id` INT UNSIGNED NOT NULL,
  `sender_role` ENUM('user','psychologist') NOT NULL,
  `sender_id` INT UNSIGNED NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sm_appt` (`appointment_id`, `created_at`),
  CONSTRAINT `fk_sm_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sm_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 13. patient_reports (Doctor auto-reports & patient personal notes)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `patient_reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `report_code` VARCHAR(28) NOT NULL,
  `appointment_id` INT UNSIGNED DEFAULT NULL,
  `patient_id` INT UNSIGNED NOT NULL,
  `doctor_id` INT UNSIGNED DEFAULT NULL,
  `title` VARCHAR(160) NOT NULL,
  `severity_level` ENUM('Low','Moderate','High') NOT NULL DEFAULT 'Low',
  `symptoms_notes` TEXT DEFAULT NULL,
  `diagnosis_summary` TEXT NOT NULL,
  `recommendations` TEXT DEFAULT NULL,
  `follow_up_plan` TEXT DEFAULT NULL,
  `mood_snapshot` VARCHAR(80) DEFAULT NULL,
  `auto_generated` TINYINT(1) NOT NULL DEFAULT 0,
  `source_type` ENUM('doctor_report','patient_note') NOT NULL DEFAULT 'doctor_report',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_patient_reports_code` (`report_code`),
  KEY `idx_pr_patient` (`patient_id`, `created_at`),
  KEY `idx_pr_doctor` (`doctor_id`, `created_at`),
  KEY `idx_pr_appt` (`appointment_id`),
  CONSTRAINT `fk_pr_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pr_patient` FOREIGN KEY (`patient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pr_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 14. report_shares (Patient consent-based sharing to another doctor)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `report_shares` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `report_id` INT UNSIGNED NOT NULL,
  `shared_by_patient_id` INT UNSIGNED NOT NULL,
  `target_doctor_id` INT UNSIGNED NOT NULL,
  `is_anonymous` TINYINT(1) NOT NULL DEFAULT 1,
  `consent_note` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active','revoked') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_report_target_doc` (`report_id`, `target_doctor_id`),
  KEY `idx_rs_doctor` (`target_doctor_id`, `status`),
  CONSTRAINT `fk_rs_report` FOREIGN KEY (`report_id`) REFERENCES `patient_reports` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rs_patient` FOREIGN KEY (`shared_by_patient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rs_doctor` FOREIGN KEY (`target_doctor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 15. payment_transactions (Ready for eSewa / Khalti / Stripe integration)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tx_code` VARCHAR(28) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `appointment_id` INT UNSIGNED DEFAULT NULL,
  `psychologist_id` INT UNSIGNED DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `currency` VARCHAR(8) NOT NULL DEFAULT 'NPR',
  `gateway` ENUM('pending_setup','esewa','khalti','stripe','manual') NOT NULL DEFAULT 'pending_setup',
  `gateway_ref` VARCHAR(120) DEFAULT NULL,
  `status` ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `paid_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pay_tx_code` (`tx_code`),
  KEY `idx_pay_user` (`user_id`, `created_at`),
  KEY `idx_pay_psych` (`psychologist_id`, `status`),
  CONSTRAINT `fk_pay_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pay_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pay_psych` FOREIGN KEY (`psychologist_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 16. message_violations (Privacy guard audit log for blocked links/phones)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `message_violations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appointment_id` INT UNSIGNED DEFAULT NULL,
  `sender_role` ENUM('user','psychologist') NOT NULL,
  `sender_id` INT UNSIGNED NOT NULL,
  `violation_types` VARCHAR(80) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mv_sender` (`sender_id`, `created_at`),
  CONSTRAINT `fk_mv_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mv_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 17. organizations (Multi-Tenant Hospitals, Clinics, Schools, Gov, NGOs)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `organizations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_code` VARCHAR(28) NOT NULL,
  `name` VARCHAR(160) NOT NULL,
  `org_type` ENUM('hospital','clinic','school','government','ngo','other') NOT NULL DEFAULT 'hospital',
  `location` VARCHAR(180) DEFAULT NULL,
  `contact_email` VARCHAR(150) DEFAULT NULL,
  `contact_phone` VARCHAR(30) DEFAULT NULL,
  `tagline` VARCHAR(180) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `services` VARCHAR(500) DEFAULT NULL,
  `operating_hours` VARCHAR(180) DEFAULT NULL,
  `website` VARCHAR(255) DEFAULT NULL,
  `emergency_phone` VARCHAR(40) DEFAULT NULL,
  `is_public` TINYINT(1) NOT NULL DEFAULT 1,
  `logo_path` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active','pending','suspended') NOT NULL DEFAULT 'active',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_org_code` (`org_code`),
  KEY `idx_org_status` (`status`),
  KEY `idx_org_public` (`is_public`, `status`),
  CONSTRAINT `fk_org_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 18. org_inquiries (Direct & optional-anonymous inquiries to organizations)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `org_inquiries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `inquiry_code` VARCHAR(28) NOT NULL,
  `organization_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `sender_name` VARCHAR(120) NOT NULL,
  `sender_email` VARCHAR(150) DEFAULT NULL,
  `subject` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `is_anonymous` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('new','in_progress','resolved') NOT NULL DEFAULT 'new',
  `staff_reply` TEXT DEFAULT NULL,
  `replied_by` INT UNSIGNED DEFAULT NULL,
  `replied_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_org_inq_code` (`inquiry_code`),
  KEY `idx_org_inq_org_status` (`organization_id`, `status`, `created_at`),
  CONSTRAINT `fk_oi_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oi_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_oi_replier` FOREIGN KEY (`replied_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 19. org_announcements (Public wellness camps, notices & events by organizations)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `org_announcements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `category` ENUM('Notice','Wellness Camp','Workshop','Schedule Update','Helpline') NOT NULL DEFAULT 'Notice',
  `body` TEXT NOT NULL,
  `event_date` DATE DEFAULT NULL,
  `status` ENUM('published','archived') NOT NULL DEFAULT 'published',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_org_ann_org_status` (`organization_id`, `status`, `created_at`),
  CONSTRAINT `fk_oa_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oa_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 20. doctor_ratings (Post-consultation 1-5 star ratings by patient)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctor_ratings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appointment_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `psychologist_id` INT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `comment` VARCHAR(500) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rating_appt` (`appointment_id`),
  KEY `idx_rating_psych` (`psychologist_id`, `rating`),
  CONSTRAINT `fk_dr_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_dr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_dr_psych` FOREIGN KEY (`psychologist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 21. clinical_flags (SILENT private care flags — NEVER shown to patients/users!)
--     Visible ONLY to doctors (own/clinical relation), org_admin (own org, anonymized),
--     and super_admin (global).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `clinical_flags` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` INT UNSIGNED NOT NULL,
  `doctor_id` INT UNSIGNED NOT NULL,
  `organization_id` INT UNSIGNED DEFAULT NULL,
  `appointment_id` INT UNSIGNED DEFAULT NULL,
  `post_id` INT UNSIGNED DEFAULT NULL,
  `flag_level` ENUM('watch','high','critical') NOT NULL DEFAULT 'watch',
  `flag_label` VARCHAR(80) NOT NULL DEFAULT 'Needs Follow-Up',
  `note` TEXT DEFAULT NULL,
  `status` ENUM('active','resolved') NOT NULL DEFAULT 'active',
  `resolved_by` INT UNSIGNED DEFAULT NULL,
  `resolved_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cf_patient` (`patient_id`, `status`),
  KEY `idx_cf_org` (`organization_id`, `status`, `created_at`),
  KEY `idx_cf_doctor` (`doctor_id`, `created_at`),
  CONSTRAINT `fk_cf_patient` FOREIGN KEY (`patient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cf_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cf_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cf_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cf_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cf_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 22. user_sessions (Persistent DB-backed sessions for Vercel/cloud/multi-node)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `id` VARCHAR(128) NOT NULL,
  `data` MEDIUMTEXT NOT NULL,
  `expires_at` INT UNSIGNED NOT NULL,
  `updated_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
