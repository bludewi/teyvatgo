CREATE DATABASE IF NOT EXISTS teyvatgo_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
  
USE teyvatgo_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS booking_addons;
DROP TABLE IF EXISTS booking_passengers;
DROP TABLE IF EXISTS package_inventory;
DROP TABLE IF EXISTS addons;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS inquiries;
DROP TABLE IF EXISTS packages;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. USERS / ADMINS TABLE
-- Stores the Agency Director and regional branch coordinators
CREATE TABLE users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  first_name VARCHAR(50) NULL,
  last_name VARCHAR(50) NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  phone VARCHAR(20) NULL,
  address VARCHAR(255) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('Director', 'Staff', 'customer') NOT NULL DEFAULT 'Staff',
  assigned_nation VARCHAR(50) NOT NULL DEFAULT 'All Nations',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. TOUR PACKAGES TABLE
-- Catalog of the 7 regional expedition packages across Teyvat
CREATE TABLE packages (
  package_code VARCHAR(20) PRIMARY KEY,
  nation_name VARCHAR(50) NOT NULL,
  duration VARCHAR(50) NOT NULL,
  base_price DECIMAL(10, 2) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- 3. SHARED PACKAGE INVENTORY
CREATE TABLE package_inventory (
  package_code VARCHAR(20) PRIMARY KEY,
  total_slots SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  available_slots SMALLINT UNSIGNED NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_inventory_package
    FOREIGN KEY (package_code) REFERENCES packages(package_code)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 4. OPTIONAL BOOKING ADD-ONS
CREATE TABLE addons (
  addon_code VARCHAR(30) PRIMARY KEY,
  addon_name VARCHAR(100) NOT NULL,
  price_per_traveler DECIMAL(10, 2) NOT NULL,
  display_order TINYINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

INSERT INTO addons (addon_code, addon_name, price_per_traveler, display_order) VALUES
  ('INSURANCE', 'Travel Insurance', 800.00, 1),
  ('MEALS', 'Lunch & Dinner Package', 2000.00, 2),
  ('TRANSFER', 'Premium Transfer Service', 1500.00, 3);

-- 5. BOOKINGS / RESERVATIONS TABLE
-- Stores customer tour reservations linked to packages and overseeing staff
CREATE TABLE bookings (
  booking_id INT AUTO_INCREMENT PRIMARY KEY,
  booking_reference VARCHAR(40) NULL UNIQUE,
  invoice_reference VARCHAR(40) NOT NULL UNIQUE,
  booking_status ENUM('Pending', 'Confirmed', 'Cancelled', 'Expired') NOT NULL DEFAULT 'Pending',
  payment_status ENUM('Pending', 'Paid', 'Failed', 'Expired') NOT NULL DEFAULT 'Pending',
  payment_deadline DATETIME NULL,
  customer_id INT DEFAULT NULL,
  package_code VARCHAR(20) NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  address VARCHAR(255) NULL,
  travel_date DATE NOT NULL,
  travelers INT NOT NULL,
  total_price DECIMAL(10, 2) NOT NULL,
  managed_by INT DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_bookings_customer_id (customer_id),
  INDEX idx_bookings_expiry (booking_status, payment_deadline),
  CONSTRAINT fk_bookings_customer
    FOREIGN KEY (customer_id) REFERENCES users(user_id)
    ON UPDATE CASCADE
    ON DELETE SET NULL,
  CONSTRAINT fk_bookings_package
    FOREIGN KEY (package_code) REFERENCES packages(package_code)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_user
    FOREIGN KEY (managed_by) REFERENCES users(user_id)
    ON UPDATE CASCADE
    ON DELETE SET NULL
) ENGINE=InnoDB;

-- 6. BOOKING PASSENGERS
CREATE TABLE booking_passengers (
  passenger_id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  passenger_number SMALLINT UNSIGNED NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  is_lead TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_booking_passenger_number (booking_id, passenger_number),
  CONSTRAINT fk_booking_passengers_booking
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
    ON UPDATE CASCADE
    ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7. BOOKING ADD-ONS
CREATE TABLE booking_addons (
  booking_id INT NOT NULL,
  addon_code VARCHAR(30) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price DECIMAL(10, 2) NOT NULL,
  PRIMARY KEY (booking_id, addon_code),
  CONSTRAINT fk_booking_addons_booking
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
    ON UPDATE CASCADE
    ON DELETE CASCADE,
  CONSTRAINT fk_booking_addons_addon
    FOREIGN KEY (addon_code) REFERENCES addons(addon_code)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 8. CLIENTS / INQUIRIES TABLE
-- Stores prospective traveler questions submitted via about.php
CREATE TABLE inquiries (
  inquiry_id INT AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  subject VARCHAR(200) NOT NULL,
  comments TEXT NOT NULL,
  handled_by INT DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_inquiries_user
    FOREIGN KEY (handled_by) REFERENCES users(user_id)
    ON UPDATE CASCADE
    ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO users (full_name, email, password_hash, role, assigned_nation) VALUES
('Agency Director (Alhaitham)', 'director@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Director', 'All Nations'),
('Jean Gunnhildr', 'mondstadt.ops@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Staff', 'Mondstadt'),
('Zhongli', 'liyue.ops@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Staff', 'Liyue'),
('Yae Miko', 'inazuma.ops@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Staff', 'Inazuma'),
('Nahida', 'sumeru.ops@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Staff', 'Sumeru'),
('Neuvillette', 'fontaine.ops@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Staff', 'Fontaine'),
('Mavuika', 'natlan.ops@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Staff', 'Natlan'),
('Childe Tartaglia', 'snezhnaya.ops@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Staff', 'Snezhnaya'),
('Traveler Guest', 'traveler@teyvatgo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'customer', 'All Nations');

UPDATE users
SET first_name = 'Traveler',
    last_name = 'Guest',
    phone = '09171234567',
    address = 'Mondstadt City, Teyvat'
WHERE email = 'traveler@teyvatgo.com';

INSERT INTO packages (package_code, nation_name, duration, base_price) VALUES
  ('MOND-01', 'Mondstadt', '3 days / 2 nights', 12500.00),
  ('LIYUE-02', 'Liyue', '4 days / 3 nights', 15000.00),
  ('INAZ-03', 'Inazuma', '4 days / 3 nights', 18000.00),
  ('SUME-04', 'Sumeru', '3 days / 3 nights', 14000.00),
  ('FONT-05', 'Fontaine', '5 days / 4 nights', 20000.00),
  ('NATL-06', 'Natlan', '4 days / 3 nights', 16500.00),
  ('SNEZ-07', 'Snezhnaya', '5 days / 4 nights', 22000.00);

INSERT INTO package_inventory (package_code, total_slots, available_slots) VALUES
  ('MOND-01', 20, 14),
  ('LIYUE-02', 20, 8),
  ('INAZ-03', 20, 6),
  ('SUME-04', 20, 11),
  ('FONT-05', 20, 4),
  ('NATL-06', 20, 7),
  ('SNEZ-07', 20, 0);