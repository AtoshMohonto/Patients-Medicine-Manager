-- Patient Medicine Manager — Database Schema (MySQL 8 / MariaDB)
--
-- For LOCAL XAMPP:
--   Select or create a database (e.g. `medicine_manager`) in phpMyAdmin,
--   then import this file.
--
-- For HOSTINGER:
--   Create your database in hPanel -> Databases -> Management,
--   open phpMyAdmin, select your Hostinger database on the left,
--   then import this file. (No CREATE DATABASE / USE statements so it
--   imports cleanly into any prefixed Hostinger database.)

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','patient') NOT NULL DEFAULT 'patient',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS family_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  relationship VARCHAR(50) NOT NULL,
  date_of_birth DATE NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_family_user (user_id),
  CONSTRAINT fk_family_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS doctors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  specialty VARCHAR(100) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_doctors_user (user_id),
  CONSTRAINT fk_doctors_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prescriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  doctor_id INT NULL,
  doctor_name VARCHAR(100) NULL,
  medication_name VARCHAR(150) NULL,
  dosage VARCHAR(100) NULL,
  frequency VARCHAR(100) NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  notes TEXT NULL,
  file_path VARCHAR(255) NULL,
  file_type VARCHAR(50) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_prescriptions_user (user_id),
  CONSTRAINT fk_prescriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescriptions_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescriptions_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prescription_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  prescription_id INT NOT NULL,
  medicine_name VARCHAR(150) NOT NULL,
  form_type ENUM('Tablet','Capsule','Syrup','Drops','Inhaler','Injection','Ointment') NOT NULL DEFAULT 'Tablet',
  morning_dose VARCHAR(50) NOT NULL DEFAULT '0',
  noon_dose VARCHAR(50) NOT NULL DEFAULT '0',
  night_dose VARCHAR(50) NOT NULL DEFAULT '0',
  timing ENUM('Before Meal','After Meal','Any Time') NOT NULL DEFAULT 'Any Time',
  duration_days INT NOT NULL DEFAULT 7,
  duration_value INT NULL,
  duration_unit ENUM('days','months','lifetime') NOT NULL DEFAULT 'days',
  is_lifetime TINYINT(1) NOT NULL DEFAULT 0,
  start_date DATE NOT NULL,
  tracking_start_date DATE NULL,
  inventory_medicine_id INT NULL,
  eye_target ENUM('both','left','right') NULL,
  is_antibiotic TINYINT(1) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_prescription_items_user (user_id),
  CONSTRAINT fk_prescription_items_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescription_items_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescription_items_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  doctor_id INT NULL,
  appointment_date DATETIME NOT NULL,
  location VARCHAR(150) NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_appointments_user (user_id),
  CONSTRAINT fk_appointments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_appointments_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_appointments_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medical_tests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  prescription_id INT NULL,
  test_name VARCHAR(150) NOT NULL,
  test_date DATE NOT NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_medical_tests_user (user_id),
  CONSTRAINT fk_medical_tests_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_medical_tests_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_medical_tests_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS test_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  medical_test_id INT NOT NULL,
  result_name VARCHAR(150) NOT NULL,
  result_value VARCHAR(150) NOT NULL,
  unit VARCHAR(50) NULL,
  reference_range VARCHAR(100) NULL,
  result_date DATE NOT NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_test_results_user (user_id),
  CONSTRAINT fk_test_results_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_test_results_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_test_results_test FOREIGN KEY (medical_test_id) REFERENCES medical_tests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS daily_medications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  inventory_medicine_id INT NULL,
  medication_name VARCHAR(150) NOT NULL,
  dose_period ENUM('morning','afternoon','evening') NOT NULL,
  medication_date DATE NOT NULL,
  status ENUM('pending','taken') NOT NULL DEFAULT 'pending',
  deduct_qty INT NOT NULL DEFAULT 1,
  stock_deducted TINYINT(1) NOT NULL DEFAULT 0,
  is_retroactive TINYINT(1) NOT NULL DEFAULT 0,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_daily_meds_lookup (user_id, medication_date),
  CONSTRAINT fk_daily_medications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_daily_medications_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  UNIQUE KEY uq_daily_medication_day (user_id, family_member_id, medication_name, dose_period, medication_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicines (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  medicine_name VARCHAR(150) NOT NULL,
  form_type ENUM('Tablet','Capsule','Syrup','Drops','Inhaler','Injection','Ointment') NOT NULL DEFAULT 'Tablet',
  dosage_strength VARCHAR(50) NOT NULL,
  intake_frequency VARCHAR(100) NOT NULL,
  stock_quantity INT NOT NULL DEFAULT 0,
  expiry_date DATE NULL,
  start_date DATE NULL,
  duration_value INT NULL,
  duration_unit ENUM('days','months','lifetime') NOT NULL DEFAULT 'lifetime',
  is_lifetime TINYINT(1) NOT NULL DEFAULT 0,
  is_shared TINYINT(1) NOT NULL DEFAULT 0,
  deduct_on_take TINYINT(1) NOT NULL DEFAULT 1,
  opened_date DATE NULL,
  open_shelf_days INT NULL,
  eye_target ENUM('both','left','right') NULL,
  family_member_id INT NULL,
  prescription_id INT NULL,
  special_instructions TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_medicines_user (user_id),
  CONSTRAINT fk_medicines_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_medicines_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_medicines_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

SET FOREIGN_KEY_CHECKS = 1;
