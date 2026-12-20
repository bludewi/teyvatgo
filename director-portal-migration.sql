USE teyvatgo_db;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'packages' AND column_name = 'is_active') = 0,
  'ALTER TABLE packages ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'booking_reference') = 0,
  'ALTER TABLE bookings ADD COLUMN booking_reference VARCHAR(40) NULL AFTER booking_id',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'invoice_reference') = 0,
  'ALTER TABLE bookings ADD COLUMN invoice_reference VARCHAR(40) NULL',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

UPDATE bookings
SET invoice_reference = CONCAT('LEGACY-', booking_id)
WHERE invoice_reference IS NULL OR invoice_reference = '';

ALTER TABLE bookings MODIFY invoice_reference VARCHAR(40) NOT NULL;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.statistics
   WHERE table_schema = DATABASE() AND table_name = 'bookings'
     AND index_name = 'uq_bookings_invoice_reference') = 0,
  'ALTER TABLE bookings ADD UNIQUE KEY uq_bookings_invoice_reference (invoice_reference)',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'booking_status') = 0,
  'ALTER TABLE bookings ADD COLUMN booking_status ENUM(''Pending'', ''Confirmed'', ''Cancelled'', ''Expired'') NOT NULL DEFAULT ''Pending''',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'payment_status') = 0,
  'ALTER TABLE bookings ADD COLUMN payment_status ENUM(''Pending'', ''Paid'', ''Failed'', ''Expired'') NOT NULL DEFAULT ''Pending''',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'payment_deadline') = 0,
  'ALTER TABLE bookings ADD COLUMN payment_deadline DATETIME NULL',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'address') = 0,
  'ALTER TABLE bookings ADD COLUMN address VARCHAR(255) NULL AFTER phone',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.statistics
   WHERE table_schema = DATABASE() AND table_name = 'bookings'
     AND index_name = 'uq_bookings_booking_reference') = 0,
  'ALTER TABLE bookings ADD UNIQUE KEY uq_bookings_booking_reference (booking_reference)',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM information_schema.statistics
   WHERE table_schema = DATABASE() AND table_name = 'bookings'
     AND index_name = 'idx_bookings_expiry') = 0,
  'ALTER TABLE bookings ADD INDEX idx_bookings_expiry (booking_status, payment_deadline)',
  'SET @migration_noop = 1'
);
PREPARE director_portal_stmt FROM @migration_sql;
EXECUTE director_portal_stmt;
DEALLOCATE PREPARE director_portal_stmt;

CREATE TABLE IF NOT EXISTS addons (
  addon_code VARCHAR(30) PRIMARY KEY,
  addon_name VARCHAR(100) NOT NULL,
  price_per_traveler DECIMAL(10, 2) NOT NULL,
  display_order TINYINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO addons (addon_code, addon_name, price_per_traveler, display_order) VALUES
  ('INSURANCE', 'Travel Insurance', 800.00, 1),
  ('MEALS', 'Lunch & Dinner Package', 2000.00, 2),
  ('TRANSFER', 'Premium Transfer Service', 1500.00, 3);

CREATE TABLE IF NOT EXISTS package_inventory (
  package_code VARCHAR(20) PRIMARY KEY,
  total_slots SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  available_slots SMALLINT UNSIGNED NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_inventory_package
    FOREIGN KEY (package_code) REFERENCES packages(package_code)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO package_inventory (package_code, total_slots, available_slots) VALUES
  ('MOND-01', 20, 14),
  ('LIYUE-02', 20, 8),
  ('INAZ-03', 20, 6),
  ('SUME-04', 20, 11),
  ('FONT-05', 20, 4),
  ('NATL-06', 20, 7),
  ('SNEZ-07', 20, 0);

CREATE TABLE IF NOT EXISTS booking_passengers (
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

CREATE TABLE IF NOT EXISTS booking_addons (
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

