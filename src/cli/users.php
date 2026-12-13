<?php
declare(strict_types=1);

/*
 * Benutzerverwaltung auf der Kommandozeile (z. B. um den ersten Admin zu setzen):
 *   php cli/users.php list
 *   php cli/users.php role <email> <user|organizer|admin>
 *   php cli/users.php password <email> [<neues Passwort>]   (ohne Angabe wird eines erzeugt)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

$cmd = $argv[1] ?? '';
if ($cmd === 'list') {
    foreach (db_all('SELECT id, email, name, role, created_at FROM users ORDER BY id') as $u) {
        printf("%4d  %-10s %-35s %s (%s)\n", $u['id'], $u['role'], $u['email'], $u['name'], $u['created_at']);
    }
    exit(0);
}
if ($cmd === 'role' && isset($argv[2], $argv[3]) && in_array($argv[3], ROLES, true)) {
    $u = find_user_by_email($argv[2]);
    if (!$u) {
        fwrite(STDERR, "Kein Konto mit dieser E-Mail.\n");
        exit(1);
    }
    db_exec('UPDATE users SET role = ? WHERE id = ?', [$argv[3], $u['id']]);
    echo "{$u['email']} ist jetzt {$argv[3]}.\n";
    exit(0);
}
if ($cmd === 'password' && isset($argv[2])) {
    $u = find_user_by_email($argv[2]);
    if (!$u) {
        fwrite(STDERR, "Kein Konto mit dieser E-Mail.\n");
        exit(1);
    }
    // Ein erzeugtes Passwort muss bei der nächsten Anmeldung geändert werden
    $generated = !isset($argv[3]);
    $new = $generated ? generate_password() : $argv[3];
    if ($problem = password_problem($new)) {
        fwrite(STDERR, $problem . "\n");
        exit(1);
    }
    set_user_password((int)$u['id'], $new, $generated);
    echo "Neues Passwort für {$u['email']} gesetzt." . ($generated ? "\nPasswort: $new (muss bei der nächsten Anmeldung geändert werden)" : '') . "\n";
    exit(0);
}
fwrite(STDERR, "Verwendung:\n  php cli/users.php list\n  php cli/users.php role <email> <user|organizer|admin>\n  php cli/users.php password <email> [<neues Passwort>]\n");
exit(1);
