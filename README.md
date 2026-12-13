# EmergencyContacts

Webanwendung, mit der Teilnehmende eines Events bzw. Vereinsmitglieder bei der Anmeldung Notfallkontakte und medizinische Informationen hinterlegen. Das Organisationsteam kann im Notfall darauf zugreifen – jeder Zugriff wird protokolliert und der betroffenen Person per E-Mail gemeldet. Umgesetzt in PHP (≥ 8.1) und SQLite, ohne externe Abhängigkeiten. Sprachen: DE, EN, FR, IT.

## Funktionen

- **Anmeldung anonym oder mit Konto**: Ohne Konto gibt es einen persönlichen Link zum Ändern/Löschen. Mit Konto werden die Angaben gespeichert und bei weiteren Events vorausgefüllt.
- **Events organisieren** (Login nötig): Event mit Anmeldelink, Team-Mitglieder (bestehende Konten) hinzufügen, Zugriffsdauer nach Event-Ende pro Event konfigurierbar (0–90 Tage).
- **Vollständigkeitsübersicht**: Das Team sieht pro Person nur, ob ein Notfallkontakt erfasst ist, über welche Wege (Telefon/E-Mail) dieser erreichbar ist und ob medizinische Angaben gemacht wurden (angegeben / keine relevanten / nicht ausgefüllt) – nicht die Inhalte.
- **Notfallzugriff**: Einzelperson oder Notfallliste aller Teilnehmenden, mit Pflicht-Begründung und Bestätigung. Jeder Zugriff wird protokolliert (für Team und Teilnehmende sichtbar) und an die von der Person angegebene Benachrichtigungsadresse gemeldet.
- **Aufbewahrung**: Nach Ablauf der Zugriffsfrist erlischt der Team-Zugriff; anonyme Anmeldungen (inkl. Protokolleinträge) werden gelöscht. Anmeldungen mit Konto bleiben im Konto. Die Bereinigung läuft stündlich bei Aufrufen und kann zusätzlich per `php cli/cleanup.php` geplant werden.
- **Passwort vergessen**: Auf der Anmeldeseite fordern Benutzer einen einmaligen Link per E-Mail an (60 Minuten gültig, höchstens 3 pro Stunde, gespeichert nur als Hash). Die Antwort verrät nicht, ob ein Konto existiert. Nach dem Ändern werden alle Sitzungen abgemeldet, und die Person erhält eine Bestätigung.
- **Registrierung mit Bestätigung**: Neue Konten werden erst über einen Link per E-Mail aktiv (48 Stunden gültig). Die Antwort ist immer dieselbe, auch wenn zur Adresse schon ein Konto besteht; diese Person erhält stattdessen einen Hinweis per E-Mail. Nie bestätigte Konten werden nach 7 Tagen gelöscht. Nur das erste Konto einer Installation (Admin) ist sofort aktiv.
- **Sicherheit**: Personendaten AES-256-GCM-verschlüsselt in der DB, Passwörter mit `password_hash`, CSRF-Schutz, restriktive CSP, `data/` und `app/` über `web.config`/`.htaccess` gesperrt. Dazu:
  - Login-Drosselung: nach 10 Fehlversuchen pro Konto bzw. 30 pro IP-Adresse innert 15 Minuten wird das Passwort 15 Minuten lang nicht mehr geprüft.
  - Drosselung pro IP-Adresse und Stunde: 10 anonyme Anmeldungen, 10 Registrierungen, 20 Anfragen „Passwort vergessen“; Bestätigungs- und Hinweismails höchstens 3 pro Stunde und Adresse.
  - „Passwort vergessen“ und Registrierung antworten mit fester Dauer (ca. 2 Sekunden), damit die Antwortzeit nicht verrät, ob ein Konto existiert.
  - Links in E-Mails verwenden nur die eingestellte **Adresse der Website**, nie den Host der Anfrage (Schutz vor gefälschten Host-Headern). Ist keine eingestellt, werden keine E-Mails mit Links verschickt, und Admins sehen einen Hinweis.
  - Abmeldung nach 2 Stunden ohne Aktivität, spätestens nach 12 Stunden.
  - Bei `env = prod`: Weiterleitung auf HTTPS, HSTS-Header und Cookies nur über HTTPS.

## Für den Verein personalisieren

Unter **Verein verwalten** (nur für Admins) pflegt der Verein:

- Name, Logo (PNG/JPG/WebP, max. 1 MB), Vereinsfarbe, Kontakt-E-Mail und Website
- angebotene Sprachen, Standardsprache und Standard-Zugriffsdauer für neue Events
- Titel und Begrüssungstext der Startseite pro Sprache
- Impressum und Datenschutzerklärung (pro Sprache), im Footer verlinkt
- Adresse der Website (für Links in E-Mails)
- **E-Mail-Versand**: Versandart (SMTP-Server, PHP `mail()` oder nur im Postausgang ablegen), Absenderadresse und -name, Antwortadresse, SMTP-Server/Port/Verschlüsselung/Benutzer/Passwort (verschlüsselt gespeichert) – mit Knopf für eine Testmail

In `config.php` bleibt nur, was der Server vor dem Start braucht: Betriebsmodus (`env`), Datenverzeichnis und Schlüssel. Die Mailwerte dort gelten nur als Startwerte.

