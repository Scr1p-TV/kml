KENOBI MASTER LEAGUE – STRATO INSTALLATION
==========================================

INHALT
- index.php       Öffentliche Website + zentrale Liga-Datenbank + Rennleitungsbereich
- install.php     Einmaliger Installationsassistent für MySQL und Adminzugang
- .htaccess       Verzeichnis-/Konfigurationsschutz (Apache)
- schema.sql      Dokumentation der Datenbanktabellen

VORAUSSETZUNGEN
- STRATO Webhosting mit PHP (empfohlen PHP 8.1 oder neuer)
- MySQL/MariaDB-Datenbank
- PHP-Erweiterungen PDO und pdo_mysql
- HTTPS für die Domain aktivieren

INSTALLATION
1. Im STRATO Kunden-Login eine MySQL-Datenbank anlegen.
2. Datenbankserver/Host, Datenbankname, Benutzername und Passwort bereithalten.
3. ZIP lokal entpacken.
4. Alle vier Dateien (index.php, install.php, .htaccess, schema.sql) in das Web-Hauptverzeichnis deiner Domain hochladen.
   Häufig heißt es / oder /htdocs – maßgeblich ist das für die Domain konfigurierte Zielverzeichnis.
5. Im Browser https://DEINE-DOMAIN/install.php öffnen.
6. MySQL-Daten und einen Admin-Benutzernamen eintragen. Das Admin-Passwort muss mindestens 14 Zeichen lang sein.
7. Nach erfolgreicher Installation UNBEDINGT install.php vom Webspace löschen.
8. Danach https://DEINE-DOMAIN/ öffnen und unten den Bereich „Rennleitung Verwaltung“ aufrufen.

FUNKTIONEN
ÖFFENTLICH:
- Fahrer-Anmeldung mit Fahrername, Fahrzeug, Wunsch-Startnummer (2–99) und optionalem Kontakt
- Startnummern werden zentral reserviert; doppelte Nummern werden technisch verhindert
- Freigegebene Fahrer-/Fahrzeugübersicht
- Rennkalender
- Ergebnisse und automatisch summierte Meisterschaftstabelle
- Protest-/Vorfallmeldung an die zentrale Datenbank

RENNLEITUNG:
- Admin-Login mit Passwort-Hash
- Anmeldungen freigeben oder ablehnen (bei Ablehnung wird die Nummer wieder freigegeben)
- Renntermine eintragen
- Rennergebnisse eintragen oder aktualisieren
- Status FIN / DNF / DNS
- Punkte und Zeitstrafen eintragen
- Proteste einsehen und Status aktualisieren

WICHTIGE REGELWERK-HINWEISE
Die Umsetzung orientiert sich am bereitgestellten „Kenobi Master League Regelwerk Season 1“, Version 1.0, Stand November 2026:
- GT3-Klasse
- Startnummern 2–99; #1 dem amtierenden Meister vorbehalten
- Training, Qualifikation, Rennen
- Mindestens 50 % Renndistanz für Wertung; sonst DNF
- DNS und DNF = 0 Punkte
- Die vollständige Punkteverteilung ist im Regelwerk noch nicht enthalten. Deshalb werden Punkte im Adminbereich durch die Rennleitung eingetragen und nicht automatisch erfunden.
- Das Regelwerk nennt noch keine verbindliche Protestfrist oder detaillierte Beweisregeln.

SICHERHEIT / BETRIEB
- Nach Installation install.php löschen.
- HTTPS aktivieren und Admin-Passwort sicher aufbewahren.
- Regelmäßige Datenbank-Backups im STRATO Kundenbereich erstellen.
- Adminzugang nicht teilen. Für weitere Admins sollte später eine Benutzerverwaltung ergänzt werden.
- Die Website speichert Fahrer-Kontaktdaten und Protesttexte. Datenschutz/Impressum/Datenschutzhinweise müssen vor öffentlichem Betrieb ergänzt werden.
- Dieses Paket enthält keine E-Mail-Benachrichtigungen. Neue Anmeldungen und Proteste erscheinen zentral im Adminbereich.
- Ergebnisse und Wertungen werden erst öffentlich angezeigt, nachdem die Rennleitung sie eingetragen hat.

FEHLERHILFE
- „could not find driver“ / Datenbankfehler: Prüfen, ob DB-Host, DB-Name, Benutzer und Passwort exakt stimmen.
- „could not find driver“ kann auch auftreten, wenn pdo_mysql im STRATO PHP-Profil nicht aktiv ist.
- Bei 500-Fehler: PHP-Version und Fehlerprotokoll im STRATO Kunden-Login prüfen.
- Wenn .htaccess einen 500-Fehler auslöst, ist möglicherweise die Apache-Konfiguration anders. STRATO Support bzw. Hosting-Fehlerprotokoll prüfen, nicht den Schutz von config.php entfernen.

Hinweis: Die Anwendung ist für eine übliche STRATO PHP/MySQL-Umgebung vorbereitet, kann aber nicht ohne Zugriff auf deinen STRATO-Tarif live getestet werden.
