-- Travel Desk Collections, Cash Book, and Invoicing schema migration

ALTER TABLE bookings
  ADD COLUMN IF NOT EXISTS paid_amount DECIMAL(10,2) DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS invoiced TINYINT(1) DEFAULT 0,
  ADD COLUMN IF NOT EXISTS invoiced_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS collections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(50) NOT NULL,
  collection_date DATE NOT NULL,
  customer_name VARCHAR(255) NOT NULL,
  amount_received DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  payment_type VARCHAR(50) NOT NULL DEFAULT 'Cash',
  staff_name VARCHAR(255) DEFAULT '',
  notes TEXT DEFAULT NULL,
  created_by VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(collection_date),
  INDEX(customer_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS collection_allocations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  collection_id INT NOT NULL,
  booking_id INT NOT NULL,
  allocated_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(collection_id),
  INDEX(booking_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cash_book_entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  entry_date DATE NOT NULL,
  doc_no VARCHAR(50) NOT NULL,
  entry_type VARCHAR(50) NOT NULL DEFAULT 'manual',
  party_narration VARCHAR(255) NOT NULL,
  received_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  staff_name VARCHAR(255) DEFAULT '',
  booking_id INT NULL,
  collection_id INT NULL,
  created_by VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(entry_date),
  INDEX(staff_name),
  INDEX(booking_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cash_book_closures (
  id INT AUTO_INCREMENT PRIMARY KEY,
  close_date DATE NOT NULL,
  staff_name VARCHAR(255) NOT NULL DEFAULT 'All',
  opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_received DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  expected_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cash_counted DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  difference DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  closed_by VARCHAR(255) DEFAULT '',
  closed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_date_staff (close_date, staff_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
