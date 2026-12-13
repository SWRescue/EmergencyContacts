<?php
declare(strict_types=1);

/*
 * Einfache Tests ohne Abhängigkeiten:  php tests/run.php
 */

$tmp = sys_get_temp_dir() . '/ec-test-' . bin2hex(random_bytes(4));
mkdir($tmp);
putenv('EC_DATA_DIR=' . $tmp);
require dirname(__DIR__) . '/src/app/bootstrap.php';

$failures = 0;
$count = 0;
function check(string $name, bool $cond): void
{
    global $failures, $count;
    $count++;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$cond) {
        $failures++;
    }
}

echo "Übersetzungen\n";
$de = require dirname(__DIR__) . '/src/app/lang/de.php';
foreach (['en', 'fr', 'it'] as $l) {
    $other = require dirname(__DIR__) . "/src/app/lang/$l.php";
    $missing = array_diff(array_keys($de), array_keys($other));
    $extra = array_diff(array_keys($other), array_keys($de));
    check("$l hat alle Schlüssel" . ($missing ? ' (fehlt: ' . implode(', ', $missing) . ')' : ''), !$missing);
    check("$l hat keine überzähligen Schlüssel" . ($extra ? ' (' . implode(', ', $extra) . ')' : ''), !$extra);
}
// Alle in Code verwendeten Schlüssel existieren
$used = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/src')) as $f) {
    if ($f->getExtension() === 'php' && !str_contains($f->getPathname(), DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR)) {
        preg_match_all("/\\bt(?:_lang)?\\((?:\\\$\\w+,\\s*)?'([a-z0-9_.]*[a-z0-9_])'/", (string)file_get_contents($f->getPathname()), $m);
        foreach ($m[1] as $k) {
            $used[$k] = true;
        }
    }
}
$unknown = array_diff(array_keys($used), array_keys($de));
check('alle verwendeten Schlüssel existieren' . ($unknown ? ' (' . implode(', ', $unknown) . ')' : ''), !$unknown);

echo "Verschlüsselung\n";
$blob = encrypt_data(['a' => 'Ärztin', 'n' => 1]);
check('Roundtrip', decrypt_data($blob) === ['a' => 'Ärztin', 'n' => 1]);
check('Klartext nicht im Chiffrat', !str_contains($blob, 'rztin'));
$tampered = substr($blob, 0, -4) . (substr($blob, -4) === 'AAAA' ? 'BBBB' : 'AAAA');
check('Manipulation wird erkannt', decrypt_data($tampered) === []);

echo "Validierung & Vollständigkeit\n";
$p = empty_participant();
$errs = validate_participant($p);
check('Leeres Formular hat Fehler', isset($errs['first_name'], $errs['notify_email'], $errs['contacts']));
$p['first_name'] = 'Anna';
$p['last_name'] = 'Muster';
$p['notify_email'] = 'anna@example.ch';
$p['contacts'][0] = ['name' => 'Beat', 'relation' => 'Vater', 'phone' => '+41 79 000 00 00', 'email' => ''];
check('Gültige Minimalangaben', validate_participant($p) === []);
$s = contact_summary($p);
check('Kontakt erkannt, Methode Telefon', $s['has_contact'] && $s['methods'] === 'phone');
check('Medizinisch fehlt', $s['medical_status'] === 'missing');
$p['no_medical'] = true;
check('Medizinisch: keine relevanten', contact_summary($p)['medical_status'] === 'none');
$p['allergies'] = 'Penicillin';
check('Medizinisch angegeben', contact_summary($p)['medical_status'] === 'provided');
$p['contacts'][1] = ['name' => 'Carla', 'relation' => '', 'phone' => '', 'email' => 'nope'];
$errs = validate_participant($p);
check('Ungültige Kontakt-E-Mail', isset($errs['contacts.1.email']));

echo "Events, Notfallzugriff, Aufbewahrung\n";
$owner = create_user('orga@example.ch', 'Olga Orga', 'sehrgeheim123', 'de');
check('Login korrekt', attempt_login('ORGA@example.ch', 'sehrgeheim123') !== null);
check('Login falsch', attempt_login('orga@example.ch', 'falsch') === null);

$evId = create_event($owner, ['title' => 'Sommerlauf', 'description' => '', 'location' => 'Bern',
    'starts_on' => '2026-06-01', 'ends_on' => '2026-06-02', 'retention_days' => 5]);
$event = find_event($evId);
check('Owner im Team', team_role($evId, $owner) === 'owner');
check('Zugriff bis', access_until($event) === '2026-06-07');
check('Zugriff aktiv am letzten Tag', event_access_active($event, '2026-06-07'));
check('Zugriff abgelaufen danach', !event_access_active($event, '2026-06-08'));

