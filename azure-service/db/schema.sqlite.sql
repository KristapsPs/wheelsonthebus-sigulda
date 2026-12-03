-- SQLite shēma testiem un lokālai izstrādei (atbilst schema.mysql.sql).
CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) NOT NULL PRIMARY KEY,
  v TEXT NOT NULL
);

-- Pieturu bibliotēka plānotājam (skolēnu un PDF maršruti). lat/lng NULL = koordinātas vēl jāievada.
CREATE TABLE IF NOT EXISTS stop (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name VARCHAR(120) NOT NULL,
  area VARCHAR(60) NOT NULL DEFAULT '',
  lat DECIMAL(8,5) NULL,
  lng DECIMAL(8,5) NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL,
  updated_by VARCHAR(190) NOT NULL DEFAULT ''
);

-- Maršruti, ko pārvalda plānotājs: kind=school (skolēnu autobusi) vai public (sabiedriskais transports, kas nav ATD GTFS).
CREATE TABLE IF NOT EXISTS route (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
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
  active INTEGER NOT NULL DEFAULT 1,
  valid_from DATE NULL,
  valid_to DATE NULL,
  sort INT NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL,
  updated_by VARCHAR(190) NOT NULL DEFAULT '',
  deleted_at DATETIME NULL,
  UNIQUE (code)
);

CREATE TABLE IF NOT EXISTS route_dir (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  route_id INT NOT NULL,
  pos INT NOT NULL,
  name VARCHAR(200) NOT NULL,
  shape TEXT NULL,
  shape_src VARCHAR(10) NOT NULL DEFAULT '',
  FOREIGN KEY (route_id) REFERENCES route(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS dir_stop (
  dir_id INT NOT NULL,
  seq INT NOT NULL,
  stop_id INT NOT NULL,
  PRIMARY KEY (dir_id, seq),
  FOREIGN KEY (dir_id) REFERENCES route_dir(id) ON DELETE CASCADE,
  FOREIGN KEY (stop_id) REFERENCES stop(id)
);

-- Reiss: days X=katru dienu (pēc mask), S=tikai skolas dienās, H=tikai skolēnu brīvdienās; times = JSON masīvs pa pieturām.
CREATE TABLE IF NOT EXISTS trip (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  dir_id INT NOT NULL,
  pos INT NOT NULL,
  days CHAR(1) NOT NULL,
  mask VARCHAR(7) NOT NULL,
  label VARCHAR(30) NOT NULL DEFAULT '',
  partial INTEGER NOT NULL DEFAULT 0,
  times TEXT NOT NULL,
  FOREIGN KEY (dir_id) REFERENCES route_dir(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS gtfs_snapshot (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  imported_at DATETIME NOT NULL,
  source_sha256 CHAR(64) NOT NULL,
  stats TEXT NOT NULL,
  payload TEXT NOT NULL
);

-- Gatavā API atbilde (viena rinda). Tiek pārbūvēta pēc GTFS importa un pēc katras plānotāja izmaiņas.
CREATE TABLE IF NOT EXISTS network_cache (
  id INT NOT NULL PRIMARY KEY,
  built_at DATETIME NOT NULL,
  etag CHAR(64) NOT NULL,
  payload TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS audit (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  at DATETIME NOT NULL,
  user_name VARCHAR(190) NOT NULL,
  action VARCHAR(40) NOT NULL,
  entity VARCHAR(20) NOT NULL,
  entity_id VARCHAR(60) NOT NULL,
  detail TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS rate_limit (
  k CHAR(64) NOT NULL PRIMARY KEY,
  n INT NOT NULL,
  reset_at INT NOT NULL
);
