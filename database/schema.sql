-- ============================================================================
-- RePlate - Food Waste and Donation Management System
-- MySQL 8.0+ Database Schema
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `RePlate`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `RePlate`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `Notifications`;
DROP TABLE IF EXISTS `Complaints`;
DROP TABLE IF EXISTS `DonationTransactions`;
DROP TABLE IF EXISTS `CollectionRequests`;
DROP TABLE IF EXISTS `FoodDonations`;
DROP TABLE IF EXISTS `RecipientProfiles`;
DROP TABLE IF EXISTS `DonorProfiles`;
DROP TABLE IF EXISTS `Users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. Users
-- ----------------------------------------------------------------------------
CREATE TABLE `Users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `phone` VARCHAR(25) NOT NULL,
  `address` TEXT NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `user_type` ENUM('donor', 'ngo', 'recipient', 'admin') NOT NULL,
  `status` ENUM('active', 'pending', 'suspended') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_type_status` (`user_type`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. DonorProfiles
-- ----------------------------------------------------------------------------
CREATE TABLE `DonorProfiles` (
  `donor_profile_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `donor_category` ENUM('restaurant', 'hotel', 'supermarket', 'event_organiser', 'individual') NOT NULL DEFAULT 'individual',
  `organisation_name` VARCHAR(180) NULL,
  `registration_number` VARCHAR(100) NULL,
  `default_pickup_address` TEXT NULL,
  `city` VARCHAR(100) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`donor_profile_id`),
  UNIQUE KEY `uq_donor_user` (`user_id`),
  CONSTRAINT `fk_donor_user`
    FOREIGN KEY (`user_id`) REFERENCES `Users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. RecipientProfiles
-- ----------------------------------------------------------------------------
CREATE TABLE `RecipientProfiles` (
  `recipient_profile_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `organisation_name` VARCHAR(180) NULL,
  `organisation_type` ENUM('ngo', 'charity', 'shelter', 'community_kitchen', 'individual') NOT NULL DEFAULT 'individual',
  `registration_number` VARCHAR(100) NULL,
  `verification_doc_path` VARCHAR(255) NULL,
  `verification_status` ENUM('not_required', 'pending', 'verified', 'rejected') NOT NULL DEFAULT 'not_required',
  `verification_notes` VARCHAR(255) NULL,
  `verified_by` INT UNSIGNED NULL,
  `verified_at` DATETIME NULL,
  `city` VARCHAR(100) NULL,
  `serving_capacity` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`recipient_profile_id`),
  UNIQUE KEY `uq_recipient_user` (`user_id`),
  KEY `idx_recipient_verification` (`verification_status`),
  CONSTRAINT `fk_recipient_user`
    FOREIGN KEY (`user_id`) REFERENCES `Users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_recipient_verifier`
    FOREIGN KEY (`verified_by`) REFERENCES `Users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. FoodDonations
-- ----------------------------------------------------------------------------
CREATE TABLE `FoodDonations` (
  `donation_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_number` VARCHAR(32) NOT NULL,
  `donor_id` INT UNSIGNED NOT NULL,
  `food_name` VARCHAR(180) NOT NULL,
  `category` ENUM(
    'Cooked Food',
    'Packaged Food',
    'Fruits',
    'Vegetables',
    'Bakery Items',
    'Dairy & Beverages',
    'Grains & Staples',
    'Other'
  ) NOT NULL,
  `description` TEXT NOT NULL,
  `total_quantity` DECIMAL(10,2) NOT NULL,
  `remaining_quantity` DECIMAL(10,2) NOT NULL,
  `unit` VARCHAR(40) NOT NULL,
  `preparation_datetime` DATETIME NOT NULL,
  `expiry_datetime` DATETIME NOT NULL,
  `storage_conditions` VARCHAR(255) NOT NULL,
  `pickup_address` TEXT NOT NULL,
  `city` VARCHAR(100) NOT NULL,
  `donor_contact` VARCHAR(100) NOT NULL,
  `image_path` VARCHAR(255) NULL,
  `status` ENUM('Available', 'Requested', 'Partially Collected', 'Completed', 'Expired', 'Removed') NOT NULL DEFAULT 'Available',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`donation_id`),
  UNIQUE KEY `uq_donation_ref` (`reference_number`),
  KEY `idx_donations_donor` (`donor_id`),
  KEY `idx_donations_status_expiry` (`status`, `expiry_datetime`),
  KEY `idx_donations_category` (`category`),
  KEY `idx_donations_city` (`city`),
  CONSTRAINT `fk_donation_donor`
    FOREIGN KEY (`donor_id`) REFERENCES `Users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. CollectionRequests