$anon = registration_save($event, $p, null);
$member = create_user('teil@example.ch', 'Tina Teil', 'sehrgeheim123', 'fr');
$acc = registration_save($event, $p, $member);
check('Daten in DB verschlüsselt', !str_contains($anon['data_enc'], 'Penicillin'));
check('Flags gespeichert', (int)$anon['has_contact'] === 1 && $anon['medical_status'] === 'provided');

echo "Links in E-Mails (Host-Header)\n";
$_SERVER['HTTP_HOST'] = 'evil.example';
$_SERVER['SCRIPT_NAME'] = '/index.php';
check('Ohne Adresse der Website: Platzhalter statt Host der Anfrage', !str_contains(mail_url('reset', ['t' => 'x']), 'evil.example') && str_starts_with(mail_url('reset'), MAIL_LINK_MISSING));
$n0 = count(glob($tmp . '/mail/*.json'));
check('Mail mit Link ohne Adresse wird nicht verschickt', !send_mail('anna@example.ch', 'x', 'Link: ' . mail_url('reset', ['t' => 'x'])) && str_contains(mail_last_error(), 'Adresse') && count(glob($tmp . '/mail/*.json')) === $n0);
check('Mail ohne Link geht trotzdem', send_mail('anna@example.ch', 'x', 'ohne Link'));
check('Admin-Hinweis ohne Adresse', count(admin_warnings()) === 1 && admin_warnings()[0]['link'] === 'index.php?r=admin#base_url');
check('Anzeige auf der Seite nutzt erkannte Adresse', absolute_url('reg') === 'http://evil.example/index.php?r=reg');
setting_set('base_url', 'https://notfall.example.ch');
check('Mit Adresse: Links nur auf eingestellte Adresse', mail_url('reset', ['t' => 'x']) === 'https://notfall.example.ch/index.php?r=reset&t=x' && admin_warnings() === []);
check('Anzeige bevorzugt eingestellte Adresse', absolute_url('reg') === 'https://notfall.example.ch/index.php?r=reg');
$_SERVER['HTTP_HOST'] = 'localhost';
$mailsBefore = count(glob($tmp . '/mail/*.json'));
$data = emergency_access($event, $anon, db_one('SELECT * FROM users WHERE id = ?', [$owner]), 'Sturz bei Posten 3');
check('Notfalldaten entschlüsselt', $data['allergies'] === 'Penicillin');
$log = access_log_for_registration((int)$anon['id']);
check('Zugriff protokolliert', count($log) === 1 && $log[0]['reason'] === 'Sturz bei Posten 3');
$mails = glob($tmp . '/mail/*.json');
check('Benachrichtigung erzeugt', count($mails) === $mailsBefore + 1);
// Mails derselben Sekunde haben keine feste Reihenfolge: die Benachrichtigung über den Inhalt suchen
$notices = array_values(array_filter(array_map(fn($f) => json_decode((string)file_get_contents($f), true), $mails), fn($mm) => str_contains($mm['body'], 'Sturz bei Posten 3')));
check('Benachrichtigung an notify_email', count($notices) === 1 && $notices[0]['to'] === 'anna@example.ch');
emergency_access($event, $acc, db_one('SELECT * FROM users WHERE id = ?', [$owner]), 'Test Sprache');
$subjects = array_map(fn($f) => json_decode((string)file_get_contents($f), true)['subject'], glob($tmp . '/mail/*.json'));
check('Benachrichtigung in Sprache des Kontos (fr)', count(array_filter($subjects, fn($s) => str_starts_with($s, 'Accès d’urgence'))) === 1);

$r = run_retention('2026-06-07');
check('Vor Ablauf nichts gelöscht', $r['deleted'] === 0 && find_registration_by_token($anon['edit_token']) !== null);
$r = run_retention('2026-06-08');
check('Nach Ablauf anonyme Anmeldung gelöscht', $r['deleted'] === 1 && find_registration_by_token($anon['edit_token']) === null);
check('Protokoll der anonymen Anmeldung gelöscht', (int)db_one('SELECT COUNT(*) c FROM access_log WHERE participant_label = ? AND registration_id IS NULL', ['Anna Muster'])['c'] === 0);
check('Anmeldung mit Konto bleibt', find_registration_by_token($acc['edit_token']) !== null);
check('Event abgeschlossen, kein Zugriff', !event_access_active(find_event($evId)));

echo "Rollen\n";
$orgaUser = db_one('SELECT * FROM users WHERE id = ?', [$owner]);
$memberUser = db_one('SELECT * FROM users WHERE id = ?', [$member]);
check('Erstes Konto ist Admin', $orgaUser['role'] === 'admin' && is_admin($orgaUser));
check('Weitere Konten sind Mitglieder', $memberUser['role'] === 'user' && !can_organize($memberUser));
db_exec("UPDATE users SET role = 'organizer' WHERE id = ?", [$member]);
$memberUser = db_one('SELECT * FROM users WHERE id = ?', [$member]);
check('Organisator:in darf Events anlegen, ist aber kein Admin', can_organize($memberUser) && !is_admin($memberUser));

