-- Sigulda Transports - Azure Database for MySQL (Flexible Server) 8.0 shēma. Rakstzīmju kopa utf8mb4.
CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) NOT NULL PRIMARY KEY,
  v MEDIUMTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Pieturu bibliotēka plānotājam (skolēnu un PDF maršruti). lat/lng NULL = koordinātas vēl jāievada.
CREATE TABLE IF NOT EXISTS stop (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  area VARCHAR(60) NOT NULL DEFAULT '',
  lat DECIMAL(8,5) NULL,
  lng DECIMAL(8,5) NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL,
  updated_by VARCHAR(190) NOT NULL DEFAULT '',
  KEY idx_stop_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Maršruti, ko pārvalda plānotājs: kind=school (skolēnu autobusi) vai public (sabiedriskais transports, kas nav ATD GTFS).
CREATE TABLE IF NOT EXISTS route (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL,
  kind VARCHAR(10) NOT NULL,
  area VARCHAR(60) NOT NULL DEFAULT '',
  num VARCHAR(20) NOT NULL,
  name VARCHAR(200) NOT NULL,
  school VARCHAR(120) NOT NULL DEFAULT '',
  cat VARCHAR(20) NOT NULL DEFAULT 'school',
  pdf VARCHAR(500) NOT NULL DEFAULT '',
  src VARCHAR(60) NOT NULL DEFAULT '',
  note VARCHAR(400) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  valid_from DATE NULL,
  valid_to DATE NULL,
  sort INT NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL,
  updated_by VARCHAR(190) NOT NULL DEFAULT '',
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_route_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS route_dir (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  route_id INT NOT NULL,
  pos INT NOT NULL,
  name VARCHAR(200) NOT NULL,
  shape MEDIUMTEXT NULL,
  shape_src VARCHAR(10) NOT NULL DEFAULT '',
  CONSTRAINT fk_dir_route FOREIGN KEY (route_id) REFERENCES route(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS dir_stop (
  dir_id INT NOT NULL,
  seq INT NOT NULL,
  stop_id INT NOT NULL,
  PRIMARY KEY (dir_id, seq),
  CONSTRAINT fk_ds_dir FOREIGN KEY (dir_id) REFERENCES route_dir(id) ON DELETE CASCADE,
  CONSTRAINT fk_ds_stop FOREIGN KEY (stop_id) REFERENCES stop(id)
) ENGINE=InnoDB;

-- Reiss: days X=katru dienu (pēc mask), S=tikai skolas dienās, H=tikai skolēnu brīvdienās; times = JSON masīvs pa pieturām.
CREATE TABLE IF NOT EXISTS trip (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  dir_id INT NOT NULL,
  pos INT NOT NULL,
  days CHAR(1) NOT NULL,
  mask VARCHAR(7) NOT NULL,
  label VARCHAR(30) NOT NULL DEFAULT '',
  partial TINYINT(1) NOT NULL DEFAULT 0,
  times TEXT NOT NULL,
  CONSTRAINT fk_trip_dir FOREIGN KEY (dir_id) REFERENCES route_dir(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS gtfs_snapshot (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  imported_at DATETIME NOT NULL,
  source_sha256 CHAR(64) NOT NULL,
  stats TEXT NOT NULL,
  payload LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Gatavā API atbilde (viena rinda). Tiek pārbūvēta pēc GTFS importa un pēc katras plānotāja izmaiņas.
CREATE TABLE IF NOT EXISTS network_cache (
  id INT NOT NULL PRIMARY KEY,
  built_at DATETIME NOT NULL,
  etag CHAR(64) NOT NULL,
  payload LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  user_name VARCHAR(190) NOT NULL,
  action VARCHAR(40) NOT NULL,
  entity VARCHAR(20) NOT NULL,
  entity_id VARCHAR(60) NOT NULL,
  detail TEXT NOT NULL,
  KEY idx_audit_at (at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kājāmgājēju ceļa pieprasījumu limits (k = HMAC no IP un laika loga; pati IP adrese netiek glabāta).
CREATE TABLE IF NOT EXISTS rate_limit (
  k CHAR(64) NOT NULL PRIMARY KEY,
  n INT NOT NULL,
  reset_at INT NOT NULL
) ENGINE=InnoDB;
