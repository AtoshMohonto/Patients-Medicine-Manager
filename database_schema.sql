CREATE DATABASE IF NOT EXISTS medicine_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE medicine_manager;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','patient') NOT NULL DEFAULT 'patient',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE family_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  relationship VARCHAR(50) NOT NULL,
  date_of_birth DATE NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_family_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE prescriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  doctor_name VARCHAR(100) NOT NULL,
  medication_name VARCHAR(150) NOT NULL,
  dosage VARCHAR(100) NOT NULL,
  frequency VARCHAR(100) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  notes TEXT NULL,
  file_path VARCHAR(255) NULL,
  file_type VARCHAR(50) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_prescriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescriptions_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE SET NULL
);

CREATE TABLE daily_medications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  medication_name VARCHAR(150) NOT NULL,
  dose_period ENUM('morning','afternoon','evening') NOT NULL,
  medication_date DATE NOT NULL,
  status ENUM('pending','taken') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_daily_medications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_daily_medications_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE SET NULL,
  UNIQUE KEY uq_daily_medication_day (user_id, family_member_id, medication_name, dose_period, medication_date)
);

CREATE TABLE medicines (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  medicine_name VARCHAR(150) NOT NULL,
  form_type ENUM('Tablet','Capsule','Syrup','Drops','Inhaler','Injection','Ointment') NOT NULL DEFAULT 'Tablet',
  dosage_strength VARCHAR(50) NOT NULL,
  intake_frequency VARCHAR(100) NOT NULL,
  stock_quantity INT NOT NULL DEFAULT 0,
  expiry_date DATE NULL,
  family_member_id INT NULL,
  prescription_id INT NULL,
  special_instructions TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_medicines_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_medicines_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE SET NULL,
  CONSTRAINT fk_medicines_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE SET NULL
);
