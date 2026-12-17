<?php
declare(strict_types=1);
session_start();
$configPath = __DIR__ . '/config.php';
if (file_exists($configPath)) {
    http_response_code(403);
    exit('Installation ist bereits abgeschlossen. Lösche install.php vom Webspace.');
}
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $host = trim((string)($_POST['db_host'] ?? ''));
    $name = trim((string)($_POST['db_name'] ?? ''));
    $user = trim((string)($_POST['db_user'] ?? ''));
    $pass = (string)($_POST['db_pass'] ?? '');
    $admin = trim((string)($_POST['admin_user'] ?? ''));
    $adminPass = (string)($_POST['admin_pass'] ?? '');
    if (!$host || !$name || !$user || !$admin || strlen($adminPass) < 14 || !preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $admin)) {
        $error = 'Bitte alle Daten ausfüllen. Das Admin-Passwort muss mindestens 14 Zeichen lang sein; der Benutzername 3–40 Zeichen (Buchstaben/Ziffern/._-).';
    } else {
        try {
            $pdo = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
            $schema = [
                "CREATE TABLE IF NOT EXISTS admins (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(40) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS registrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, driver_name VARCHAR(40) NOT NULL, vehicle VARCHAR(80) NOT NULL, requested_number TINYINT UNSIGNED NOT NULL, reserved_number TINYINT UNSIGNED NULL UNIQUE, contact VARCHAR(120) NULL, status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(status), INDEX(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS events (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, round_no SMALLINT UNSIGNED NOT NULL, event_date DATE NULL, track VARCHAR(100) NOT NULL, notes VARCHAR(250) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(round_no)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS results (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, event_id INT UNSIGNED NOT NULL, registration_id INT UNSIGNED NOT NULL, position SMALLINT UNSIGNED NULL, result_status ENUM('FIN','DNF','DNS') NOT NULL DEFAULT 'FIN', points SMALLINT UNSIGNED NOT NULL DEFAULT 0, penalty_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 0, note VARCHAR(250) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_event_driver(event_id,registration_id), CONSTRAINT fk_results_event FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE, CONSTRAINT fk_results_driver FOREIGN KEY(registration_id) REFERENCES registrations(id) ON DELETE CASCADE, INDEX(points)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS protests (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, driver_name VARCHAR(40) NOT NULL, opponent VARCHAR(40) NULL, session_name ENUM('Training','Qualifikation','Rennen') NOT NULL, lap_time VARCHAR(80) NULL, description TEXT NOT NULL, status ENUM('new','reviewing','decided','closed') NOT NULL DEFAULT 'new', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(status), INDEX(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            ];
            foreach ($schema as $sql) $pdo->exec($sql);
            $stmt = $pdo->prepare('INSERT INTO admins (username,password_hash) VALUES (?,?)');
            $stmt->execute([$admin, password_hash($adminPass, PASSWORD_DEFAULT)]);
            $config = "<?php\n// Automatisch erzeugt. Nicht öffentlich weitergeben.\ndefine('DB_HOST', " . var_export($host, true) . ");\ndefine('DB_NAME', " . var_export($name, true) . ");\ndefine('DB_USER', " . var_export($user, true) . ");\ndefine('DB_PASS', " . var_export($pass, true) . ");\n";
            $written = file_put_contents($configPath, $config, LOCK_EX);
            if ($written === false) throw new RuntimeException('config.php konnte nicht geschrieben werden. Prüfe Schreibrechte des Webspace-Verzeichnisses.');
            @chmod($configPath, 0640);
            $message = 'Installation erfolgreich! Die Datenbanktabellen und der Adminzugang wurden angelegt. Lösche jetzt install.php per STRATO-Dateimanager/FTP und öffne anschließend index.php.';
        } catch (Throwable $ex) {
            $error = 'Installation fehlgeschlagen: ' . htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }
}
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>KML Installation</title><style>
body{margin:0;background:#080d13;color:#f4f7fa;font:15px/1.5 Arial,sans-serif}.wrap{max-width:680px;margin:5vh auto;padding:24px}.panel{background:#172332;border:1px solid #29394a;padding:25px}.k{color:#c8f05a;letter-spacing:.2em;font-weight:bold;font-size:12px}h1{font-size:32px}.muted{color:#a8b5c3}.field{margin:15px 0}.field label{display:block;color:#a8b5c3;font-size:12px;margin-bottom:5px}.field input{width:100%;padding:12px;background:#0a1119;color:white;border:1px solid #29394a;box-sizing:border-box}.btn{background:#c8f05a;border:0;padding:13px 18px;font-weight:bold;cursor:pointer}.msg{padding:13px;background:#c8f05a18;border:1px solid #c8f05a;margin:15px 0}.err{background:#e4433d18;border-color:#e4433d}.hint{font-size:12px;color:#a8b5c3}
</style></head><body><div class="wrap"><div class="k">KENOBI MASTER LEAGUE</div><h1>Plattform installieren</h1><p class="muted">Trage hier die MySQL-Zugangsdaten aus deinem STRATO Kunden-Login ein. Die Installation erstellt Tabellen und deinen ersten Rennleitungs-Administrator.</p>
<?php if($message): ?><div class="msg"><?=htmlspecialchars($message,ENT_QUOTES,'UTF-8')?></div><?php endif; ?>
<?php if($error): ?><div class="msg err"><?=$error?></div><?php endif; ?>
<?php if(!$message): ?><form method="post"><div class="panel"><h3>MySQL-Datenbank</h3>
<div class="field"><label>DB-Host / Datenbankserver</label><input name="db_host" required placeholder="z. B. rdbms.strato.de"></div>
<div class="field"><label>Datenbankname</label><input name="db_name" required></div>
<div class="field"><label>Datenbank-Benutzername</label><input name="db_user" required></div>
<div class="field"><label>Datenbank-Passwort</label><input type="password" name="db_pass" required autocomplete="new-password"></div>
<h3>Ersten Adminzugang anlegen</h3>
<div class="field"><label>Admin-Benutzername</label><input name="admin_user" required minlength="3" maxlength="40" pattern="[a-zA-Z0-9_.-]+"></div>
<div class="field"><label>Admin-Passwort (mindestens 14 Zeichen)</label><input type="password" name="admin_pass" required minlength="14" autocomplete="new-password"></div>
<p class="hint">Wähle ein einzigartiges, starkes Passwort. Es wird als sicherer Passwort-Hash gespeichert.</p><button class="btn" type="submit">Datenbank einrichten</button></div></form><?php endif; ?>
</div></body></html>
