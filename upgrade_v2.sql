-- Patient Medicine Manager — Optional Upgrade SQL (v2)
-- Run this ONLY if you already imported the earlier database_schema.sql on Hostinger.
-- For brand-new databases, just import database_schema.sql instead.

SET NAMES utf8mb4;

ALTER TABLE medicines
  ADD COLUMN IF NOT EXISTS start_date DATE NULL AFTER expiry_date,
  ADD COLUMN IF NOT EXISTS duration_value INT NULL AFTER start_date,
  ADD COLUMN IF NOT EXISTS duration_unit ENUM('days','months','lifetime') NOT NULL DEFAULT 'lifetime' AFTER duration_value,
  ADD COLUMN IF NOT EXISTS is_lifetime TINYINT(1) NOT NULL DEFAULT 0 AFTER duration_unit,
  ADD COLUMN IF NOT EXISTS is_shared TINYINT(1) NOT NULL DEFAULT 0 AFTER is_lifetime,
  ADD COLUMN IF NOT EXISTS deduct_on_take TINYINT(1) NOT NULL DEFAULT 1 AFTER is_shared,
  ADD COLUMN IF NOT EXISTS opened_date DATE NULL AFTER deduct_on_take,
  ADD COLUMN IF NOT EXISTS open_shelf_days INT NULL AFTER opened_date,
  ADD COLUMN IF NOT EXISTS eye_target ENUM('both','left','right') NULL AFTER open_shelf_days;

ALTER TABLE prescription_items
  ADD COLUMN IF NOT EXISTS duration_value INT NULL AFTER duration_days,
  ADD COLUMN IF NOT EXISTS duration_unit ENUM('days','months','lifetime') NOT NULL DEFAULT 'days' AFTER duration_value,
  ADD COLUMN IF NOT EXISTS is_lifetime TINYINT(1) NOT NULL DEFAULT 0 AFTER duration_unit,
  ADD COLUMN IF NOT EXISTS tracking_start_date DATE NULL AFTER start_date,
  ADD COLUMN IF NOT EXISTS inventory_medicine_id INT NULL AFTER tracking_start_date,
  ADD COLUMN IF NOT EXISTS eye_target ENUM('both','left','right') NULL AFTER inventory_medicine_id;

ALTER TABLE daily_medications
  ADD COLUMN IF NOT EXISTS inventory_medicine_id INT NULL AFTER family_member_id,
  ADD COLUMN IF NOT EXISTS deduct_qty INT NOT NULL DEFAULT 1 AFTER status,
  ADD COLUMN IF NOT EXISTS stock_deducted TINYINT(1) NOT NULL DEFAULT 0 AFTER deduct_qty,
  ADD COLUMN IF NOT EXISTS is_retroactive TINYINT(1) NOT NULL DEFAULT 0 AFTER stock_deducted,
  ADD COLUMN IF NOT EXISTS notes VARCHAR(255) NULL AFTER is_retroactive;

CREATE TABLE IF NOT EXISTS shops (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(40) NULL,
  location VARCHAR(180) NULL,
  default_discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_shops_user (user_id),
  CONSTRAINT fk_shops_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicine_purchases (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  medicine_id INT NULL,
  medicine_name VARCHAR(150) NOT NULL,
  shop_id INT NULL,
  shop_name VARCHAR(120) NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  unit_mrp DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  discount_flat DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  unit_net_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  purchase_date DATE NOT NULL,
  added_to_stock TINYINT(1) NOT NULL DEFAULT 1,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_purchases_user_date (user_id, purchase_date),
  INDEX idx_purchases_med (user_id, medicine_name),
  CONSTRAINT fk_purchases_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_purchases_medicine FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE SET NULL,
  CONSTRAINT fk_purchases_shop FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicine_reminders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  medicine_id INT NULL,
  medicine_name VARCHAR(150) NOT NULL,
  reminder_type ENUM('refill','injection','stock_check','other') NOT NULL DEFAULT 'refill',
  buy_quantity VARCHAR(80) NOT NULL DEFAULT '1',
  estimated_cost DECIMAL(10,2) NULL,
  due_date DATE NOT NULL,
  repeat_interval ENUM('once','weekly','biweekly','monthly','quarterly','custom') NOT NULL DEFAULT 'once',
  repeat_days INT NULL,
  preferred_shop VARCHAR(120) NULL,
  status ENUM('pending','completed') NOT NULL DEFAULT 'pending',
  last_completed_at DATETIME NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_reminders_user_due (user_id, status, due_date),
  CONSTRAINT fk_reminders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_reminders_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE SET NULL,
  CONSTRAINT fk_reminders_medicine FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicine_catalog (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand_name VARCHAR(150) NOT NULL,
  generic_name VARCHAR(150) NULL,
  strength VARCHAR(80) NULL,
  form_type VARCHAR(50) NOT NULL DEFAULT 'Tablet',
  manufacturer VARCHAR(150) NULL,
  unit_mrp DECIMAL(10,2) NULL,
  pack_info VARCHAR(100) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_catalog_brand (brand_name),
  INDEX idx_catalog_generic (generic_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