echo "Konto löschen durch Admin\n";
$leaver = create_user('weg@example.ch', 'Willi Weg', 'sehrgeheim123', 'de');
$futureId = create_event($leaver, ['title' => 'Herbstlauf', 'description' => '', 'location' => 'Thun',
    'starts_on' => date('Y-m-d', strtotime('+30 days')), 'ends_on' => date('Y-m-d', strtotime('+30 days')), 'retention_days' => 3]);
$oldReg = registration_save(find_event($evId), $p, $leaver);      // Event abgeschlossen
$openReg = registration_save(find_event($futureId), $p, $leaver); // Event offen
$threw = false;
try { delete_user_account($leaver); } catch (RuntimeException $e) { $threw = true; }
check('Ohne Übernahme kein Löschen mit offenen Events', $threw && find_user_by_email('weg@example.ch') !== null);
delete_user_account($leaver, $owner);
check('Konto gelöscht', find_user_by_email('weg@example.ch') === null);
check('Offenes Event an Admin übertragen', (int)find_event($futureId)['owner_id'] === $owner && team_role($futureId, $owner) === 'owner');
check('Anmeldung an abgeschlossenem Event gelöscht', find_registration_by_token($oldReg['edit_token']) === null);
$kept = find_registration_by_token($openReg['edit_token']);
check('Anmeldung an offenem Event bleibt anonym', $kept !== null && $kept['user_id'] === null);

echo "Admin: Passwort setzen und Datenschutzauskunft\n";
$pw = generate_password();
check('Erzeugtes Passwort', strlen($pw) === 16 && !preg_match('/[0O1lI]/', $pw) && password_problem($pw) === null);
$before = (int)db_one('SELECT session_version FROM users WHERE id = ?', [$member])['session_version'];
set_user_password($member, 'NeuesPasswort1', true);
$m = db_one('SELECT * FROM users WHERE id = ?', [$member]);
check('Neues Passwort gilt, altes nicht', attempt_login('teil@example.ch', 'NeuesPasswort1') !== null && attempt_login('teil@example.ch', 'sehrgeheim123') === null);
check('Passwortwechsel erzwungen', (int)$m['must_change_password'] === 1);
check('Alte Sitzungen ungültig', (int)$m['session_version'] === $before + 1);
$_SESSION = ['user_id' => $member, 'sv' => $before];
check('Sitzung mit alter Version abgemeldet', current_user() === null && !isset($_SESSION['user_id']));
$_SESSION = [];

$adminUser = db_one('SELECT * FROM users WHERE id = ?', [$owner]);
admin_log($adminUser, $m, 'password_reset');
check('Admin-Aktion protokolliert', count(admin_log_for_user($member)) === 1 && admin_log_for_user($member)[0]['admin_name'] === 'Olga Orga');
$x = user_data_extract($member);
check('Auskunft: Kontodaten', $x['account']['email'] === 'teil@example.ch' && !isset($x['account']['password_hash']));
check('Auskunft: Anmeldung entschlüsselt', count($x['registrations']) === 1 && $x['registrations'][0]['data']['allergies'] === 'Penicillin');
check('Auskunft: Zugriffsprotokoll', count($x['registrations'][0]['access_log']) === 1 && $x['registrations'][0]['access_log'][0]['reason'] === 'Test Sprache');
check('Auskunft: Admin-Aktionen', count($x['admin_actions']) === 1 && $x['admin_actions'][0]['action'] === 'password_reset');
check('Auskunft: Verantwortliche Stelle', $x['controller']['name'] === club_name());
check('Auskunft als JSON', json_decode(json_encode($x, JSON_UNESCAPED_UNICODE), true) === $x);
$xo = user_data_extract($owner);
$json = json_encode($xo, JSON_UNESCAPED_UNICODE);
check('Auskunft: eigene Notfallzugriffe ohne Namen Betroffener', count($xo['emergency_accesses_as_team_member']) >= 1 && !str_contains($json, 'Anna') && !str_contains($json, 'Penicillin'));
check('Auskunft: Team-Mitgliedschaft', count(array_filter($xo['team_memberships'], fn($t) => $t['role'] === 'owner')) >= 1);
check('Auskunft für unbekanntes Konto', user_data_extract(999999) === null);
$lang = 'fr';
$target = $m;
ob_start();
include __DIR__ . '/../src/app/views/admin_extract.php';
$html = ob_get_clean();
check('Druckansicht in Sprache der Person', str_contains($html, 'Renseignements sur les données personnelles') && str_contains($html, 'Penicillin') && str_contains($html, 'Test Sprache'));
check('Druckansicht maskiert HTML', !str_contains($html, '<script'));