-- ----------------------------------------------------------------------------
CREATE TABLE `CollectionRequests` (
  `request_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_number` VARCHAR(32) NOT NULL,
  `donation_id` INT UNSIGNED NOT NULL,
  `recipient_id` INT UNSIGNED NOT NULL,
  `requested_quantity` DECIMAL(10,2) NOT NULL,
  `organisation_or_recipient_name` VARCHAR(180) NOT NULL,
  `contact_number` VARCHAR(30) NOT NULL,
  `preferred_pickup_datetime` DATETIME NOT NULL,
  `additional_instructions` TEXT NULL,
  `status` ENUM('Pending', 'Approved', 'Rejected', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending',
  `donor_remarks` VARCHAR(255) NULL,
  `requested_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at` DATETIME NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`request_id`),
  UNIQUE KEY `uq_request_ref` (`reference_number`),
  KEY `idx_requests_donation_status` (`donation_id`, `status`),
  KEY `idx_requests_recipient_status` (`recipient_id`, `status`),
  CONSTRAINT `fk_request_donation`
    FOREIGN KEY (`donation_id`) REFERENCES `FoodDonations` (`donation_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_request_recipient`
    FOREIGN KEY (`recipient_id`) REFERENCES `Users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. DonationTransactions
-- ----------------------------------------------------------------------------
CREATE TABLE `DonationTransactions` (
  `transaction_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_code` VARCHAR(32) NOT NULL,
  `request_id` INT UNSIGNED NOT NULL,
  `donation_id` INT UNSIGNED NOT NULL,
  `donor_id` INT UNSIGNED NOT NULL,
  `recipient_id` INT UNSIGNED NOT NULL,
  `collected_quantity` DECIMAL(10,2) NOT NULL,
  `donor_handover_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
  `donor_confirmed_at` DATETIME NULL,
  `recipient_collection_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
  `recipient_confirmed_at` DATETIME NULL,
  `transaction_status` ENUM('In Progress', 'Completed', 'Cancelled') NOT NULL DEFAULT 'In Progress',
  `summary_notes` TEXT NULL,
  `completed_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`transaction_id`),
  UNIQUE KEY `uq_tx_code` (`transaction_code`),
  UNIQUE KEY `uq_tx_request` (`request_id`),
  KEY `idx_tx_donor` (`donor_id`, `transaction_status`),
  KEY `idx_tx_recipient` (`recipient_id`, `transaction_status`),
  CONSTRAINT `fk_tx_request`
    FOREIGN KEY (`request_id`) REFERENCES `CollectionRequests` (`request_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tx_donation`
    FOREIGN KEY (`donation_id`) REFERENCES `FoodDonations` (`donation_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tx_donor`
    FOREIGN KEY (`donor_id`) REFERENCES `Users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tx_recipient`
    FOREIGN KEY (`recipient_id`) REFERENCES `Users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Complaints
-- ----------------------------------------------------------------------------
CREATE TABLE `Complaints` (
  `complaint_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_number` VARCHAR(32) NOT NULL,
  `reporter_id` INT UNSIGNED NOT NULL,
  `donation_id` INT UNSIGNED NULL,
  `subject` VARCHAR(180) NOT NULL,
  `category` ENUM('Food Quality', 'No Show / Delay', 'Misleading Listing', 'Account / Verification', 'Platform Issue', 'Other') NOT NULL DEFAULT 'Other',
  `description` TEXT NOT NULL,
  `status` ENUM('Open', 'In Review', 'Resolved', 'Dismissed') NOT NULL DEFAULT 'Open',
  `admin_notes` TEXT NULL,
  `resolved_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`complaint_id`),
  UNIQUE KEY `uq_complaint_ticket` (`ticket_number`),
  KEY `idx_complaints_status` (`status`),
  CONSTRAINT `fk_complaint_reporter`
    FOREIGN KEY (`reporter_id`) REFERENCES `Users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_complaint_donation`
    FOREIGN KEY (`donation_id`) REFERENCES `FoodDonations` (`donation_id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_complaint_resolver`
    FOREIGN KEY (`resolved_by`) REFERENCES `Users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Notifications
-- ----------------------------------------------------------------------------
CREATE TABLE `Notifications` (
  `notification_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `message` VARCHAR(500) NOT NULL,
  `link` VARCHAR(255) NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  KEY `idx_notif_user_read` (`user_id`, `is_read`, `created_at`),
  CONSTRAINT `fk_notif_user`
    FOREIGN KEY (`user_id`) REFERENCES `Users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
