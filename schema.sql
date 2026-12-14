-- Majstorović Servis: šema baze (MySQL 5.7+ / MariaDB 10.3+)
-- Uvoz: phpMyAdmin -> izaberi bazu -> Import -> ovaj fajl.
-- (install.php radi isto automatski, pa ovaj korak nije obavezan.)

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  KEY ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  name VARCHAR(64) PRIMARY KEY,
  value MEDIUMTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id INT UNSIGNED PRIMARY KEY,
  first_name VARCHAR(255) NULL,
  last_name VARCHAR(255) NULL,
  phone VARCHAR(255) NULL,
  email VARCHAR(255) NULL,
  address TEXT NULL,
  pib VARCHAR(255) NULL,
  notes TEXT NULL,
  created_at DATETIME(3) NULL,
  updated_at DATETIME(3) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS manufacturers (
  id INT UNSIGNED PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  created_at DATETIME(3) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicles (
  id INT UNSIGNED PRIMARY KEY,
  customer_id INT UNSIGNED NULL,
  manufacturer_id INT UNSIGNED NULL,
  model VARCHAR(255) NULL,
  registration VARCHAR(255) NULL,
  vin VARCHAR(255) NULL,
  engine_number VARCHAR(255) NULL,
  engine_code VARCHAR(255) NULL,
  year INT NULL,
  fuel_type VARCHAR(255) NULL,
  current_mileage INT NULL,
  service_book VARCHAR(255) NULL,
  equipment TEXT NULL,
  notes TEXT NULL,
  created_at DATETIME(3) NULL,
  updated_at DATETIME(3) NULL,
  KEY customer_id (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS work_orders (
  id INT UNSIGNED PRIMARY KEY,
  order_number VARCHAR(255) NULL,
  vehicle_id INT UNSIGNED NULL,
  customer_id INT UNSIGNED NULL,
  mileage INT NULL,
  reported_problem TEXT NULL,
  service_notes TEXT NULL,
  status VARCHAR(255) NULL DEFAULT 'WAITING',
  estimated_parts_price DECIMAL(12,2) NULL,
  estimated_labour_price DECIMAL(12,2) NULL,
  estimated_total DECIMAL(12,2) NULL,
  parts_total DECIMAL(12,2) NULL,
  labour_total DECIMAL(12,2) NULL,
  total DECIMAL(12,2) NULL,
  next_service_mileage INT NULL,
  next_service_date DATETIME(3) NULL,
  user_name VARCHAR(255) NULL,
  created_at DATETIME(3) NULL,
  updated_at DATETIME(3) NULL,
  KEY vehicle_id (vehicle_id),
  KEY customer_id (customer_id),
  KEY created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS work_order_items (
  id INT UNSIGNED PRIMARY KEY,
  work_order_id INT UNSIGNED NOT NULL,
  type VARCHAR(255) NULL,
  description TEXT NULL,
  code VARCHAR(255) NULL,
  quantity DECIMAL(12,3) NULL,
  unit_price DECIMAL(12,2) NULL,
  total DECIMAL(12,2) NULL,
  KEY work_order_id (work_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS work_order_images (
  id INT UNSIGNED PRIMARY KEY,
  work_order_id INT UNSIGNED NOT NULL,
  name VARCHAR(255) NULL,
  path VARCHAR(255) NOT NULL,
  created_at DATETIME(3) NULL,
  KEY work_order_id (work_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
