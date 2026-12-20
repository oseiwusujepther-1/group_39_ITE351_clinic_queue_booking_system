-- Clinic Appointment Queue System: database schema (MySQL 8 / MariaDB)
CREATE DATABASE IF NOT EXISTS clinic_queue
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE clinic_queue;

-- Patients who book and join the queue
CREATE TABLE patients (
  patient_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  phone         VARCHAR(15)  NOT NULL UNIQUE,   -- used for SMS, e.g. 0244123456
  email         VARCHAR(120) NULL,
  location      VARCHAR(150) NULL,
  ghana_card_number VARCHAR(15) NULL,
  password_hash VARCHAR(255) NOT NULL,          -- use password_hash() in PHP
  passport_photo VARCHAR(80) NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Receptionists, nurses, admins
CREATE TABLE staff (
  staff_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('receptionist','nurse','admin') NOT NULL DEFAULT 'receptionist',
  is_active     TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- Services offered (General Consultation, Dental, Antenatal, ...)
CREATE TABLE services (
  service_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_name     VARCHAR(80) NOT NULL UNIQUE,
  avg_minutes      SMALLINT UNSIGNED NOT NULL DEFAULT 15,  -- used for wait estimate
  daily_capacity   SMALLINT UNSIGNED NOT NULL DEFAULT 40,
  is_active        TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- A booking made by a patient
CREATE TABLE appointments (
  appointment_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id       INT UNSIGNED NOT NULL,
  service_id       INT UNSIGNED NOT NULL,
  appointment_date DATE NOT NULL,
  slot_time        TIME NOT NULL,
  reason           VARCHAR(255) NULL,
  status           ENUM('booked','checked_in','cancelled','completed','no_show')
                   NOT NULL DEFAULT 'booked',
  created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients(patient_id),
  CONSTRAINT fk_appt_service FOREIGN KEY (service_id) REFERENCES services(service_id),
  -- cancelled appointments retain their history without reserving the slot
  active_slot_time TIME GENERATED ALWAYS AS (CASE WHEN status <> 'cancelled' THEN slot_time ELSE NULL END) STORED,
  UNIQUE KEY uq_patient_slot (patient_id, appointment_date, active_slot_time),
  INDEX idx_appt_date (appointment_date, service_id, status)
) ENGINE=InnoDB;

-- Created when a patient checks in; this IS the live queue
CREATE TABLE queue_entries (
  queue_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT UNSIGNED NOT NULL UNIQUE,
  queue_date     DATE NOT NULL,
  queue_number   SMALLINT UNSIGNED NOT NULL,     -- resets every day
  is_emergency   TINYINT(1) NOT NULL DEFAULT 0,  -- staff can push to the front
  status         ENUM('waiting','called','served','no_show') NOT NULL DEFAULT 'waiting',
  checked_in_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  called_at      DATETIME NULL,
  served_at      DATETIME NULL,
  handled_by     INT UNSIGNED NULL,              -- staff who called the patient
  CONSTRAINT fk_queue_appt  FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id),
  CONSTRAINT fk_queue_staff FOREIGN KEY (handled_by) REFERENCES staff(staff_id),
  UNIQUE KEY uq_daily_number (queue_date, queue_number),
  INDEX idx_queue_live (queue_date, status, is_emergency, queue_number)
) ENGINE=InnoDB;

-- Log of every SMS sent (also useful as test evidence)
CREATE TABLE notifications (
  notification_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id      INT UNSIGNED NOT NULL,
  queue_id        INT UNSIGNED NULL,
  type            ENUM('booking_confirmation','queue_update','your_turn','reminder','report_link') NOT NULL,
  message         VARCHAR(320) NOT NULL,
  delivery_status ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  provider_ref    VARCHAR(100) NULL,             -- message id from the SMS API
  archived_at     DATETIME NULL,
  sent_at         DATETIME NULL,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_patient FOREIGN KEY (patient_id) REFERENCES patients(patient_id),
  CONSTRAINT fk_notif_queue   FOREIGN KEY (queue_id)   REFERENCES queue_entries(queue_id)
) ENGINE=InnoDB;

CREATE TABLE patient_report_links (
  report_link_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id     INT UNSIGNED NOT NULL,
  token_hash     CHAR(64) NOT NULL UNIQUE,
  expires_at     DATETIME NOT NULL,
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_report_link_patient FOREIGN KEY (patient_id) REFERENCES patients(patient_id),
  INDEX idx_report_link_expiry (expires_at)
) ENGINE=InnoDB;

-- ---------- Seed data for development and demo ----------
INSERT INTO services (service_name, avg_minutes, daily_capacity) VALUES
  ('General Consultation', 15, 40),
  ('Dental', 25, 15),
  ('Antenatal Care', 20, 20),
  ('Laboratory', 10, 50);

-- Create staff accounts with tools/create_staff.php so passwords are hashed
-- by PHP; do not seed staff with a placeholder password hash.

-- ---------- Queries your code will need ----------
-- Next patient to call (emergencies first, then lowest number):
--   SELECT * FROM queue_entries
--   WHERE queue_date = CURDATE() AND status = 'waiting'
--   ORDER BY is_emergency DESC, queue_number ASC LIMIT 1;
--
-- Next queue number for today (do this inside a transaction):
--   SELECT COALESCE(MAX(queue_number),0)+1 FROM queue_entries
--   WHERE queue_date = CURDATE() FOR UPDATE;
--
-- Patients ahead of me (for position + wait estimate):
--   SELECT COUNT(*) FROM queue_entries
--   WHERE queue_date = CURDATE() AND status = 'waiting'
--     AND (is_emergency > :mine_emergency
--          OR (is_emergency = :mine_emergency AND queue_number < :mine_number));
--   wait_minutes = patients_ahead * services.avg_minutes