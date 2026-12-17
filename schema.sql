-- Optional: Tabellen werden normalerweise automatisch durch install.php erstellt.
-- Diese Datei dient als lesbare Dokumentation der Datenstruktur.
CREATE TABLE admins (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(40) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE registrations (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_name VARCHAR(40) NOT NULL,
 vehicle VARCHAR(80) NOT NULL,
 requested_number TINYINT UNSIGNED NOT NULL,
 reserved_number TINYINT UNSIGNED NULL UNIQUE,
 contact VARCHAR(120) NULL,
 status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX(status), INDEX(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE events (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 round_no SMALLINT UNSIGNED NOT NULL,
 event_date DATE NULL,
 track VARCHAR(100) NOT NULL,
 notes VARCHAR(250) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX(round_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE results (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 event_id INT UNSIGNED NOT NULL,
 registration_id INT UNSIGNED NOT NULL,
 position SMALLINT UNSIGNED NULL,
 result_status ENUM('FIN','DNF','DNS') NOT NULL DEFAULT 'FIN',
 points SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 penalty_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 note VARCHAR(250) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_event_driver(event_id,registration_id),
 FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE,
 FOREIGN KEY(registration_id) REFERENCES registrations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE protests (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 driver_name VARCHAR(40) NOT NULL,
 opponent VARCHAR(40) NULL,
 session_name ENUM('Training','Qualifikation','Rennen') NOT NULL,
 lap_time VARCHAR(80) NULL,
 description TEXT NOT NULL,
 status ENUM('new','reviewing','decided','closed') NOT NULL DEFAULT 'new',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX(status), INDEX(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
