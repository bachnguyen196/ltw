CREATE DATABASE IF NOT EXISTS aha_drivers CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE aha_drivers;
CREATE TABLE IF NOT EXISTS admins (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(50) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 full_name VARCHAR(100) NOT NULL,
 is_active TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS operating_areas (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 area_code VARCHAR(20) NOT NULL UNIQUE,
 area_name VARCHAR(150) NOT NULL,
 description TEXT NULL,
 latitude DECIMAL(10,7) NULL,
 longitude DECIMAL(10,7) NULL,
 is_active TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS drivers (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_code VARCHAR(30) NOT NULL UNIQUE,
 full_name VARCHAR(100) NOT NULL,
 gender ENUM('male','female','other') NULL,
 date_of_birth DATE NULL,
 phone VARCHAR(20) NOT NULL UNIQUE,
 email VARCHAR(150) NULL,
 address VARCHAR(255) NULL,
 avatar_path VARCHAR(255) NULL,
 area_id INT UNSIGNED NOT NULL,
 profile_status ENUM('draft','pending','approved','rejected') NOT NULL DEFAULT 'draft',
 submitted_at DATETIME NULL,
 activity_status ENUM('inactive','active','suspended','blocked','resigned') NOT NULL DEFAULT 'inactive',
 registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 approved_by INT UNSIGNED NULL,
 approved_at DATETIME NULL,
 rejection_reason VARCHAR(500) NULL,
 deleted_at DATETIME NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(area_id) REFERENCES operating_areas(id),
 FOREIGN KEY(approved_by) REFERENCES admins(id),
 INDEX idx_driver_status(profile_status,activity_status),
 INDEX idx_driver_name(full_name)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS driver_documents (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_id INT UNSIGNED NOT NULL,
 document_type ENUM('identity','license') NOT NULL,
 document_number VARCHAR(50) NOT NULL,
 license_class VARCHAR(20) NULL,
 issued_date DATE NULL,
 expiry_date DATE NULL,
 front_image_path VARCHAR(255) NULL,
 back_image_path VARCHAR(255) NULL,
 verification_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 reviewed_by INT UNSIGNED NULL,
 reviewed_at DATETIME NULL,
 review_note VARCHAR(500) NULL,
 UNIQUE KEY uq_driver_document(driver_id,document_type),
 UNIQUE KEY uq_document_number(document_type,document_number),
 FOREIGN KEY(driver_id) REFERENCES drivers(id),
 FOREIGN KEY(reviewed_by) REFERENCES admins(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS vehicles (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_id INT UNSIGNED NOT NULL,
 vehicle_type ENUM('motorbike','car','truck') NOT NULL,
 license_plate VARCHAR(20) NULL UNIQUE,
 brand VARCHAR(100) NULL,
 model VARCHAR(100) NULL,
 load_capacity_kg DECIMAL(10,2) UNSIGNED NULL,
 registration_image_path VARCHAR(255) NULL,
 status ENUM('in_use','maintenance','inactive') NOT NULL DEFAULT 'in_use',
 FOREIGN KEY(driver_id) REFERENCES drivers(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS driver_reviews (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_id INT UNSIGNED NOT NULL,
 decision ENUM('draft','approved','rejected','pending') NOT NULL,
 reason VARCHAR(500) NOT NULL,
 reviewed_by INT UNSIGNED NULL,
 actor_driver_id INT UNSIGNED NULL,
 reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(driver_id) REFERENCES drivers(id),
 FOREIGN KEY(reviewed_by) REFERENCES admins(id),
 FOREIGN KEY(actor_driver_id) REFERENCES drivers(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS driver_status_history (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_id INT UNSIGNED NOT NULL,
 old_status VARCHAR(20) NOT NULL,
 new_status VARCHAR(20) NOT NULL,
 reason VARCHAR(500) NOT NULL,
 changed_by INT UNSIGNED NULL,
 actor_driver_id INT UNSIGNED NULL,
 changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(driver_id) REFERENCES drivers(id),
 FOREIGN KEY(changed_by) REFERENCES admins(id),
 FOREIGN KEY(actor_driver_id) REFERENCES drivers(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS driver_accounts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_id INT UNSIGNED NOT NULL UNIQUE,
 username VARCHAR(50) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 is_active TINYINT NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(driver_id) REFERENCES drivers(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO operating_areas(area_code,area_name) VALUES
 ('HCM01','TP.HCM - Trung tâm'),('HCM02','TP.HCM - Khu Đông'),('HN01','Hà Nội - Nội thành');

CREATE TABLE IF NOT EXISTS driver_deletion_history (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_id INT UNSIGNED NOT NULL,
 action ENUM('delete','restore') NOT NULL,
 reason VARCHAR(500) NOT NULL,
 admin_id INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(driver_id) REFERENCES drivers(id),
 FOREIGN KEY(admin_id) REFERENCES admins(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS driver_code_sequence (
 id TINYINT UNSIGNED PRIMARY KEY,
 next_number BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO driver_code_sequence(id,next_number)
SELECT 1,COALESCE(MAX(CAST(SUBSTRING(driver_code,4) AS UNSIGNED)),0)+1 FROM drivers WHERE driver_code REGEXP '^TX-[0-9]{6}$';
