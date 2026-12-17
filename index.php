<?php
declare(strict_types=1);
session_start();

$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    http_response_code(503);
    echo '<!doctype html><meta charset="utf-8"><h1>KML wird eingerichtet</h1><p>Bitte zuerst <a href="install.php">install.php</a> aufrufen und die Datenbank verbinden.</p>';
    exit;
}
require $configFile;

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
function e(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419); exit('Sitzung abgelaufen. Bitte Seite neu laden.');
    }
}
function flash(string $msg, string $kind='ok'): void { $_SESSION['flash'] = [$msg, $kind]; }
function take_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function logged_in(): bool { return !empty($_SESSION['admin_id']); }
function redirect(string $to='index.php'): never { header('Location: '.$to); exit; }

$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'register') {
        $name = trim((string)($_POST['driver_name'] ?? ''));
        $vehicle = trim((string)($_POST['vehicle'] ?? ''));
        $number = filter_var($_POST['start_number'] ?? null, FILTER_VALIDATE_INT);
        $contact = trim((string)($_POST['contact'] ?? ''));
        if ($name === '' || mb_strlen($name) > 40 || $vehicle === '' || mb_strlen($vehicle) > 80 ||
            !$number || $number < 2 || $number > 99 || mb_strlen($contact) > 120) {
            flash('Bitte prüfe Fahrername, Fahrzeug und Startnummer (2–99).', 'err');
            redirect('#anmeldung');
        }
        try {
            $stmt = $pdo->prepare("INSERT INTO registrations (driver_name, vehicle, requested_number, reserved_number, contact, status) VALUES (?, ?, ?, ?, ?, 'pending')");
            $stmt->execute([$name, $vehicle, $number, $number, $contact ?: null]);
            flash('Deine Anmeldung ist bei der Rennleitung eingegangen. Die Startnummer ist bis zur Entscheidung vorgemerkt.');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') flash('Diese Startnummer ist bereits vorgemerkt oder vergeben. Bitte wähle eine andere.', 'err');
            else throw $ex;
        }
        redirect('#anmeldung');
    }

    if ($action === 'protest') {
        $driver = trim((string)($_POST['driver_name'] ?? ''));
        $opponent = trim((string)($_POST['opponent'] ?? ''));
        $sessionName = (string)($_POST['session_name'] ?? '');
        $lap = trim((string)($_POST['lap_time'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        if ($driver === '' || !in_array($sessionName, ['Training','Qualifikation','Rennen'], true) ||
            $description === '' || mb_strlen($description) > 2000 || mb_strlen($driver)>40 ||
            mb_strlen($opponent)>40 || mb_strlen($lap)>80) {
            flash('Bitte fülle die Pflichtfelder korrekt aus.', 'err'); redirect('#protest');
        }
        $stmt = $pdo->prepare("INSERT INTO protests (driver_name, opponent, session_name, lap_time, description, status) VALUES (?, ?, ?, ?, ?, 'new')");
        $stmt->execute([$driver, $opponent ?: null, $sessionName, $lap ?: null, $description]);
        flash('Deine Meldung wurde an die Rennleitung übermittelt.');
        redirect('#protest');
    }

    if ($action === 'login') {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = ? LIMIT 1');
        $stmt->execute([$username]); $admin = $stmt->fetch();
        if ($admin && password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['admin_name'] = $admin['username'];
            flash('Du bist angemeldet.');
        } else {
            flash('Benutzername oder Passwort falsch.', 'err');
        }
        redirect('index.php#verwaltung');
    }

    if ($action === 'logout') {
        $_SESSION = []; session_regenerate_id(true); flash('Du wurdest abgemeldet.'); redirect();
    }

    if (!logged_in()) { http_response_code(403); exit('Keine Berechtigung.'); }

    if ($action === 'registration_status') {
        $id = (int)($_POST['id'] ?? 0);
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status, ['approved','rejected'], true)) { flash('Ungültiger Status.', 'err'); redirect('#verwaltung'); }
        $pdo->beginTransaction();
        $q = $pdo->prepare('SELECT id, reserved_number FROM registrations WHERE id=? FOR UPDATE');
        $q->execute([$id]); $reg = $q->fetch();
        if ($reg) {
            if ($status === 'rejected') {
                $u = $pdo->prepare("UPDATE registrations SET status='rejected', reserved_number=NULL WHERE id=?");
                $u->execute([$id]);
            } else {
                $u = $pdo->prepare("UPDATE registrations SET status='approved' WHERE id=? AND reserved_number IS NOT NULL");
                $u->execute([$id]);
                if (!$u->rowCount()) flash('Anmeldung konnte nicht freigegeben werden. Prüfe die Startnummer.', 'err');
            }
        }
        $pdo->commit();
        if ($status === 'approved') flash('Fahrer wurde freigegeben.');
        elseif (!$reg) flash('Anmeldung nicht gefunden.', 'err');
        else flash('Anmeldung abgelehnt; Startnummer wieder verfügbar.');
        redirect('#verwaltung');
    }

    if ($action === 'add_event') {
        $round = max(1, (int)($_POST['round_no'] ?? 1));
        $date = trim((string)($_POST['event_date'] ?? ''));
        $track = trim((string)($_POST['track'] ?? ''));
        $notes = trim((string)($_POST['event_notes'] ?? ''));
        if ($track === '' || mb_strlen($track)>100 || mb_strlen($notes)>250 ||
            ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))) {
            flash('Bitte prüfe Runde, Datum und Strecke.', 'err'); redirect('#verwaltung');
        }
        $q=$pdo->prepare('INSERT INTO events (round_no,event_date,track,notes) VALUES (?,?,?,?)');
        $q->execute([$round,$date ?: null,$track,$notes ?: null]);
        flash('Renntermin gespeichert.'); redirect('#verwaltung');
    }

    if ($action === 'add_result') {
        $eventId=(int)($_POST['event_id'] ?? 0); $driverId=(int)($_POST['driver_id'] ?? 0);
        $position=($_POST['position'] ?? '') !== '' ? max(1,(int)$_POST['position']) : null;
        $status=(string)($_POST['result_status'] ?? 'FIN');
        $points=max(0,(int)($_POST['points'] ?? 0));
        $penalty=max(0,(int)($_POST['penalty_seconds'] ?? 0));
        $note=trim((string)($_POST['result_note'] ?? ''));
        if (!in_array($status,['FIN','DNF','DNS'],true) || mb_strlen($note)>250) {
            flash('Ungültige Ergebnisangaben.', 'err'); redirect('#verwaltung');
        }
        if ($status !== 'FIN') $points=0;
        $q=$pdo->prepare('SELECT COUNT(*) FROM events WHERE id=?'); $q->execute([$eventId]);
        $evExists=(int)$q->fetchColumn();
        $q=$pdo->prepare("SELECT COUNT(*) FROM registrations WHERE id=? AND status='approved'"); $q->execute([$driverId]);
        $drExists=(int)$q->fetchColumn();
        if (!$evExists || !$drExists) { flash('Bitte einen gültigen Renntag und freigegebenen Fahrer auswählen.', 'err'); redirect('#verwaltung'); }
        $q=$pdo->prepare('INSERT INTO results (event_id,registration_id,position,result_status,points,penalty_seconds,note) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE position=VALUES(position),result_status=VALUES(result_status),points=VALUES(points),penalty_seconds=VALUES(penalty_seconds),note=VALUES(note)');
        $q->execute([$eventId,$driverId,$position,$status,$points,$penalty,$note ?: null]);
        flash('Rennergebnis gespeichert. Punkte wurden entsprechend deiner Eingabe übernommen.'); redirect('#verwaltung');
    }

    if ($action === 'protest_status') {
        $id=(int)($_POST['id'] ?? 0); $status=(string)($_POST['status'] ?? '');
        if (!in_array($status,['reviewing','decided','closed'],true)) { flash('Ungültiger Proteststatus.', 'err'); redirect('#verwaltung'); }
        $q=$pdo->prepare('UPDATE protests SET status=? WHERE id=?'); $q->execute([$status,$id]);
        flash('Proteststatus aktualisiert.'); redirect('#verwaltung');
    }
}

