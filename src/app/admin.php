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
