USE teyvatgo_db;

ALTER TABLE users
  MODIFY role ENUM('Director', 'Staff', 'Customer') NOT NULL DEFAULT 'Staff';

ALTER TABLE bookings
  ADD COLUMN customer_id INT NULL AFTER booking_id,
  ADD INDEX idx_bookings_customer_id (customer_id),
  ADD CONSTRAINT fk_bookings_customer
    FOREIGN KEY (customer_id) REFERENCES users(user_id)
    ON UPDATE CASCADE
    ON DELETE SET NULL;
