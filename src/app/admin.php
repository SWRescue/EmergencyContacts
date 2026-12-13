<?php
declare(strict_types=1);

/*
 * Benutzerverwaltung für Admins: Protokoll, Passwort setzen, Datenschutzauskunft.
 */

const ADMIN_ACTIONS = ['password_reset', 'data_extract', 'role_changed', 'user_deleted'];

function user_label(array $u): string
{
    return $u['name'] . ' <' . $u['email'] . '>';
}

/** Admin-Aktion protokollieren (bleibt auch nach Löschung des Kontos mit Namen erhalten). */
function admin_log(array $admin, array $target, string $action, string $detail = ''): void
{
    db_insert(
        'INSERT INTO admin_log (admin_id, admin_name, target_user_id, target_label, action, detail, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [(int)$admin['id'], $admin['name'], (int)$target['id'], user_label($target), $action, $detail, now()]
    );
}

function admin_log_for_user(int $userId, int $limit = 50): array
{
    return db_all('SELECT * FROM admin_log WHERE target_user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . $limit, [$userId]);
}

/**
 * Adressen, an die eine Person über Zugriffe auf ihre Daten informiert werden will:
 * Konto-E-Mail sowie die gewählten Benachrichtigungsadressen aus Profil und Anmeldungen.
 */
function extract_notify_addresses(array $x): array
{
    $candidates = [$x['account']['email'], $x['profile']['data']['notify_email'] ?? ''];
    foreach ($x['registrations'] as $r) {
        $candidates[] = $r['data']['notify_email'] ?? '';
    }
    $out = [];
    foreach ($candidates as $c) {
        $c = trim((string)$c);
        if ($c !== '' && valid_email($c)) {
            $out[mb_strtolower($c)] = $c;
        }
    }
    return array_values($out);
}

/**
 * Bei einer Datenschutzauskunft sieht der Admin alle Angaben. Das wird wie ein Notfallzugriff behandelt:
 * Eintrag im Zugriffsprotokoll jeder Anmeldung und E-Mail an die Person.
 * @return int Anzahl erfolgreich benachrichtigter Adressen
 */
function notify_data_extract(array $admin, array $target): int
{
    $x = user_data_extract((int)$target['id']);
    if (!$x) {
        return 0;
    }
    $lang = isset(SUPPORTED_LANGS[$target['lang']]) ? $target['lang'] : (string)setting('default_lang');
    $vars = [
        'name' => $target['name'],
        'admin' => $admin['name'],
        'time' => format_datetime(now()),
        'link' => absolute_url('dashboard'),
    ];
    $sent = 0;
    foreach (extract_notify_addresses($x) as $to) {
        if (send_mail($to, t_lang($lang, 'mail.extract.subject', $vars), t_lang($lang, 'mail.extract.body', $vars))) {
            $sent++;
        }
    }
    $reason = t_lang($lang, 'extract.access_reason');
    foreach (db_all('SELECT r.id, r.event_id, r.data_enc FROM registrations r WHERE r.user_id = ?', [$target['id']]) as $reg) {
        db_insert(
            'INSERT INTO access_log (event_id, registration_id, user_id, accessor_name, participant_label, reason, notified, accessed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$reg['event_id'], $reg['id'], $admin['id'], $admin['name'], participant_label(registration_data($reg)), $reason, $sent > 0 ? 1 : 0, now()]
        );
    }
    app_log("Datenschutzauskunft user={$target['id']} admin={$admin['id']} notified=$sent");
    return $sent;
}

/** Datenschutzauskunft als PDF (gleicher Inhalt wie die Druckansicht). */
function user_extract_pdf(array $x, string $lang): string
{
    $T = fn(string $k, array $v = []) => t_lang($lang, $k, $v);
    $yesNo = fn($b) => $b ? $T('common.yes') : $T('common.no');
    $pdf = new SimplePdf($x['controller']['name'] . ' · ' . $T('extract.title') . ' · ' . $x['account']['name']);

    $data = function (array $d) use ($pdf, $T): void {
        $pdf->heading($T('form.person'), 3);
        $pairs = [];
        foreach (array_merge(PERSON_FIELDS, ['notify_email']) as $f) {
            $v = (string)($d[$f] ?? '');
            $pairs[] = [$T('field.' . $f), $f === 'birthdate' && $v !== '' ? format_date($v) : $v];
        }
        $pdf->pairs($pairs);
        $pdf->heading($T('form.contacts'), 3);
        $any = false;
        foreach ($d['contacts'] ?? [] as $i => $c) {
            if (trim(implode('', $c)) === '') {
                continue;
            }
            $any = true;
            $pdf->pairs([[$T('form.contact_n', ['n' => $i + 1]), implode(' · ', array_filter([$c['name'], $c['relation'], $c['phone'], $c['email']], fn($s) => $s !== ''))]]);
        }
        if (!$any) {
            $pdf->text('–', 9.5, false, true);
        }
        $pdf->heading($T('form.medical'), 3);
        if (!empty($d['no_medical'])) {
            $pdf->text($T('field.no_medical'), 9.5);
        }
        $pdf->pairs(array_map(fn($f) => [$T('field.' . $f), (string)($d[$f] ?? '')], MEDICAL_FIELDS));
    };
    $none = fn() => $pdf->text($T('extract.none'), 9.5, false, true);

    $pdf->heading($T('extract.title'), 1);
    $pdf->text($T('extract.subtitle', ['name' => $x['account']['name'], 'club' => $x['controller']['name']]), 10.5);
    $pdf->text($T('extract.generated', ['date' => format_datetime($x['generated_at'])]), 9, false, true);

    $c = $x['controller'];
    $pdf->heading('1. ' . $T('extract.controller'), 2);
    $pdf->pairs(array_values(array_filter([
        [$T('field.name'), $c['name']],
        $c['contact_email'] !== '' ? [$T('field.email'), $c['contact_email']] : null,
        $c['website'] !== '' ? [$T('admin.website'), $c['website']] : null,
        $c['imprint'] !== '' ? [$T('legal.imprint'), $c['imprint']] : null,
    ])));

    $a = $x['account'];
    $pdf->heading('2. ' . $T('extract.account'), 2);
    $pdf->pairs([
        [$T('field.name'), $a['name']],
        [$T('field.email'), $a['email']],
        [$T('admin.language'), SUPPORTED_LANGS[$a['language']] ?? $a['language']],
        [$T('admin.role'), $T('role.' . $a['role'])],
        [$T('admin.created_at'), format_datetime($a['created_at'])],
        [$T('field.password'), $T('extract.password_hashed')],
    ]);

    $pdf->heading('3. ' . $T('extract.profile'), 2);
    if ($x['profile']) {
        $pdf->text($T('extract.updated', ['date' => format_datetime($x['profile']['updated_at'])]), 9, false, true);
        $data($x['profile']['data']);
    } else {
        $none();
    }

    $pdf->heading('4. ' . $T('extract.registrations'), 2);
    if (!$x['registrations']) {
        $none();
    }
    foreach ($x['registrations'] as $r) {
        $e = $r['event'];
        $pdf->heading($e['title'], 3);
        $when = format_date($e['starts_on']) . ($e['ends_on'] !== $e['starts_on'] ? ' – ' . format_date($e['ends_on']) : '');
        $pdf->text(implode(' · ', array_filter([$when, $e['location'], $e['organizer'] ? $T('extract.organizer', ['name' => $e['organizer']]) : ''])), 9.5);
        $pdf->text($T('extract.registered', ['created' => format_datetime($r['created_at']), 'updated' => format_datetime($r['updated_at'])])
            . ' · ' . $T($e['team_access_active'] ? 'extract.access_until' : 'extract.access_ended', ['date' => format_date($e['team_access_until'])]), 9, false, true);
        $data($r['data']);
        $pdf->heading($T('extract.access_log'), 3);
        if (!$r['access_log']) {
            $pdf->text($T('extract.no_access'), 9.5, false, true);
        } else {
            $pdf->table(
                [$T('admin.log_when'), $T('admin.log_who'), $T('extract.reason'), $T('extract.notified')],
                array_map(fn($l) => [format_datetime($l['accessed_at']), $l['accessed_by'], $l['reason'], $yesNo($l['notified'])], $r['access_log']),
                [0.2, 0.22, 0.43, 0.15]
            );
        }
    }

    $pdf->heading('5. ' . $T('extract.teams'), 2);
    if (!$x['team_memberships']) {
        $none();
    } else {
        $pdf->table(
            [$T('extract.event'), $T('extract.date'), $T('admin.role'), $T('extract.since')],
            array_map(fn($m) => [$m['event'], format_date($m['starts_on']), $T($m['role'] === 'owner' ? 'extract.team_owner' : 'extract.team_member'), format_datetime($m['added_at'])], $x['team_memberships']),
            [0.4, 0.17, 0.2, 0.23]
        );
    }

    $pdf->heading('6. ' . $T('extract.own_accesses'), 2);
    if (!$x['emergency_accesses_as_team_member']) {
        $none();
    } else {
        $pdf->text($T('extract.own_accesses_hint'), 9, false, true);
        $pdf->table(
            [$T('admin.log_when'), $T('extract.event'), $T('extract.reason')],
            array_map(fn($l) => [format_datetime($l['accessed_at']), $l['event'], $l['reason']], $x['emergency_accesses_as_team_member']),
            [0.22, 0.33, 0.45]
        );
    }

    $pdf->heading('7. ' . $T('extract.admin_actions'), 2);
    if (!$x['admin_actions']) {
        $none();
    } else {
        $pdf->table(
            [$T('admin.log_when'), $T('admin.log_who'), $T('admin.log_what')],
            array_map(fn($l) => [format_datetime($l['at']), $l['by'], $T('admin.action.' . $l['action'])], $x['admin_actions']),
            [0.25, 0.35, 0.4]
        );
    }

    $pdf->heading('8. ' . $T('extract.processing'), 2);
    $pdf->pairs([
        [$T('extract.purpose'), $T('extract.purpose_text')],
        [$T('extract.origin'), $T('extract.origin_text')],
        [$T('extract.recipients'), $T('extract.recipients_text')],
        [$T('extract.retention'), $T('extract.retention_text')],
        [$T('extract.security'), $T('extract.security_text')],
        [$T('extract.automated'), $T('extract.automated_text')],
        [$T('extract.rights'), $T('extract.rights_text', ['contact' => $c['contact_email'] ?: $c['name']])],
    ], 130);
    $privacy = setting_text('privacy', $lang);
    if ($privacy !== '') {
        $pdf->heading($T('legal.privacy'), 3);
        $pdf->text($privacy, 9);
    }
    return $pdf->output($T('extract.title') . ' – ' . $x['account']['name']);
}

/** Dateiname für Downloads der Auskunft. */
function extract_filename(array $target, string $ext): string
{
    $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT', $target['name']) : $target['name']) ?: 'konto')), '-');
    return 'datenauskunft-' . ($slug ?: 'konto') . '-' . date('Y-m-d') . '.' . $ext;
}

/**
 * Datenschutzauskunft (Art. 25 DSG) über alle Personendaten, die zu einem Konto gespeichert sind.
 * Liefert eine sprachneutrale Struktur; Darstellung als Druckansicht oder JSON.
 */
function user_data_extract(int $userId): ?array
{
    $u = db_one('SELECT id, email, name, lang, role, created_at FROM users WHERE id = ?', [$userId]);
    if (!$u) {
        return null;
    }
    $profileRow = db_one('SELECT data_enc, updated_at FROM profiles WHERE user_id = ?', [$userId]);

    $registrations = [];
    foreach (db_all(
        'SELECT r.*, e.title, e.location, e.starts_on, e.ends_on, e.retention_days, e.purged_at, o.name AS owner_name
         FROM registrations r JOIN events e ON e.id = r.event_id LEFT JOIN users o ON o.id = e.owner_id
         WHERE r.user_id = ? ORDER BY e.starts_on DESC',
        [$userId]
    ) as $r) {
        $event = ['ends_on' => $r['ends_on'], 'retention_days' => $r['retention_days'], 'purged_at' => $r['purged_at']];
        $registrations[] = [
            'event' => [
                'title' => $r['title'],
                'location' => $r['location'],
                'starts_on' => $r['starts_on'],
                'ends_on' => $r['ends_on'],
                'organizer' => $r['owner_name'],
                'team_access_until' => access_until($event),
                'team_access_active' => event_access_active($event),
            ],
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
            'data' => registration_data($r),
            'access_log' => array_map(fn($a) => [
                'accessed_at' => $a['accessed_at'],
                'accessed_by' => $a['accessor_name'],
                'reason' => $a['reason'],
                'notified' => (bool)$a['notified'],
            ], db_all('SELECT * FROM access_log WHERE registration_id = ? ORDER BY accessed_at', [$r['id']])),
        ];
    }

    // Eigene Notfallzugriffe als Team-Mitglied (ohne Namen der betroffenen Personen, Art. 26 DSG)
    $accesses = array_map(fn($a) => [
        'accessed_at' => $a['accessed_at'],
        'event' => $a['title'],
        'reason' => $a['reason'],
    ], db_all('SELECT a.accessed_at, a.reason, e.title FROM access_log a JOIN events e ON e.id = a.event_id WHERE a.user_id = ? ORDER BY a.accessed_at', [$userId]));

    $teams = array_map(fn($t) => [
        'event' => $t['title'],
        'starts_on' => $t['starts_on'],
        'ends_on' => $t['ends_on'],
        'role' => $t['role'],
        'added_at' => $t['added_at'],
    ], db_all('SELECT t.role, t.added_at, e.title, e.starts_on, e.ends_on FROM event_team t JOIN events e ON e.id = t.event_id WHERE t.user_id = ? ORDER BY e.starts_on DESC', [$userId]));

    $adminActions = array_map(fn($l) => [
        'at' => $l['created_at'],
        'by' => $l['admin_name'],
        'action' => $l['action'],
        'detail' => $l['detail'],
    ], admin_log_for_user($userId, 1000));

    return [
        'generated_at' => now(),
        'controller' => [
            'name' => club_name(),
            'contact_email' => (string)setting('contact_email'),
            'website' => (string)setting('website'),
            'imprint' => (string)setting('imprint'),
        ],
        'account' => [
            'name' => $u['name'],
            'email' => $u['email'],
            'language' => $u['lang'],
            'role' => $u['role'],
            'created_at' => $u['created_at'],
        ],
        'profile' => $profileRow ? ['updated_at' => $profileRow['updated_at'], 'data' => normalize_participant(decrypt_data($profileRow['data_enc']))] : null,
        'registrations' => $registrations,
        'team_memberships' => $teams,
        'emergency_accesses_as_team_member' => $accesses,
        'admin_actions' => $adminActions,
    ];
}
