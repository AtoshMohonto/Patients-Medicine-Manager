CREATE DATABASE IF NOT EXISTS medicine_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE medicine_manager;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','patient') NOT NULL DEFAULT 'patient',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS family_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  relationship VARCHAR(50) NOT NULL,
  date_of_birth DATE NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_family_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS doctors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  specialty VARCHAR(100) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_doctors_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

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
  CONSTRAINT fk_prescriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescriptions_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescriptions_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL
);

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
  start_date DATE NOT NULL,
  is_antibiotic TINYINT(1) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_prescription_items_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescription_items_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_prescription_items_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS appointments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  doctor_id INT NULL,
  appointment_date DATETIME NOT NULL,
  location VARCHAR(150) NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_appointments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_appointments_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_appointments_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS medical_tests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  family_member_id INT NULL,
  prescription_id INT NULL,
  test_name VARCHAR(150) NOT NULL,
  test_date DATE NOT NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_medical_tests_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_medical_tests_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_medical_tests_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
);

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
  CONSTRAINT fk_test_results_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_test_results_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_test_results_test FOREIGN KEY (medical_test_id) REFERENCES medical_tests(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS daily_medications (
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
  CONSTRAINT fk_daily_medications_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  UNIQUE KEY uq_daily_medication_day (user_id, family_member_id, medication_name, dose_period, medication_date)
);

CREATE TABLE IF NOT EXISTS medicines (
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
  CONSTRAINT fk_medicines_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_medicines_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
);