echo "Auskunft: Benachrichtigung und PDF\n";
$logsBefore = (int)db_one('SELECT COUNT(*) c FROM access_log WHERE registration_id = ?', [$acc['id']])['c'];
$mailCount = count(glob($tmp . '/mail/*.json'));
check('Benachrichtigungsadressen ohne Duplikate', extract_notify_addresses($x) === ['teil@example.ch', 'anna@example.ch']);
$sent = notify_data_extract($adminUser, $m);
$newMails = array_map(fn($f) => json_decode((string)file_get_contents($f), true), array_slice(glob($tmp . '/mail/*.json'), 0));
$extractMails = array_values(array_filter($newMails, fn($mm) => str_contains($mm['subject'], 'consultées')));
check('Person benachrichtigt (alle Adressen, ihre Sprache)', $sent === 2 && count(glob($tmp . '/mail/*.json')) === $mailCount + 2 && count($extractMails) === 2);
check('Mail nennt Admin', str_contains($extractMails[0]['body'], 'Olga Orga'));
$logsAfter = db_all('SELECT * FROM access_log WHERE registration_id = ? ORDER BY id DESC', [$acc['id']]);
check('Zugriff bei der Anmeldung protokolliert', count($logsAfter) === $logsBefore + 1 && $logsAfter[0]['reason'] === 'Renseignements sur les données par un admin' && (int)$logsAfter[0]['notified'] === 1);

$ref = new ReflectionClassConstant('SimplePdf', 'WIDTHS');
check('Zeichenbreiten vollständig', count($ref->getValue()['F1']) === 95 && count($ref->getValue()['F2']) === 95);
$x = user_data_extract($member);
$pdf = user_extract_pdf($x, 'de');
check('PDF-Grundstruktur', str_starts_with($pdf, '%PDF-1.4') && str_ends_with(rtrim($pdf), '%%EOF'));
preg_match('/startxref\n(\d+)\n/', $pdf, $mm);
check('PDF-Querverweis zeigt auf xref', substr($pdf, (int)$mm[1], 4) === 'xref');
preg_match_all('/^(\d+) 0 obj$/m', $pdf, $objs, PREG_OFFSET_CAPTURE);
preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $offs);
$okOffsets = count($objs[1]) === count($offs[1]);
foreach ($objs[1] as $i => $o) {
    $okOffsets = $okOffsets && (int)$offs[1][(int)$o[0] - 1] === $o[1];
}
check('PDF-Objekt-Offsets stimmen', $okOffsets);
$plain = '';
preg_match_all('/\nstream\n(.*?)\nendstream/s', $pdf, $streams);
foreach ($streams[1] as $raw) {
    $plain .= function_exists('gzuncompress') ? (@gzuncompress($raw) ?: $raw) : $raw;
}
check('PDF enthält Angaben', str_contains($plain, 'Penicillin') && str_contains($plain, '(Auskunft '));
check('PDF: Umlaute als WinAnsi', str_contains($plain, mb_convert_encoding('Persönliche Angaben', 'Windows-1252', 'UTF-8')));
$big = new SimplePdf('Test');
for ($i = 0; $i < 200; $i++) { $big->text("Zeile $i mit (Klammern) und Backslash \\ – äöü"); }
$bigPdf = $big->output('Test');
check('PDF: automatischer Seitenumbruch', preg_match('/\/Count (\d+)/', $bigPdf, $c) && (int)$c[1] >= 3);
check('Dateiname ohne Sonderzeichen', extract_filename(['name' => 'Zoë Müller-Ägerter'], 'pdf') === 'datenauskunft-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(@iconv('UTF-8', 'ASCII//TRANSLIT', 'Zoë Müller-Ägerter'))), '-') . '-' . date('Y-m-d') . '.pdf'
    && preg_match('/^datenauskunft-[a-z0-9-]+-\d{4}-\d{2}-\d{2}\.pdf$/', extract_filename(['name' => 'Zoë Müller-Ägerter'], 'pdf')));

