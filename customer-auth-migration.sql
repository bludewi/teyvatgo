USE teyvatgo_db;

ALTER TABLE users MODIFY role VARCHAR(20) NOT NULL DEFAULT 'Staff';
UPDATE users SET role = 'customer' WHERE LOWER(role) = 'customer';
ALTER TABLE users MODIFY role ENUM('Director', 'Staff', 'customer') NOT NULL DEFAULT 'Staff';

ALTER TABLE users
  ADD COLUMN first_name VARCHAR(50) NULL AFTER full_name,
  ADD COLUMN last_name VARCHAR(50) NULL AFTER first_name,
  ADD COLUMN phone VARCHAR(20) NULL AFTER email,
  ADD COLUMN address VARCHAR(255) NULL AFTER phone;

ALTER TABLE bookings
  ADD COLUMN customer_id INT NULL AFTER booking_id,
  ADD INDEX idx_bookings_customer_id (customer_id),
  ADD CONSTRAINT fk_bookings_customer
    FOREIGN KEY (customer_id) REFERENCES users(user_id)
    ON UPDATE CASCADE
    ON DELETE SET NULL;