-- EcoTrack-WCC schema (MySQL/MariaDB syntax; works with minor tweaks on PostgreSQL)

CREATE TABLE users (
  user_id  INT AUTO_INCREMENT PRIMARY KEY,
  name     VARCHAR(100) NOT NULL,
  email    VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role     ENUM('admin','encoder','viewer') NOT NULL DEFAULT 'viewer',
  status   ENUM('active','inactive') NOT NULL DEFAULT 'active'
);

CREATE TABLE emission_factors (
  factor_id INT AUTO_INCREMENT PRIMARY KEY,
  category  VARCHAR(50) NOT NULL UNIQUE,        -- e.g. 'car', 'motorcycle', 'van_truck', 'cessna_172_avgas'
  type      ENUM('vehicle','aircraft') NOT NULL,
  emission_factor DECIMAL(10,4) NOT NULL,
  unit      VARCHAR(30) NOT NULL,               -- 'kg CO2e/pass', 'kg CO2e/hour', 'kg CO2e/litre'
  notes     VARCHAR(255)
);

CREATE TABLE vehicle_counts (
  count_id  INT AUTO_INCREMENT PRIMARY KEY,
  timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vehicle_type VARCHAR(50) NOT NULL,
  direction ENUM('incoming','outgoing') NOT NULL,
  vehicle_count INT NOT NULL DEFAULT 1,
  computed_co2e DECIMAL(10,3) NOT NULL,
  FOREIGN KEY (vehicle_type) REFERENCES emission_factors(category)
);

CREATE TABLE aircraft_logs (
  log_id    INT AUTO_INCREMENT PRIMARY KEY,
  user_id   INT NOT NULL,
  date      DATE NOT NULL,
  aircraft_type  VARCHAR(50) NOT NULL,
  operation_type VARCHAR(50) NOT NULL,          -- taxi, ground run, training sortie
  activity_value DECIMAL(10,2) NOT NULL,        -- hours or litres
  computed_co2e  DECIMAL(10,3) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE INDEX idx_vehicle_time ON vehicle_counts(timestamp);
CREATE INDEX idx_aircraft_date ON aircraft_logs(date);

-- Sample factors (placeholders: replace with values your adviser approves)
INSERT INTO emission_factors (category,type,emission_factor,unit,notes) VALUES
 ('motorcycle','vehicle',0.0600,'kg CO2e/pass','placeholder'),
 ('car_suv','vehicle',0.1800,'kg CO2e/pass','placeholder'),
 ('van_truck','vehicle',0.3500,'kg CO2e/pass','placeholder'),
 ('cessna_172','aircraft',38.0000,'kg CO2e/hour','placeholder');