echo "Passwort vergessen\n";
$resetMails = function () use ($tmp): array {
    $all = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob($tmp . '/mail/*.json'));
    return array_values(array_filter($all, fn($mm) => $mm['to'] === 'teil@example.ch' && str_contains($mm['subject'], 'Réinitialiser')));
};
$tokenFrom = fn(array $mail): string => preg_match('/[?&]t=([A-Za-z0-9_-]+)/', $mail['body'], $mm) ? $mm[1] : '';
// Mails derselben Sekunde haben keine feste Reihenfolge: den aktuell gültigen Link suchen
$validToken = function () use ($resetMails, $tokenFrom): string {
    foreach ($resetMails() as $mm) {
        if (find_password_reset($tokenFrom($mm))) {
            return $tokenFrom($mm);
        }
    }
    return '';
};
$n0 = count(glob($tmp . '/mail/*.json'));
request_password_reset('niemand@example.ch');
check('Unbekannte Adresse: keine Mail, kein Eintrag', count(glob($tmp . '/mail/*.json')) === $n0 && (int)db_one('SELECT COUNT(*) c FROM password_resets')['c'] === 0);
request_password_reset('TEIL@example.ch');
$rm = $resetMails();
$tok1 = $tokenFrom(end($rm));
check('Link per Mail in Sprache des Kontos', count($rm) === 1 && strlen($tok1) >= 40 && str_contains(end($rm)['body'], 'r=reset'));
check('Nur Hash gespeichert', db_one('SELECT token_hash FROM password_resets')['token_hash'] === hash('sha256', $tok1) && !db_one('SELECT 1 FROM password_resets WHERE token_hash = ?', [$tok1]));
check('Link gültig', ($r1 = find_password_reset($tok1)) !== null && (int)$r1['user_id'] === $member);
request_password_reset('teil@example.ch');
$tok2 = $validToken();
check('Neuer Link macht alten ungültig', find_password_reset($tok1) === null && $tok2 !== '' && $tok2 !== $tok1
    && (int)db_one('SELECT COUNT(*) c FROM password_resets WHERE used_at IS NULL')['c'] === 1);
request_password_reset('teil@example.ch');
request_password_reset('teil@example.ch');
check('Höchstens 3 Links pro Stunde', count($resetMails()) === 3);
$tok3 = $validToken();
check('Ungültige Tokens abgelehnt', find_password_reset('') === null && find_password_reset('x<script>') === null && find_password_reset(str_repeat('a', 43)) === null);
$sv = (int)db_one('SELECT session_version FROM users WHERE id = ?', [$member])['session_version'];
complete_password_reset(find_password_reset($tok3), 'VergessenNeu123');
$mu = db_one('SELECT * FROM users WHERE id = ?', [$member]);
check('Neues Passwort gesetzt', attempt_login('teil@example.ch', 'VergessenNeu123') !== null && attempt_login('teil@example.ch', 'NeuesPasswort1') === null);
check('Sitzungen abgemeldet, kein Änderungszwang', (int)$mu['session_version'] === $sv + 1 && (int)$mu['must_change_password'] === 0);
check('Link nur einmal verwendbar', find_password_reset($tok3) === null);
$all = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob($tmp . '/mail/*.json'));
check('Bestätigungsmail nach Änderung', count(array_filter($all, fn($mm) => $mm['to'] === 'teil@example.ch' && str_contains($mm['subject'], 'a été modifié'))) === 1);
db_exec('DELETE FROM password_resets');
db_exec("UPDATE users SET lang = 'de' WHERE id = ?", [$member]);
request_password_reset('teil@example.ch');
db_exec('UPDATE password_resets SET expires_at = ?', [date('Y-m-d H:i:s', time() - 60)]);
$allDe = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob($tmp . '/mail/*.json'));
$deMail = array_values(array_filter($allDe, fn($mm) => $mm['to'] === 'teil@example.ch' && str_contains($mm['subject'], 'Passwort zurücksetzen')));
check('Abgelaufener Link ungültig', count($deMail) === 1 && find_password_reset($tokenFrom($deMail[0])) === null);

echo "Vorlagen Impressum und Datenschutz\n";
setting_set('contact_email', 'info@verein.example');
setting_set('website', '');
foreach (array_keys(SUPPORTED_LANGS) as $l) {
    $imp = imprint_template($l);
    $pri = privacy_template($l);
    check("Vorlagen $l: Werte eingesetzt, keine {Variablen} übrig",
        str_contains($imp, club_name()) && str_contains($imp, 'info@verein.example') && str_contains($pri, 'info@verein.example')
        && str_contains($pri, (string)(int)setting('default_retention_days')) && !preg_match('/\{[a-z]+\}/', $imp . $pri));
    check("Vorlagen $l: Platzhalter vorhanden, fehlende Website als Platzhalter",
        count(legal_placeholders($imp)) >= 4 && count(legal_placeholders($pri)) >= 6 && count(legal_placeholders($imp . "\n" . strtr($imp, ['info@verein.example' => '']))) > 0
        && preg_match('/\[(Website|website|site web|sito web)\]/u', $imp) === 1);
    check("Vorlagen $l: passen in die Felder", mb_strlen($imp) <= 5000 && mb_strlen($pri) <= 20000);
}
check('Platzhalter-Erkennung', legal_placeholders("A [x y] B [x y] C [PLZ und Ort]\n[\n]") === ['[x y]', '[PLZ und Ort]'] && legal_placeholders('ohne') === []);
check('Deutsche Vorlage nennt Gesundheitsdaten, Cookies, EDÖB, Art. 25', (function () {
    $p = privacy_template('de');
    return str_contains($p, 'Gesundheitsdaten') && str_contains($p, 'Cookie') && str_contains($p, 'EDÖB') && str_contains($p, 'Art. 25 DSG');
})());
setting_set('contact_email', '');

