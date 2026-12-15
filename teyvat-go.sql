CREATE DATABASE IF NOT EXISTS teyvatgo_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE teyvatgo_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS passengers;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS inquiries;
DROP TABLE IF EXISTS packages;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. USERS TABLE
CREATE TABLE users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  phone VARCHAR(20) DEFAULT NULL,
  complete_address VARCHAR(255) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('Customer', 'Director', 'Staff') NOT NULL DEFAULT 'Customer',
  assigned_nation VARCHAR(50) NOT NULL DEFAULT 'All Nations',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. TOUR PACKAGES TABLE
CREATE TABLE packages (
  package_code VARCHAR(20) PRIMARY KEY,
  nation_name VARCHAR(50) NOT NULL,
  duration VARCHAR(50) NOT NULL,
  base_price DECIMAL(10, 2) NOT NULL,
  slots INT NOT NULL DEFAULT 15,
  stops VARCHAR(255) NOT NULL,
  image_path VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- 3. BOOKINGS TABLE
CREATE TABLE bookings (
  booking_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  booking_reference VARCHAR(30) NOT NULL UNIQUE,
  invoice_number VARCHAR(30) NOT NULL UNIQUE,
  package_code VARCHAR(20) NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  complete_address VARCHAR(255) NOT NULL,
  travel_date DATE NOT NULL,
  travelers INT NOT NULL,
  addons TEXT DEFAULT NULL,
  total_price DECIMAL(10, 2) NOT NULL,
  status ENUM('Pending', 'Confirmed', 'Cancelled') NOT NULL DEFAULT 'Pending',
  payment_deadline DATETIME NOT NULL,
  managed_by INT DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bookings_customer
    FOREIGN KEY (user_id) REFERENCES users(user_id)
    ON UPDATE CASCADE
    ON DELETE CASCADE,
  CONSTRAINT fk_bookings_package
    FOREIGN KEY (package_code) REFERENCES packages(package_code)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_user
    FOREIGN KEY (managed_by) REFERENCES users(user_id)
    ON UPDATE CASCADE
    ON DELETE SET NULL
) ENGINE=InnoDB;

-- 4. PASSENGERS MANIFEST TABLE
CREATE TABLE passengers (
  passenger_id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  traveler_number INT NOT NULL,
  is_lead TINYINT(1) NOT NULL DEFAULT 0,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  contact_number VARCHAR(20) NOT NULL,
  CONSTRAINT fk_passengers_booking
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
    ON UPDATE CASCADE
    ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. INQUIRIES TABLE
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

-- SEED ACCOUNTS (Password for both accounts: password)
INSERT INTO users (full_name, email, phone, complete_address, password_hash, role, assigned_nation) VALUES
('Agency Director (Alhaitham)', 'director@teyvatgo.com', '09451236789', 'Akademiya Quarter, Sumeru City', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Director', 'All Nations'),
('Kunikida Doppo', 'customer@teyvatgo.com', '09171234567', '123 Windrise Avenue, Mondstadt City', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Customer', 'All Nations');

-- SEED PACKAGES (SNEZ-07 has 0 slots for the sold-out presentation demo)
INSERT INTO packages (package_code, nation_name, duration, base_price, slots, stops, image_path) VALUES
  ('MOND-01', 'Mondstadt', '3 days / 2 nights', 12500.00, 15, 'Cider Lake, Windrise, Cathedral of Mondstadt', 'images/mondstadt-hero.webp'),
  ('LIYUE-02', 'Liyue', '4 days / 3 nights', 15000.00, 12, 'Liyue Harbor, Mt. Aocang, Wangshu Inn', 'images/liyue-hero.jpg'),
  ('INAZ-03', 'Inazuma', '4 days / 3 nights', 18000.00, 10, 'Nakurami Grand Shrine, Ritou Trading Port, Tenshukaku', 'images/hero-inazuma.webp'),
  ('SUME-04', 'Sumeru', '3 days / 3 nights', 14000.00, 14, 'Sumeru City Academy, Gandharva Village, Caravan Ribat', 'images/hero-sumeru.webp'),
  ('FONT-05', 'Fontaine', '5 days / 4 nights', 20000.00, 8, 'Court of Fontaine, Opera Epiclese, Lucine Fountain', 'images/hero-fontaine.webp'),
  ('NATL-06', 'Natlan', '4 days / 3 nights', 16500.00, 10, 'Tepecac Stadium, Children of the Echoes Canyon, People of the Springs', 'images/hero-natlan.webp'),
  ('SNEZ-07', 'Snezhnaya', '5 days / 4 nights', 22000.00, 0, 'Zapolyarny Palace Outskirts, Frost-bound Valleys, Glacial Outposts', 'images/hero-snezhnaya.png');