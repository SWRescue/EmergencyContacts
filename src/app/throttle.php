<?php
declare(strict_types=1);

/*
 * Drosselung: zählt Ereignisse pro „Bucket“ (z. B. Login-Fehlversuche pro Konto oder IP)
 * in einem gleitenden Zeitfenster. E-Mail-Adressen werden nur als Hash gespeichert.
 */

const LOGIN_MAX_PER_ACCOUNT = 10;    // Fehlversuche pro Konto …
const LOGIN_MAX_PER_IP = 30;         // … bzw. pro IP-Adresse
const LOGIN_WINDOW = 900;            // innert 15 Minuten
const ANON_REG_MAX_PER_IP = 10;      // anonyme Anmeldungen pro IP und Stunde
const REGISTER_MAX_PER_IP = 10;      // Registrierungen pro IP und Stunde
const FORGOT_MAX_PER_IP = 20;        // „Passwort vergessen“ pro IP und Stunde
const ACCOUNT_MAIL_MAX = 3;          // Bestätigungs-/Hinweismails pro Adresse und Stunde

function throttle_key(string $kind, string $value): string
{
    return $kind . ':' . hash('sha256', mb_strtolower(trim($value)));
}

function throttle_hit(string $bucket): void
{
    db_exec('INSERT INTO throttle (bucket, created_at) VALUES (?, ?)', [$bucket, time()]);
}

function throttle_count(string $bucket, int $window): int
{
    return (int)db_one('SELECT COUNT(*) c FROM throttle WHERE bucket = ? AND created_at > ?', [$bucket, time() - $window])['c'];
}

function throttle_exceeded(string $bucket, int $max, int $window): bool
{
    return throttle_count($bucket, $window) >= $max;
}

/** Sekunden, bis wieder ein Versuch möglich ist (0 = sofort). */
function throttle_retry_after(string $bucket, int $max, int $window): int
{
    $rows = db_all('SELECT created_at FROM throttle WHERE bucket = ? AND created_at > ? ORDER BY created_at DESC LIMIT ?', [$bucket, time() - $window, $max]);
    if (count($rows) < $max) {
        return 0;
    }
    return max(0, (int)end($rows)['created_at'] + $window - time());
}

function throttle_clear(string $bucket): void
{
    db_exec('DELETE FROM throttle WHERE bucket = ?', [$bucket]);
}

/** Alte Einträge entfernen (läuft mit der Aufbewahrung). */
function throttle_cleanup(): void
{
    db_exec('DELETE FROM throttle WHERE created_at < ?', [time() - 86400]);
}

/** Login-Buckets für eine Anmeldung: pro Konto (E-Mail) und pro IP. */
function login_buckets(string $email): array
{
    return [
        [throttle_key('login-acct', $email), LOGIN_MAX_PER_ACCOUNT],
        [throttle_key('login-ip', client_ip()), LOGIN_MAX_PER_IP],
    ];
}

/** Gesperrt? Gibt die Wartezeit in Sekunden zurück (0 = nicht gesperrt). */
function login_blocked_for(string $email): int
{
    $wait = 0;
    foreach (login_buckets($email) as [$bucket, $max]) {
        $wait = max($wait, throttle_retry_after($bucket, $max, LOGIN_WINDOW));
    }
    return $wait;
}

function login_failed(string $email): void
{
    foreach (login_buckets($email) as [$bucket]) {
        throttle_hit($bucket);
    }
}

function login_succeeded(string $email): void
{
    throttle_clear(throttle_key('login-acct', $email));
}