echo "Vereinseinstellungen\n";
check('Standardname ohne Einstellung', club_name() === config('app_name'));
setting_set('club_name', 'SLRG Testsektion');
check('Vereinsname gesetzt', club_name() === 'SLRG Testsektion');
setting_set('default_lang', 'de');
setting_set('home_text_de', 'Willkommen!');
check('Text in eigener Sprache', setting_text('home_text', 'de') === 'Willkommen!');
check('Rückfall auf Standardsprache', setting_text('home_text', 'fr') === 'Willkommen!');
setting_set('home_text_fr', 'Bienvenue !');
check('Text in Fremdsprache', setting_text('home_text', 'fr') === 'Bienvenue !');
setting_set('enabled_langs', ['de', 'fr']);
check('Aktive Sprachen', enabled_langs() === ['de', 'fr']);
setting_set('enabled_langs', ['xx']);
check('Ungültige Sprachen -> Rückfall', enabled_langs() === ['de']);
check('Farbprüfung', valid_hex_color('#00a3e0') && !valid_hex_color('red') && !valid_hex_color('#00a3e0;}'));
check('Kontrast hell/dunkel', contrast_text('#ffe600') === '#1c2230' && contrast_text('#003366') === '#ffffff');
check('Abdunkeln', shade_color('#ffffff', -0.5) === '#808080');

echo "Logo\n";
$png = $tmp . '/test.png';
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
check('PNG wird akzeptiert', store_logo(['error' => UPLOAD_ERR_OK, 'size' => filesize($png), 'tmp_name' => $png]) === null);
check('Logo gespeichert', logo_path() !== null && str_ends_with(logo_path(), 'logo.png'));
$txt = $tmp . '/evil.png';
file_put_contents($txt, '<script>alert(1)</script>');
check('Keine Bilddatei wird abgelehnt', store_logo(['error' => UPLOAD_ERR_OK, 'size' => filesize($txt), 'tmp_name' => $txt]) !== null);
check('Altes Logo bleibt bei Fehler', logo_path() !== null);
remove_logo();
check('Logo entfernt', logo_path() === null && logo_url() === 'assets/icon.svg');

$_SERVER['HTTP_HOST'] = 'localhost';
send_mail('x@example.ch', 'Test {club}', 'Gruss {club}');
$last = glob($tmp . '/mail/*.json');
usort($last, fn($a, $b) => filemtime($a) <=> filemtime($b));
$found = array_filter(array_map(fn($f) => json_decode((string)file_get_contents($f), true), $last), fn($m) => $m['to'] === 'x@example.ch');
$m = reset($found);
check('Vereinsname in Mail ersetzt', $m && $m['subject'] === 'Test SLRG Testsektion' && $m['body'] === 'Gruss SLRG Testsektion');

echo "Mail- und Systemeinstellungen\n";
check('Startwerte aus config', mail_transport() === 'file' && setting('mail_from') === config('mail.from'));
smtp_password_set('Ge#heim!42');
check('SMTP-Passwort verschlüsselt gespeichert', !str_contains((string)db_one("SELECT value FROM settings WHERE key = 'mail_smtp_pass_enc'")['value'], 'Ge#heim'));
check('SMTP-Passwort entschlüsselt', smtp_password() === 'Ge#heim!42' && has_smtp_password());
smtp_password_set(null);
check('SMTP-Passwort entfernt', !has_smtp_password());
setting_set('contact_email', 'vorstand@example.ch');
setting_set('mail_from_name', 'Notfall-Team');
send_mail('y@example.ch', 'Reply', 'x');
$eml = array_values(array_filter(glob($tmp . '/mail/*.eml'), fn($f) => str_contains((string)file_get_contents($f), 'To: y@example.ch')));
$raw = $eml ? (string)file_get_contents($eml[0]) : '';
check('Reply-To = Kontakt-E-Mail', str_contains($raw, "Reply-To: vorstand@example.ch"));
check('Eigener Absendername', str_contains($raw, base64_encode('Notfall-Team')));
setting_set('mail_from', 'kaputt');
check('Ungültiger Absender wird gemeldet', !send_mail('y@example.ch', 'x', 'x') && mail_last_error() !== '');
setting_set('mail_from', 'noreply@example.ch');
setting_set('mail_transport', 'smtp');
setting_set('mail_smtp_host', '127.0.0.1');
setting_set('mail_smtp_port', 1);
check('SMTP-Fehler wird gemeldet', !send_mail('y@example.ch', 'x', 'x') && str_contains(mail_last_error(), 'SMTP'));
setting_set('mail_transport', 'file');
setting_set('base_url', 'https://notfall.example.ch/');
check('Basis-Adresse für Links', absolute_url('event', ['id' => 5]) === 'https://notfall.example.ch/index.php?r=event&id=5');
check('Adressprüfung', valid_base_url('https://notfall.example.ch') && valid_base_url('http://localhost:8081/ec') && !valid_base_url('javascript:alert(1)') && !valid_base_url('https://x.ch/"><b>'));
check('Hostprüfung', valid_hostname('smtp.example.ch') && valid_hostname('127.0.0.1') && !valid_hostname('smtp example') && !valid_hostname('-x.ch'));