Der Vereinsname erscheint auch als Absender und in der Signatur der E-Mails. Notfall- und Lösch-Elemente bleiben unabhängig von der Vereinsfarbe rot.

**Rollen:** *Mitglied* (eigene Anmeldungen), *Organisator:in* (darf Events anlegen), *Admin* (zusätzlich Einstellungen und Rollen). Jede Person kann ein Konto erstellen; Organisator:innen werden unter **Benutzer & Rollen** freigegeben. Ein Klick auf den Namen öffnet die Detailseite eines Kontos. Dort können Admins:

- **Passwort neu setzen** (erzeugt oder selbst gewählt, optional per E-Mail): Die Person wird auf allen Geräten abgemeldet und muss das Passwort bei der nächsten Anmeldung ändern.
- **Datenschutzauskunft** nach Art. 25 DSG erstellen, als Druckansicht, als PDF-Download (ohne externe Bibliothek erzeugt) oder als JSON, in der Sprache der Person: Kontodaten, Profil, Anmeldungen mit Notfall- und Gesundheitsangaben, Zugriffsprotokolle, Team-Mitgliedschaften, Admin-Aktionen sowie Zweck, Empfänger und Aufbewahrung. Weil der Admin dabei alle Angaben sieht, wird das wie ein Notfallzugriff behandelt: Die Person erhält eine E-Mail (an Konto-Adresse und gewählte Benachrichtigungsadressen), und der Zugriff erscheint im Protokoll ihrer Anmeldungen.
- **Konto löschen**: Anmeldungen an laufenden Events bleiben anonym bis zum Ablauf der Zugriffsfrist bestehen, offene Events der Person gehen an den löschenden Admin über.

Passwort setzen und Auskunft erstellen verlangen das eigene Admin-Passwort. Alle Admin-Aktionen (auch Rollenänderungen und Löschungen) werden im Admin-Protokoll festgehalten. Das erste Konto einer neuen Installation wird automatisch Admin. Rollen lassen sich auch auf dem Server setzen:

```bash
php cli/users.php list
```

```bash
php cli/users.php role vorstand@example.ch admin
```

```bash
php cli/users.php password vorstand@example.ch
```

## Struktur

```
src/                 Web-Root (wird deployt)
  index.php          Front-Controller (Routing über ?r=…)
  app/               Logik, Views, Sprachdateien (nicht öffentlich)
  assets/            CSS, JS, Icon
  cli/cleanup.php    Aufbewahrung manuell/geplant ausführen
  cli/users.php      Benutzer auflisten, Rollen setzen
  config.sample.php  Vorlage für config.php
  data/              SQLite-DB, Schlüssel, Sessions, Mail-Ablage (zur Laufzeit erzeugt)
tests/run.php        Unit-Tests (php tests/run.php)
tests/smoke.ps1      End-to-End-Test über HTTP
deploy.ps1           Deployment auf den lokalen IIS
```

## Lokal entwickeln

```bash
php -S 127.0.0.1:8765 -t src
```

Tests:

```bash
php tests/run.php
```

```bash
powershell -ExecutionPolicy Bypass -File tests/smoke.ps1 -BaseUrl http://127.0.0.1:8765 -AdminEmail <admin> -AdminPassword <passwort>
```

## Deployment (IIS)

In einer PowerShell **als Administrator**:

```bash
powershell -ExecutionPolicy Bypass -File deploy.ps1
```

Standardziel ist `C:\inetpub\emergencycontactsdev` (DEV, erreichbar unter http://localhost:8081). Das Skript spiegelt `src/`, lässt `data/` und `config.php` auf dem Ziel unverändert, legt beim ersten Mal `config.php` an und gibt `IIS_IUSRS`/`IUSR` Schreibrechte auf `data/`.

`deploy.ps1` legt eine neue `config.php` mit `env = prod` an (HTTPS-Pflicht). Für eine neue Testinstallation ohne HTTPS `-Env dev` angeben; eine bestehende `config.php` wird nie geändert.

Bei der Versandart „ablegen“ werden E-Mails nicht versendet, sondern unter `data/mail` abgelegt und im **Postausgang** (`index.php?r=dev/mail`) angezeigt – nur für Admins, weil er Passwort-Links anderer Konten enthält. Für echten Versand unter **Verein verwalten → E-Mail-Versand** den SMTP-Server eintragen und mit der Testmail prüfen.

**Wichtig:** `data/secret.key` verschlüsselt alle Personendaten – ohne diese Datei sind die Daten nicht lesbar. Liegt der Schlüssel neben der Datenbank in `data/`, enthält jedes Backup von `data/` alles zum Entschlüsseln. Für Produktion den Schlüssel deshalb aus `data/` herausnehmen und separat sichern – Admins sehen sonst bei `env = prod` eine Warnung:

1. Inhalt von `data/secret.key` als `'secret_key' => '…'` in `config.php` eintragen, **oder** als Umgebungsvariable `EC_SECRET_KEY` setzen (z. B. im IIS-Manager unter FastCGI-Einstellungen → Umgebungsvariablen).
2. Prüfen, dass die App die Daten weiterhin lesen kann, dann `data/secret.key` löschen.
3. Den Schlüssel getrennt von den Datenbank-Backups aufbewahren (z. B. im Passwort-Manager des Vorstands).

Nach der Installation unter **Verein verwalten** die **Adresse der Website** speichern (vorausgefüllt) – ohne sie gehen keine E-Mails mit Links hinaus.
