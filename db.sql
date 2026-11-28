CREATE DATABASE IF NOT EXISTS avtoijara CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE avtoijara;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  login VARCHAR(60) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('user','manager','admin') NOT NULL DEFAULT 'user',
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  driver_license VARCHAR(50) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cars (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model VARCHAR(120) NOT NULL UNIQUE,
  year SMALLINT UNSIGNED NOT NULL,
  fuel VARCHAR(20) NOT NULL,
  price_per_day INT UNSIGNED NOT NULL,
  image VARCHAR(255) NULL,
  status ENUM('free','busy','fix') NOT NULL DEFAULT 'free',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  car_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  total INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','approved','rejected','active','completed','cancelled') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS handovers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  car_condition VARCHAR(30) NOT NULL,
  fuel_level VARCHAR(20) NOT NULL,
  note TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  deposit_status VARCHAR(40) NOT NULL,
  amount INT UNSIGNED NOT NULL DEFAULT 0,
  reason VARCHAR(50) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Faqat admin va manager hisoblari yaratiladi. Qolgan ma'lumotlar bo'sh qoladi.
INSERT INTO users (name, phone, login, password, role, status) VALUES
  ('Administrator', '+998900000001', 'admin', '$2y$10$6tCjrOuVIVt7pDrLJEe/0egYHHZIGfT8BVA5QVrM4PFVgoL40RFgG', 'admin', 'active'),
  ('Menejer', '+998900000002', 'manager', '$2y$10$KvhD2AR1YEcaPOv7JQQMtOAIVkpqqZAVmqByJ8UGEqclDEzHt5OhS', 'manager', 'active')
ON DUPLICATE KEY UPDATE name=VALUES(name), role=VALUES(role), status=VALUES(status);