echo "Weiterleitungen\n";
check('Erlaubte Ziele', safe_redirect_target('index.php?r=event&id=1', 'x') === 'index.php?r=event&id=1' && safe_redirect_target('/ec/index.php?r=mine', 'x') === '/ec/index.php?r=mine');
check('Fremde Hosts abgelehnt', safe_redirect_target('//evil.example/', 'x') === 'x' && safe_redirect_target('/\\evil.example', 'x') === 'x'
    && safe_redirect_target('https://evil.example', 'x') === 'x' && safe_redirect_target("/ok\r\nSet-Cookie: a=b", 'x') === 'x' && safe_redirect_target(null, 'x') === 'x');

echo "Login-Drosselung\n";
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
for ($i = 0; $i < LOGIN_MAX_PER_ACCOUNT - 1; $i++) { login_failed('opfer@example.ch'); }
check('Unter dem Limit nicht gesperrt', login_blocked_for('opfer@example.ch') === 0);
login_failed('OPFER@example.ch');
check('Konto nach 10 Fehlversuchen gesperrt (Gross/Klein egal)', login_blocked_for('opfer@example.ch') > 0 && login_blocked_for('opfer@example.ch') <= LOGIN_WINDOW);
check('Anderes Konto von derselben IP noch offen', login_blocked_for('andere@example.ch') === 0);
check('E-Mail nur als Hash gespeichert', !db_one("SELECT 1 FROM throttle WHERE bucket LIKE '%opfer%'"));
for ($i = 0; $i < LOGIN_MAX_PER_IP - LOGIN_MAX_PER_ACCOUNT; $i++) { login_failed('x' . $i . '@example.ch'); }
check('IP nach 30 Fehlversuchen gesperrt', login_blocked_for('neu@example.ch') > 0);
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
check('Andere IP, anderes Konto offen', login_blocked_for('neu@example.ch') === 0);
check('Andere IP, gesperrtes Konto bleibt gesperrt', login_blocked_for('opfer@example.ch') > 0);
login_succeeded('opfer@example.ch');
check('Erfolgreiches Login hebt Kontosperre auf', login_blocked_for('opfer@example.ch') === 0);
db_exec('UPDATE throttle SET created_at = created_at - ?', [LOGIN_WINDOW + 1]);
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
check('Sperre läuft nach 15 Minuten ab', login_blocked_for('neu@example.ch') === 0);
db_exec('UPDATE throttle SET created_at = created_at - 86400');
throttle_cleanup();
check('Alte Einträge werden entfernt', (int)db_one('SELECT COUNT(*) c FROM throttle')['c'] === 0);