$flash = take_flash();
$drivers = $pdo->query("SELECT id,driver_name,vehicle,requested_number FROM registrations WHERE status='approved' ORDER BY requested_number")->fetchAll();
$standings = $pdo->query("SELECT r.registration_id, rg.driver_name, rg.vehicle, rg.requested_number, COUNT(r.id) starts, SUM(r.points) points, SUM(r.position=1 AND r.result_status='FIN') wins FROM results r JOIN registrations rg ON rg.id=r.registration_id GROUP BY r.registration_id,rg.driver_name,rg.vehicle,rg.requested_number ORDER BY points DESC, wins DESC, starts DESC, rg.driver_name")->fetchAll();
$events = $pdo->query('SELECT * FROM events ORDER BY round_no,event_date,id')->fetchAll();
$results = $pdo->query("SELECT e.round_no,e.track,e.event_date,rg.driver_name,r.position,r.result_status,r.points,r.penalty_seconds,r.note FROM results r JOIN events e ON e.id=r.event_id JOIN registrations rg ON rg.id=r.registration_id ORDER BY e.round_no DESC, (r.position IS NULL), r.position ASC, rg.driver_name")->fetchAll();
$pending = $pdo->query("SELECT * FROM registrations WHERE status='pending' ORDER BY created_at,id")->fetchAll();
$protests = $pdo->query('SELECT * FROM protests ORDER BY created_at DESC,id DESC')->fetchAll();
$adminEvents = $events;
?>
<!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#090d12">
<title>Kenobi Master League | KML Season 1</title>
<style>
:root{--bg:#080d13;--panel:#111a25;--panel2:#172332;--line:#29394a;--txt:#f4f7fa;--muted:#a8b5c3;--lime:#c8f05a;--red:#e4433d;--gold:#ffc65c}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--bg);color:var(--txt);font:15px/1.55 Inter,Segoe UI,Arial,sans-serif}a{color:inherit;text-decoration:none}button,input,select,textarea{font:inherit}.wrap{width:min(1160px,calc(100% - 36px));margin:auto}
header{position:sticky;top:0;z-index:10;background:#080d13ed;border-bottom:1px solid #ffffff16;backdrop-filter:blur(14px)}.nav{min-height:72px;display:flex;align-items:center;justify-content:space-between;gap:20px}.brand{display:flex;align-items:center;gap:11px;font-weight:1000;letter-spacing:.1em}.mark{width:39px;height:39px;border:2px solid var(--red);display:grid;place-items:center;color:var(--lime);font-size:21px;transform:skew(-9deg)}.brand small{display:block;color:var(--muted);font-size:9px;letter-spacing:.2em;margin-top:-3px}.navlinks{display:flex;gap:17px;font-size:11px;font-weight:800;color:#c5ced8;flex-wrap:wrap}.navlinks a:hover{color:var(--lime)}.btn{border:0;cursor:pointer;background:var(--lime);color:#11170b;padding:11px 16px;font-weight:900;font-size:11px;letter-spacing:.09em;text-transform:uppercase;display:inline-block}.btn.ghost{background:transparent;color:var(--txt);border:1px solid var(--line)}.btn.red{background:var(--red);color:white}.hero{padding:82px 0 64px;background:linear-gradient(90deg,#080d13 0%,#080d13ef 48%,#080d1370),radial-gradient(ellipse at 82% 30%,#78302b,#24232a 32%,#101923 70%);position:relative;overflow:hidden}.hero:after{content:"KML";position:absolute;right:-20px;bottom:-100px;font-size:clamp(230px,35vw,470px);font-weight:1000;line-height:1;color:#ffffff06}.hero .wrap{position:relative;z-index:1}.eyebrow,.kicker{color:var(--lime);font-size:10px;font-weight:900;letter-spacing:.22em;text-transform:uppercase}.hero h1{font-size:clamp(48px,8vw,92px);line-height:.9;letter-spacing:-.07em;text-transform:uppercase;margin:22px 0}.hero h1 span{display:block;color:var(--lime)}.hero p{max-width:640px;color:#c1cbd4;font-size:16px}.actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:27px}.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:1px;background:var(--line);border:1px solid var(--line)}.stat{background:var(--panel);padding:17px}.stat b{display:block;color:var(--lime);font-size:25px}.stat small{color:var(--muted);font-size:10px;text-transform:uppercase;letter-spacing:.13em}.ticker{background:var(--lime);color:#11170b;padding:9px;text-align:center;font-size:10px;font-weight:1000;letter-spacing:.2em;text-transform:uppercase}
section{padding:66px 0}.dark{background:#0d141d;border-block:1px solid #ffffff0e}.heading{display:flex;justify-content:space-between;gap:25px;align-items:end;margin-bottom:26px}.heading h2{font-size:clamp(30px,5vw,48px);line-height:1;margin:7px 0 0;text-transform:uppercase;letter-spacing:-.05em}.heading p{max-width:460px;color:var(--muted);font-size:13px;margin:0}.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}.card,.panel{background:linear-gradient(145deg,var(--panel2),var(--panel));border:1px solid var(--line);padding:21px}.card .num{color:var(--lime);font-size:10px;letter-spacing:.17em;font-weight:900}.card h3{margin:12px 0 5px;text-transform:uppercase;font-size:18px}.card p{margin:0;color:var(--muted);font-size:13px}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 22px}.tab{border:1px solid var(--line);background:var(--panel);color:var(--muted);padding:10px 14px;cursor:pointer;font-size:11px;font-weight:900;text-transform:uppercase}.tab.active,.tab:hover{background:var(--lime);border-color:var(--lime);color:#11170b}.view{display:none}.view.active{display:block}.toolbar{display:flex;justify-content:space-between;align-items:center;gap:14px;margin-bottom:13px;flex-wrap:wrap}.toolbar h3{margin:0;text-transform:uppercase}.muted,.small{color:var(--muted);font-size:11px}.tablebox{overflow:auto;border:1px solid var(--line);background:var(--panel)}table{width:100%;border-collapse:collapse;min-width:600px}th,td{text-align:left;padding:12px 14px;border-bottom:1px solid var(--line);font-size:12px;vertical-align:top}th{background:#1b2938;color:var(--lime);font-size:10px;text-transform:uppercase;letter-spacing:.1em}tr:last-child td{border-bottom:0}.empty{text-align:center;color:var(--muted);padding:25px}.pill{display:inline-block;padding:3px 8px;border:1px solid #c8f05a55;color:var(--lime);font-size:9px;font-weight:900;letter-spacing:.1em;text-transform:uppercase}.formgrid{display:grid;grid-template-columns:1fr 1fr;gap:13px}.field{display:flex;flex-direction:column;gap:6px}.field.full{grid-column:1/-1}.field label{font-size:10px;color:var(--muted);font-weight:900;text-transform:uppercase;letter-spacing:.12em}.field input,.field select,.field textarea{width:100%;background:#0a1119;border:1px solid var(--line);color:var(--txt);padding:12px;outline:none;border-radius:2px}.field input:focus,.field select:focus,.field textarea:focus{border-color:var(--lime)}.field textarea{min-height:100px;resize:vertical}.form-actions{margin-top:15px;display:flex;gap:10px;align-items:center;flex-wrap:wrap}.notice{border-left:3px solid var(--gold);background:#ffc65c12;padding:13px 16px;color:#d9cdb8;font-size:12px;margin-top:16px}.flash{padding:13px 16px;margin:14px auto;border:1px solid var(--lime);background:#c8f05a12;color:var(--txt)}.flash.err{border-color:var(--red);background:#e4433d12}.admin-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.admin-card h3{margin:0 0 14px;text-transform:uppercase}.admin-card{margin-bottom:18px}.inlineform{display:flex;gap:7px;align-items:center;flex-wrap:wrap}.inlineform select,.inlineform input{background:#0a1119;border:1px solid var(--line);color:var(--txt);padding:8px;max-width:150px}.footer{border-top:1px solid var(--line);padding:28px 0;color:var(--muted);font-size:11px}.footrow{display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap}.footrow b{color:var(--txt);letter-spacing:.15em}
@media(max-width:850px){.navlinks{display:none}.grid{grid-template-columns:1fr}.heading{display:block}.heading p{margin-top:14px}.admin-grid{grid-template-columns:1fr}.stats{grid-template-columns:repeat(2,1fr)}}
@media(max-width:540px){.wrap{width:calc(100% - 26px)}.hero{padding:65px 0 50px}.hero p{font-size:14px}.formgrid{grid-template-columns:1fr}.field.full{grid-column:auto}section{padding:52px 0}.nav{min-height:62px}}
</style></head><body>
<header><div class="wrap nav"><a class="brand" href="#start"><span class="mark">K</span><span>KENOBI<small>MASTER LEAGUE</small></span></a><nav class="navlinks"><a href="#liga">LIGA</a><a href="#meisterschaft">MEISTERSCHAFT</a><a href="#fahrer">FAHRER</a><a href="#anmeldung">ANMELDUNG</a><a href="#protest">PROTEST</a><a href="#regeln">REGELWERK</a></nav><a class="btn" href="#anmeldung">Join the grid</a></div></header>
<?php if($flash): ?><div class="wrap"><div class="flash <?= $flash[1]==='err'?'err':'' ?>"><?=e($flash[0])?></div></div><?php endif; ?>
<main>
<section class="hero" id="start"><div class="wrap"><div class="eyebrow">Project Motor Racing · GT3 · Season 1</div><h1>Race hard.<span>Respect harder.</span></h1><p>Die Kenobi Master League ist deine Bühne für packendes GT3-Simracing. Fahre um Positionen, kämpfe um Punkte und bleib dabei fair. Eine Community. Eine Meisterschaft. Racing auf Augenhöhe.</p><div class="actions"><a class="btn" href="#anmeldung">Jetzt anmelden</a><a class="btn ghost" href="#meisterschaft">Meisterschaft ansehen</a></div><div class="stats" style="max-width:620px;margin-top:40px"><div class="stat"><b>GT3</b><small>Rennklasse</small></div><div class="stat"><b>Season 1</b><small>Regelwerk V1.0</small></div><div class="stat"><b><?=count($drivers)?></b><small>Freigegebene Fahrer</small></div><div class="stat"><b><?=count($events)?></b><small>Renntermine</small></div></div></div></section>
<div class="ticker">KML SEASON 1 ✦ PROJECT MOTOR RACING ✦ GT3 CHAMPIONSHIP ✦ FAIRPLAY FIRST</div>
<section id="liga"><div class="wrap"><div class="heading"><div><div class="kicker">01 / Die Liga</div><h2>Built by racers.<br>Driven by respect.</h2></div><p>Eine Community-Liga von BennyBroKenobi, age_kevin32, age_unomys und scr1ptv. Unser Ziel: eine faire, sportliche Rennplattform für Simracing-Begeisterte.</p></div><div class="grid"><div class="card"><div class="num">01 — COMPETITION</div><h3>GT3 Racing</h3><p>Alle Meisterschaftsrennen werden in der GT3-Klasse von Project Motor Racing ausgetragen.</p></div><div class="card"><div class="num">02 — COMMUNITY</div><h3>Gemeinsam schneller</h3><p>Respektvoller Umgang und gemeinsamer Wettbewerb stehen neben der Pace im Mittelpunkt.</p></div><div class="card"><div class="num">03 — RACE CONTROL</div><h3>Klare Entscheidungen</h3><p>Die Rennleitung prüft Vorfälle anhand des Regelwerks und entscheidet über strittige Situationen.</p></div></div></div></section>
<section class="dark" id="meisterschaft"><div class="wrap"><div class="heading"><div><div class="kicker">02 / Championship</div><h2>Meisterschafts-<br>zentrale.</h2></div><p>Die Wertung basiert auf den durch die Rennleitung veröffentlichten Ergebnissen. Da das vorliegende Regelwerk keine vollständige Punkteverteilung enthält, vergibt die Rennleitung die Punkte beim Eintragen der Ergebnisse.</p></div><div class="tabs"><button class="tab active" data-tab="standings">Fahrerwertung</button><button class="tab" data-tab="calendar">Rennkalender</button><button class="tab" data-tab="results">Ergebnisse</button></div>
<div class="view active" id="standings"><div class="toolbar"><h3>Aktueller Meisterschaftsstand</h3><span class="pill">Season 1</span></div><div class="tablebox"><table><thead><tr><th>Pos.</th><th>Fahrer</th><th>Fahrzeug</th><th>Starts</th><th>Siege</th><th>Punkte</th></tr></thead><tbody>
<?php if(!$standings): ?><tr><td colspan="6" class="empty">Noch keine Wertungsdaten veröffentlicht.</td></tr><?php else: foreach($standings as $i=>$s): ?><tr><td><?=($i+1)?></td><td><?=e($s['driver_name'])?> <span class="pill">#<?=e((string)$s['requested_number'])?></span></td><td><?=e($s['vehicle'])?></td><td><?=$s['starts']?></td><td><?=$s['wins']?></td><td><strong><?= (int)$s['points'] ?></strong></td></tr><?php endforeach; endif; ?>
</tbody></table></div></div>
<div class="view" id="calendar"><div class="toolbar"><h3>Offizieller Rennkalender</h3><span class="pill"><?=count($events)?> Termine</span></div><div class="tablebox"><table><thead><tr><th>Runde</th><th>Datum</th><th>Strecke</th><th>Hinweis</th></tr></thead><tbody><?php if(!$events): ?><tr><td colspan="4" class="empty">Der offizielle Rennkalender wurde noch nicht veröffentlicht.</td></tr><?php else: foreach($events as $ev): ?><tr><td><?= (int)$ev['round_no'] ?></td><td><?=e($ev['event_date'] ? date('d.m.Y',strtotime($ev['event_date'])) : 'TBA')?></td><td><?=e($ev['track'])?></td><td><?=e($ev['notes'])?></td></tr><?php endforeach; endif; ?></tbody></table></div></div>
<div class="view" id="results"><div class="toolbar"><h3>Rennergebnisse</h3><span class="muted">Neueste Runde zuerst</span></div><div class="tablebox"><table><thead><tr><th>Runde / Strecke</th><th>Pos.</th><th>Fahrer</th><th>Status</th><th>Punkte</th><th>Strafe</th></tr></thead><tbody><?php if(!$results): ?><tr><td colspan="6" class="empty">Noch keine Rennergebnisse veröffentlicht.</td></tr><?php else: foreach($results as $r): ?><tr><td>R<?=$r['round_no']?> · <?=e($r['track'])?></td><td><?= $r['position'] ? (int)$r['position'] : '—' ?></td><td><?=e($r['driver_name'])?></td><td><?=e($r['result_status'])?></td><td><?= (int)$r['points'] ?></td><td><?= (int)$r['penalty_seconds'] ?> Sek.</td></tr><?php endforeach; endif; ?></tbody></table></div></div>
</div></section>
<section id="fahrer"><div class="wrap"><div class="heading"><div><div class="kicker">03 / Grid</div><h2>Fahrer &<br>Fahrzeuge.</h2></div><p>Hier erscheinen ausschließlich von der Rennleitung freigegebene Teilnehmer.</p></div><div class="tablebox"><table><thead><tr><th>Startnr.</th><th>Fahrer</th><th>Fahrzeug</th><th>Status</th></tr></thead><tbody><?php if(!$drivers): ?><tr><td colspan="4" class="empty">Noch keine Fahrer freigegeben.</td></tr><?php else: foreach($drivers as $d): ?><tr><td>#<?=e((string)$d['requested_number'])?></td><td><?=e($d['driver_name'])?></td><td><?=e($d['vehicle'])?></td><td><span class="pill">Freigegeben</span></td></tr><?php endforeach; endif; ?></tbody></table></div></div></section>
<section class="dark" id="anmeldung"><div class="wrap"><div class="heading"><div><div class="kicker">04 / Join the grid</div><h2>Dein Cockpit<br>wartet.</h2></div><p>Fahrername, Wunschfahrzeug und Startnummer sind laut §3 des Regelwerks verpflichtend. Startnummern 2 bis 99; die 1 ist dem amtierenden Meister vorbehalten.</p></div><div class="grid" style="grid-template-columns:1.15fr .85fr"><div class="panel"><h3 style="margin-top:0;text-transform:uppercase">Fahrer-Anmeldung</h3><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="register"><div class="formgrid"><div class="field"><label>Fahrername *</label><input name="driver_name" required maxlength="40" autocomplete="nickname"></div><div class="field"><label>Wunsch-Startnummer *</label><input name="start_number" type="number" min="2" max="99" required></div><div class="field full"><label>Wunschfahrzeug *</label><input name="vehicle" required maxlength="80" placeholder="Hersteller und Modell"></div><div class="field full"><label>Kontakt (optional)</label><input name="contact" maxlength="120" placeholder="Discord-Name oder Kontaktmöglichkeit"></div></div><div class="form-actions"><button class="btn" type="submit">Verbindlich anmelden</button></div></form><div class="notice">Die Anmeldung wird zentral gespeichert. Die gewünschte Startnummer wird bis zur Entscheidung der Rennleitung reserviert. Eine Freigabe erfolgt durch die Rennleitung.</div></div><div class="panel"><div class="kicker">So geht's</div><h3>In drei Schritten</h3><ol style="padding-left:19px;color:var(--muted);font-size:13px"><li>Fahrername, Fahrzeug und Nummer eintragen.</li><li>Die Rennleitung prüft die Anmeldung.</li><li>Nach Freigabe erscheinst du im offiziellen Grid.</li></ol><div class="stats" style="grid-template-columns:1fr 1fr;margin-top:20px"><div class="stat"><b>2–99</b><small>Startnummern</small></div><div class="stat"><b>GT3</b><small>Fahrzeugklasse</small></div></div></div></div></div></section>
<section id="protest"><div class="wrap"><div class="heading"><div><div class="kicker">05 / Race Control</div><h2>Vorfall melden.</h2></div><p>Reiche eine sachliche Meldung mit Session, Runde und Beschreibung ein. Die Rennleitung prüft den Vorgang.</p></div><div class="panel"><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="protest"><div class="formgrid"><div class="field"><label>Dein Fahrername *</label><input name="driver_name" required maxlength="40"></div><div class="field"><label>Beteiligter Fahrer</label><input name="opponent" maxlength="40"></div><div class="field"><label>Session *</label><select name="session_name" required><option value="">Bitte wählen</option><option>Training</option><option>Qualifikation</option><option>Rennen</option></select></div><div class="field"><label>Runde / Zeitpunkt</label><input name="lap_time" maxlength="80" placeholder="z. B. Runde 7, Kurve 4"></div><div class="field full"><label>Beschreibung des Vorfalls *</label><textarea name="description" required maxlength="2000" placeholder="Was ist passiert? Bitte neutral und nachvollziehbar beschreiben."></textarea></div></div><div class="form-actions"><button class="btn" type="submit">Meldung an Rennleitung senden</button></div></form><div class="notice">Das Regelwerk Season 1, Version 1.0, nennt noch keine konkrete Protestfrist und keine verbindlichen Vorgaben zu Beweismaterial. Diese Punkte müssen durch die Rennleitung ergänzt werden.</div></div></div></section>
<section class="dark" id="regeln"><div class="wrap"><div class="heading"><div><div class="kicker">06 / Regulations</div><h2>Regeln. Klar.<br>Für alle.</h2></div><p>Offizielles Regelwerk Season 1 · Project Motor Racing GT3 · Stand November 2026 · Version 1.0.</p></div><div class="grid"><div class="card"><div class="num">§2 / FAHRZEUGE</div><h3>GT3 only</h3><p>Fahrzeugwahl bei Anmeldung. Wechsel während der Saison nur nach Absprache und Genehmigung der Rennleitung.</p></div><div class="card"><div class="num">§3 / STARTNUMMERN</div><h3>2 bis 99</h3><p>Die Startnummer 1 ist dem amtierenden Meister vorbehalten. Vergabe nach dem Prinzip „Wer zuerst kommt, fährt zuerst“.</p></div><div class="card"><div class="num">§4 / LIVERIES</div><h3>Dein Design</h3><p>Eigene Lackierungen vor Saisonbeginn einreichen und freigeben lassen. Frontscheibe bleibt unverändert.</p></div><div class="card"><div class="num">§6 / RACE DAY</div><h3>Training · Quali · Rennen</h3><p>Mindestens eine gültige Qualifikationsrunde ist grundsätzlich erforderlich.</p></div><div class="card"><div class="num">§6 / WERTUNG</div><h3>50 % Distanz</h3><p>Mindestens die Hälfte der angesetzten Renndistanz muss absolviert werden. Darunter DNF und 0 Punkte.</p></div><div class="card"><div class="num">§9 / STEWARDS</div><h3>Race Control</h3><p>Die Rennleitung überwacht das Regelwerk und entscheidet über strittige Situationen. Entscheidungen sind verbindlich.</p></div></div><div class="notice">Hinweis: Die offizielle Regelwerk-Datei enthält noch keine vollständige Meisterschafts-Punktetabelle. DNS und DNF sind mit 0 Punkten definiert; gewertete Fahrer erhalten Punkte nach Platzierung. Die Rennleitung muss die konkrete Punktetabelle vor Saisonstart festlegen. Im System werden Punkte deshalb von der Rennleitung eingetragen und nicht automatisch erfunden.</div></div></section>
<section id="verwaltung"><div class="wrap"><div class="heading"><div><div class="kicker">07 / Restricted access</div><h2>Rennleitung<br>Verwaltung.</h2></div><p>Geschützter Bereich für freigegebene Administratoren. Hier werden Anmeldungen, Kalender, Resultate und Proteste verwaltet.</p></div>
<?php if(!logged_in()): ?><div class="panel" style="max-width:520px"><h3>Admin-Login</h3><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="login"><div class="formgrid"><div class="field full"><label>Benutzername</label><input name="username" required autocomplete="username"></div><div class="field full"><label>Passwort</label><input type="password" name="password" required autocomplete="current-password"></div></div><div class="form-actions"><button class="btn" type="submit">Anmelden</button></div></form></div>
<?php else: ?>
<div class="panel" style="margin-bottom:18px"><div class="toolbar"><strong>Angemeldet als <?=e($_SESSION['admin_name'] ?? 'Admin')?></strong><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="logout"><button class="btn ghost" type="submit">Abmelden</button></form></div></div>
<div class="admin-grid"><div class="panel admin-card"><h3>Neue Rennveranstaltung</h3><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="add_event"><div class="formgrid"><div class="field"><label>Runde</label><input type="number" name="round_no" min="1" value="1" required></div><div class="field"><label>Datum</label><input type="date" name="event_date"></div><div class="field full"><label>Strecke</label><input name="track" maxlength="100" required></div><div class="field full"><label>Hinweis</label><input name="event_notes" maxlength="250"></div></div><div class="form-actions"><button class="btn" type="submit">Termin speichern</button></div></form></div>
<div class="panel admin-card"><h3>Ergebnis eintragen / ändern</h3><?php if(!$events || !$drivers): ?><p class="muted">Zuerst mindestens einen Termin und einen freigegebenen Fahrer anlegen.</p><?php else: ?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="add_result"><div class="formgrid"><div class="field full"><label>Rennveranstaltung</label><select name="event_id" required><?php foreach($events as $ev): ?><option value="<?=$ev['id']?>">R<?=$ev['round_no']?> · <?=e($ev['track'])?></option><?php endforeach; ?></select></div><div class="field full"><label>Fahrer</label><select name="driver_id" required><?php foreach($drivers as $d): ?><option value="<?=$d['id']?>">#<?=$d['requested_number']?> · <?=e($d['driver_name'])?></option><?php endforeach; ?></select></div><div class="field"><label>Platzierung</label><input type="number" min="1" name="position" placeholder="z. B. 1"></div><div class="field"><label>Status</label><select name="result_status"><option value="FIN">Gewertet (FIN)</option><option value="DNF">DNF</option><option value="DNS">DNS</option></select></div><div class="field"><label>Punkte (FIN)</label><input type="number" min="0" name="points" value="0"></div><div class="field"><label>Zeitstrafe (Sek.)</label><input type="number" min="0" name="penalty_seconds" value="0"></div><div class="field full"><label>Notiz</label><input name="result_note" maxlength="250"></div></div><div class="notice">Punkte werden manuell gemäß der von der Rennleitung festgelegten offiziellen Tabelle eingetragen. DNF/DNS erhalten automatisch 0 Punkte.</div><div class="form-actions"><button class="btn" type="submit">Ergebnis speichern</button></div></form><?php endif; ?></div></div>
<div class="panel admin-card"><h3>Offene Fahrer-Anmeldungen (<?=count($pending)?>)</h3><div class="tablebox"><table><thead><tr><th>Fahrer</th><th>Nummer</th><th>Fahrzeug</th><th>Kontakt</th><th>Aktion</th></tr></thead><tbody><?php if(!$pending): ?><tr><td colspan="5" class="empty">Keine offenen Anmeldungen.</td></tr><?php else: foreach($pending as $p): ?><tr><td><?=e($p['driver_name'])?></td><td>#<?=e((string)$p['requested_number'])?></td><td><?=e($p['vehicle'])?></td><td><?=e($p['contact'])?></td><td><div class="inlineform"><?php foreach(['approved'=>'Freigeben','rejected'=>'Ablehnen'] as $st=>$label): ?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="registration_status"><input type="hidden" name="id" value="<?=$p['id']?>"><input type="hidden" name="status" value="<?=$st?>"><button class="btn <?=$st==='rejected'?'red':''?>" type="submit"><?=$label?></button></form><?php endforeach; ?></div></td></tr><?php endforeach; endif; ?></tbody></table></div></div>
<div class="panel admin-card"><h3>Proteste & Vorfallmeldungen (<?=count($protests)?>)</h3><div class="tablebox"><table><thead><tr><th>Eingang</th><th>Fahrer / Gegner</th><th>Session</th><th>Vorfall</th><th>Status / Aktion</th></tr></thead><tbody><?php if(!$protests): ?><tr><td colspan="5" class="empty">Noch keine Meldungen eingegangen.</td></tr><?php else: foreach($protests as $p): ?><tr><td><?=e(date('d.m.Y H:i',strtotime($p['created_at'])))?></td><td><?=e($p['driver_name'])?><br><span class="muted"><?=e($p['opponent'])?></span></td><td><?=e($p['session_name'])?><br><?=e($p['lap_time'])?></td><td><?=nl2br(e($p['description']))?></td><td><form method="post" class="inlineform"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="protest_status"><input type="hidden" name="id" value="<?=$p['id']?>"><select name="status"><option value="new" <?=$p['status']==='new'?'selected':''?>>Neu</option><option value="reviewing" <?=$p['status']==='reviewing'?'selected':''?>>In Prüfung</option><option value="decided" <?=$p['status']==='decided'?'selected':''?>>Entschieden</option><option value="closed" <?=$p['status']==='closed'?'selected':''?>>Abgeschlossen</option></select><button class="btn" type="submit">Speichern</button></form></td></tr><?php endforeach; endif; ?></tbody></table></div></div>
<?php endif; ?></div></section>
</main><footer class="footer"><div class="wrap footrow"><b>KENOBI MASTER LEAGUE</b><span>Project Motor Racing · GT3 · Season 1</span><span>Fairplay first.</span></div></footer>
<script>
document.querySelectorAll('[data-tab]').forEach(btn=>btn.addEventListener('click',()=>{document.querySelectorAll('.tab').forEach(x=>x.classList.remove('active'));document.querySelectorAll('.view').forEach(x=>x.classList.remove('active'));btn.classList.add('active');document.getElementById(btn.dataset.tab).classList.add('active')}));
</script></body></html>