echo "Registrierung mit Bestätigung\n";
$mailsTo = fn(string $to) => array_values(array_filter(array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob($tmp . '/mail/*.json')), fn($mm) => $mm['to'] === $to));
check('Neue Adresse: kein sofortiges Konto', register_account('neu@example.ch', 'Nora Neu', 'NeuesKonto123', 'de') === null);
$nu = find_user_by_email('neu@example.ch');
check('Konto unbestätigt, Rolle user', $nu && !is_verified($nu) && $nu['role'] === 'user' && $nu['verify_token_hash'] !== null);
$vm = $mailsTo('neu@example.ch');
$vtok = count($vm) === 1 && preg_match('/[?&]t=([A-Za-z0-9_-]+)/', $vm[0]['body'], $mm) ? $mm[1] : '';
check('Bestätigungsmail mit Link auf eingestellte Adresse', $vtok !== '' && str_contains($vm[0]['body'], 'https://notfall.example.ch/index.php?r=verify'));
check('Nur Hash des Tokens gespeichert', $nu['verify_token_hash'] === hash('sha256', $vtok));
check('Login vor Bestätigung: Passwort ok, aber unbestätigt', ($lu = attempt_login('neu@example.ch', 'NeuesKonto123')) !== null && !is_verified($lu));
check('Ungültiger Token abgelehnt', verify_email('x') === null && verify_email(str_repeat('a', 43)) === null);
$vu = verify_email($vtok);
check('Bestätigung aktiviert das Konto', $vu !== null && is_verified($vu) && $vu['verify_token_hash'] === null);
check('Link nur einmal verwendbar', verify_email($vtok) === null);
$hashBefore = find_user_by_email('neu@example.ch')['password_hash'];
check('Bestätigte Adresse: gleiche Antwort', register_account('NEU@example.ch', 'Angreifer', 'Uebernahme123', 'de') === null);
$nu2 = find_user_by_email('neu@example.ch');
check('Bestätigtes Konto bleibt unverändert', $nu2['password_hash'] === $hashBefore && $nu2['name'] === 'Nora Neu');
$hm = $mailsTo('neu@example.ch');
check('Hinweismail statt Bestätigung', count($hm) === 2 && count(array_filter($hm, fn($mm) => str_contains($mm['subject'], 'bereits ein Konto') && str_contains($mm['body'], 'r=forgot'))) === 1);
register_account('offen@example.ch', 'Otto Offen', 'ErsterVersuch1', 'de');
register_account('offen@example.ch', 'Otto Offen', 'ZweiterVersuch2', 'de');
check('Unbestätigtes Konto: neue Angaben gelten', attempt_login('offen@example.ch', 'ZweiterVersuch2') !== null && attempt_login('offen@example.ch', 'ErsterVersuch1') === null);
register_account('offen@example.ch', 'Otto Offen', 'DritterVersuch3', 'de');
register_account('offen@example.ch', 'Otto Offen', 'VierterVersuch4', 'de');
check('Höchstens 3 Konto-Mails pro Stunde und Adresse', count($mailsTo('offen@example.ch')) === 3);
$otto = find_user_by_email('offen@example.ch');
db_exec('INSERT INTO password_resets (user_id, token_hash, created_at, expires_at) VALUES (?, ?, ?, ?)', [$otto['id'], hash('sha256', 'otto-reset-token-1234567890'), now(), date('Y-m-d H:i:s', time() + 600)]);
complete_password_reset(find_password_reset('otto-reset-token-1234567890'), 'PerResetGesetzt1');
check('Passwort-Reset bestätigt die Adresse', is_verified(find_user_by_email('offen@example.ch')));
register_account('alt@example.ch', 'Alt Unbestätigt', 'AltesKonto123', 'de');
db_exec("UPDATE users SET created_at = ? WHERE email = 'alt@example.ch'", [date('Y-m-d H:i:s', time() - 8 * 86400)]);
check('Alte unbestätigte Konten werden gelöscht', delete_stale_unverified_users() === 1 && !find_user_by_email('alt@example.ch') && find_user_by_email('neu@example.ch'));
check('Erstes Konto wird sofort aktiv (Admin)', (function () {
    db()->beginTransaction();
    db_exec("UPDATE users SET role = 'user'");
    $id = register_account('erster@example.ch', 'Erste Admin', 'ErsterAdmin123', 'de');
    $u = $id ? db_one('SELECT * FROM users WHERE id = ?', [$id]) : null;
    db()->rollBack();
    return $u && $u['role'] === 'admin' && is_verified($u);
})());

echo "Sitzung\n";
$_SESSION = ['user_id' => 1, 'login_at' => time() - 600, 'last_seen' => time() - 60];
check('Aktive Sitzung bleibt', !enforce_session_timeouts() && $_SESSION['user_id'] === 1 && $_SESSION['last_seen'] >= time() - 1);
$_SESSION = ['user_id' => 1, 'login_at' => time() - 600, 'last_seen' => time() - SESSION_IDLE_SECONDS - 1, 'lang' => 'fr'];
check('Nach 2 Std. Inaktivität abgemeldet', enforce_session_timeouts() && !isset($_SESSION['user_id']) && $_SESSION['lang'] === 'fr');
$_SESSION = ['user_id' => 1, 'login_at' => time() - SESSION_MAX_SECONDS - 1, 'last_seen' => time()];
check('Nach 12 Std. abgemeldet, auch wenn aktiv', enforce_session_timeouts() && !isset($_SESSION['user_id']));
$_SESSION = [];
check('Ohne Anmeldung nichts zu tun', !enforce_session_timeouts());

echo "Antwortzeit\n";
$t0 = microtime(true);
pad_response_time($t0, 0.2);
$dt = microtime(true) - $t0;
check('Feste Mindestdauer', $dt >= 0.2 && $dt < 0.8);

// Aufräumen
db_exec('PRAGMA wal_checkpoint(TRUNCATE)');
echo "\n$count Tests, $failures Fehler\n";
exit($failures ? 1 : 0);
