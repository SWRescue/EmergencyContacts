<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

maybe_run_retention();

$route = get_str('r', 50);

// Sprachwechsel
if ($route === 'lang') {
    $lang = get_str('l', 5);
    if (in_array($lang, enabled_langs(), true)) {
        $_SESSION['lang'] = $lang;
        setcookie('lang', $lang, ['expires' => time() + 31536000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        if ($u = current_user()) {
            db_exec('UPDATE users SET lang = ? WHERE id = ?', [$lang, $u['id']]);
        }
    }
    $back = get_str('back', 500);
    redirect(str_starts_with($back, 'index.php') ? safe_redirect_target($back, url()) : url());
}

// Vom Admin gesetztes Passwort muss zuerst geändert werden
$me = current_user();
if ($me && (int)$me['must_change_password'] === 1 && !in_array($route, ['account', 'logout', 'theme.css', 'logo', 'legal'], true)) {
    flash('info', t('account.must_change_password'));
    redirect(url('account') . '#password');
}

switch ($route) {
    case '':
        render('home', ['user' => current_user()]);
        break;

    // ---------------------------------------------------------------- Konto
    case 'register':
        if (current_user()) {
            redirect(url('dashboard'));
        }
        $errors = [];
        $form = ['name' => '', 'email' => ''];
        if (is_post()) {
            require_post();
            $start = microtime(true);
            $form = ['name' => post_str('name', 120), 'email' => post_str('email', 190)];
            $password = (string)($_POST['password'] ?? '');
            if ($form['name'] === '') {
                $errors['name'] = t('validation.required');
            }
            if (!valid_email($form['email'])) {
                $errors['email'] = t('validation.email');
            }
            if ($p = password_problem($password)) {
                $errors['password'] = $p;
            } elseif ($password !== ($_POST['password2'] ?? '')) {
                $errors['password2'] = t('auth.password_mismatch');
            }
            if (!$errors && throttle_exceeded(throttle_key('register-ip', client_ip()), REGISTER_MAX_PER_IP, 3600)) {
                $errors['email'] = t('throttle.too_many');
            }
            if (!$errors) {
                throttle_hit(throttle_key('register-ip', client_ip()));
                $id = register_account($form['email'], $form['name'], $password, current_lang());
                if ($id !== null) {
                    // Erstes Konto der Installation: sofort aktiv (Admin)
                    login_user(db_one('SELECT * FROM users WHERE id = ?', [$id]));
                    flash('success', t('auth.registered'));
                    $next = safe_redirect_target($_SESSION['after_login'] ?? null, url('dashboard'));
                    unset($_SESSION['after_login']);
                    redirect($next);
                }
                // Gleiche Antwort und Antwortzeit, ob die Adresse neu ist oder nicht
                pad_response_time($start, 2.0);
                render('auth_check_mail', ['email' => $form['email']]);
                break;
            }
        }
        render('auth_register', compact('errors', 'form'));
        break;

    case 'login':
        if (current_user()) {
            redirect(url('dashboard'));
        }
        $error = null;
        $email = '';
        if (is_post()) {
            require_post();
            $email = post_str('email', 190);
            if ($wait = login_blocked_for($email)) {
                // Gesperrt: Passwort gar nicht erst prüfen
                $error = t('throttle.login', ['minutes' => (int)ceil($wait / 60)]);
                app_log('Login gedrosselt ip=' . client_ip());
            } elseif ($user = attempt_login($email, (string)($_POST['password'] ?? ''))) {
                login_succeeded($email);
                if (!is_verified($user)) {
                    send_verification_mail($user);
                    $error = t('auth.not_verified');
                } else {
                    login_user($user);
                    $next = safe_redirect_target($_SESSION['after_login'] ?? null, url('dashboard'));
                    unset($_SESSION['after_login']);
                    redirect($next);
                }
            } else {
                login_failed($email);
                usleep(random_int(300000, 600000));
                $error = t('auth.invalid');
            }
        }
        if ($next = get_str('next', 500)) {
            if (str_starts_with($next, 'index.php')) {
                $_SESSION['after_login'] = $next;
            }
        }
        render('auth_login', compact('error', 'email'));
        break;

    case 'forgot':
        if (current_user()) {
            redirect(url('account') . '#password');
        }
        $errors = [];
        $email = '';
        $sent = false;
        if (is_post()) {
            require_post();
            $email = post_str('email', 190);
            if (!valid_email($email)) {
                $errors['email'] = t('validation.email');
            } else {
                $start = microtime(true);
                $ipBucket = throttle_key('forgot-ip', client_ip());
                if (!throttle_exceeded($ipBucket, FORGOT_MAX_PER_IP, 3600)) {
                    throttle_hit($ipBucket);
                    request_password_reset($email);
                }
                // Feste Antwortzeit: verrät nicht, ob ein Konto existiert (und ob eine Mail verschickt wurde)
                pad_response_time($start, 2.0);
                $sent = true;
            }
        }
        render('auth_forgot', compact('errors', 'email', 'sent'));
        break;

    case 'reset':
        if (current_user()) {
            logout_user();   // Link gehört evtl. zu einem anderen Konto
        }
        $token = get_str('t', 120);
        $reset = find_password_reset($token);
        $errors = [];
        if ($reset && is_post()) {
            require_post();
            $new = (string)($_POST['password'] ?? '');
            if ($p = password_problem($new)) {
                $errors['password'] = $p;
            } elseif ($new !== ($_POST['password2'] ?? '')) {
                $errors['password2'] = t('auth.password_mismatch');
            } else {
                complete_password_reset($reset, $new);
                flash('success', t('reset.done'));
                redirect(url('login'));
            }
        }
        render('auth_reset', compact('reset', 'token', 'errors'));
        break;

    case 'verify':
        $verified = verify_email(get_str('t', 120));
        if (!$verified) {
            http_response_code(404);
            render('error', ['message' => t('verify.invalid')]);
            break;
        }
        if (current_user()) {
            logout_user();
        }
        login_user($verified);
        flash('success', t('verify.done'));
        $next = safe_redirect_target($_SESSION['after_login'] ?? null, url('dashboard'));
        unset($_SESSION['after_login']);
        redirect($next);

    case 'logout':
        require_post();
        logout_user();
        flash('success', t('auth.logged_out'));
        redirect(url());

    case 'account':
        $user = require_login();
        $errors = [];
        $profile = load_profile((int)$user['id']) ?? empty_participant();
        if ($profile['email'] === '' && $profile['notify_email'] === '') {
            $profile['email'] = $user['email'];
            $profile['notify_email'] = $user['email'];
        }
        if (is_post()) {
            require_post();
            $action = post_str('action', 20);
            if ($action === 'profile') {
                $profile = participant_from_post();
                $errors = validate_participant($profile);
                if (!$errors) {
                    save_profile((int)$user['id'], $profile);
                    flash('success', t('profile.saved'));
                    redirect(url('account'));
                }
            } elseif ($action === 'password') {
                $full = db_one('SELECT * FROM users WHERE id = ?', [$user['id']]);
                $new = (string)($_POST['new_password'] ?? '');
                if (!password_verify((string)($_POST['current_password'] ?? ''), $full['password_hash'])) {
                    $errors['current_password'] = t('auth.invalid_password');
                } elseif ($p = password_problem($new)) {
                    $errors['new_password'] = $p;
                } elseif (password_verify($new, $full['password_hash'])) {
                    $errors['new_password'] = t('account.password_same');
                } else {
                    // Andere Sitzungen werden abgemeldet, diese bleibt angemeldet
                    set_user_password((int)$user['id'], $new, false);
                    $_SESSION['sv'] = (int)db_one('SELECT session_version FROM users WHERE id = ?', [$user['id']])['session_version'];
                    session_regenerate_id(true);
                    flash('success', t('auth.password_changed'));
                    redirect(url('account'));
                }
            } elseif ($action === 'delete') {
                $full = db_one('SELECT * FROM users WHERE id = ?', [$user['id']]);
                if (!password_verify((string)($_POST['confirm_password'] ?? ''), $full['password_hash'])) {
                    $errors['confirm_password'] = t('auth.invalid_password');
                } elseif (user_open_event_count((int)$user['id']) > 0) {
                    $errors['confirm_password'] = t('account.delete_has_events');
                } elseif (is_admin($user) && admin_count() <= 1) {
                    $errors['confirm_password'] = t('account.delete_last_admin');
                } else {
                    delete_user_account((int)$user['id']);
                    logout_user();
                    flash('success', t('account.deleted'));
                    redirect(url());
                }
            }
        }
        render('account', compact('user', 'profile', 'errors'));
        break;

    // ------------------------------------------------------------ Übersicht
    case 'dashboard':
        $user = require_login();
        $events = db_all(
            'SELECT e.*, t.role, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS reg_count
             FROM events e JOIN event_team t ON t.event_id = e.id AND t.user_id = ?
             ORDER BY e.starts_on DESC',
            [$user['id']]
        );
        $registrations = db_all(
            'SELECT r.*, e.title, e.starts_on, e.ends_on, e.retention_days, e.purged_at,
                    (SELECT COUNT(*) FROM access_log a WHERE a.registration_id = r.id) AS access_count
             FROM registrations r JOIN events e ON e.id = r.event_id
             WHERE r.user_id = ? ORDER BY e.starts_on DESC',
            [$user['id']]
        );
        render('dashboard', compact('user', 'events', 'registrations'));
        break;

    // --------------------------------------------------------------- Events
    case 'event/new':
        $user = require_login();
        if (!can_organize($user)) {
            http_response_code(403);
            render('error', ['message' => t('event.not_allowed', ['club' => club_name()])]);
            break;
        }
        $errors = [];
        $event = ['title' => '', 'description' => '', 'location' => '', 'starts_on' => '', 'ends_on' => '',
                  'retention_days' => (int)setting('default_retention_days'), 'registration_open' => true];
        if (is_post()) {
            require_post();
            $event = event_from_post();
            $errors = validate_event($event);
            if (!$errors) {
                $id = create_event((int)$user['id'], $event);
                flash('success', t('event.created'));
                redirect(url('event', ['id' => $id]));
            }
        }
        render('event_form', compact('event', 'errors') + ['isNew' => true]);
        break;

    case 'event/edit':
        $user = require_login();
        $event = find_event((int)get_str('id')) ?? not_found();
        $role = team_role((int)$event['id'], (int)$user['id']) ?? forbidden();
        $errors = [];
        if (is_post()) {
            require_post();
            $data = event_from_post();
            $errors = validate_event($data);
            if (!$errors) {
                db_exec(
                    'UPDATE events SET title = ?, description = ?, location = ?, starts_on = ?, ends_on = ?, retention_days = ?, registration_open = ? WHERE id = ?',
                    [$data['title'], $data['description'], $data['location'], $data['starts_on'], $data['ends_on'], $data['retention_days'], (int)$data['registration_open'], $event['id']]
                );
                flash('success', t('event.saved'));
                redirect(url('event', ['id' => $event['id']]));
            }
            $event = $data + $event;
        }
        render('event_form', compact('event', 'errors') + ['isNew' => false]);
        break;

    case 'event':
        $user = require_login();
        $event = find_event((int)get_str('id')) ?? not_found();
        $role = team_role((int)$event['id'], (int)$user['id']) ?? forbidden();
        $regs = db_all('SELECT * FROM registrations WHERE event_id = ? ORDER BY created_at', [$event['id']]);
        $rows = [];
        foreach ($regs as $r) {
            $d = registration_data($r);
            $rows[] = [
                'id' => $r['id'],
                'label' => participant_label($d),
                'has_account' => $r['user_id'] !== null,
                'has_contact' => (bool)$r['has_contact'],
                'methods' => array_filter(explode(',', $r['contact_methods'])),
                'medical_status' => $r['medical_status'],
                'updated_at' => $r['updated_at'],
            ];
        }
        usort($rows, fn($a, $b) => strcasecmp($a['label'], $b['label']));
        $team = db_all('SELECT u.id, u.name, u.email, t.role FROM event_team t JOIN users u ON u.id = t.user_id WHERE t.event_id = ? ORDER BY t.role DESC, u.name', [$event['id']]);
        $log = db_all('SELECT * FROM access_log WHERE event_id = ? ORDER BY accessed_at DESC LIMIT 200', [$event['id']]);
        render('event_view', compact('user', 'event', 'role', 'rows', 'team', 'log'));
        break;

    case 'event/team':
        $user = require_login();
        require_post();
        $event = find_event((int)post_str('id')) ?? not_found();
        if (team_role((int)$event['id'], (int)$user['id']) !== 'owner') {
            forbidden();
        }
        $action = post_str('action', 10);
        if ($action === 'add') {
            $member = find_user_by_email(post_str('email', 190));
            if (!$member || !is_verified($member)) {
                flash('error', t('team.user_not_found'));
            } elseif (team_role((int)$event['id'], (int)$member['id'])) {
                flash('info', t('team.already_member'));
            } else {
                db_exec('INSERT INTO event_team (event_id, user_id, role, added_at) VALUES (?, ?, ?, ?)', [$event['id'], $member['id'], 'member', now()]);
                send_mail($member['email'], t_lang($member['lang'], 'mail.team.subject', ['event' => $event['title']]),
                    t_lang($member['lang'], 'mail.team.body', ['name' => $member['name'], 'event' => $event['title'], 'by' => $user['name'], 'link' => mail_url('event', ['id' => $event['id']])]));
                flash('success', t('team.added', ['name' => $member['name']]));
            }
        } elseif ($action === 'remove') {
            $uid = (int)post_str('user_id');
            if ($uid !== (int)$user['id']) {
                db_exec("DELETE FROM event_team WHERE event_id = ? AND user_id = ? AND role <> 'owner'", [$event['id'], $uid]);
                flash('success', t('team.removed'));
            }
        }
        redirect(url('event', ['id' => $event['id']]) . '#team');

    case 'event/delete':
        $user = require_login();
        require_post();
        $event = find_event((int)post_str('id')) ?? not_found();
        if (team_role((int)$event['id'], (int)$user['id']) !== 'owner') {
            forbidden();
        }
        if (post_str('confirm', 200) !== $event['title']) {
            flash('error', t('event.delete_confirm_mismatch'));
            redirect(url('event', ['id' => $event['id']]) . '#danger');
        }
        db_exec('DELETE FROM events WHERE id = ?', [$event['id']]);
        flash('success', t('event.deleted'));
        redirect(url('dashboard'));

    case 'emergency':
        $user = require_login();
        $event = find_event((int)get_str('id')) ?? not_found();
        team_role((int)$event['id'], (int)$user['id']) ?? forbidden();
        if (!event_access_active($event)) {
            http_response_code(403);
            render('error', ['message' => t('emergency.expired', ['date' => format_date(access_until($event))])]);
            break;
        }
        $regId = get_str('reg');
        $targets = $regId === 'all'
            ? db_all('SELECT * FROM registrations WHERE event_id = ? ORDER BY id', [$event['id']])
            : db_all('SELECT * FROM registrations WHERE event_id = ? AND id = ?', [$event['id'], (int)$regId]);
        if (!$targets) {
            not_found();
        }
        $labels = array_map(fn($r) => participant_label(registration_data($r)), $targets);
        $error = null;
        if (is_post()) {
            require_post();
            $reason = post_str('reason', 500);
            if (mb_strlen($reason) < 5) {
                $error = t('emergency.reason_required');
            } elseif (empty($_POST['confirm'])) {
                $error = t('emergency.confirm_required');
            } else {
                $people = [];
                foreach ($targets as $reg) {
                    $people[] = ['reg' => $reg, 'data' => emergency_access($event, $reg, $user, $reason)];
                }
                usort($people, fn($a, $b) => strcasecmp(participant_label($a['data']), participant_label($b['data'])));
                render('emergency_view', compact('event', 'people', 'reason'));
                break;
            }
        }
        render('emergency_confirm', compact('event', 'labels', 'regId', 'error'));
        break;

    // ------------------------------------------------- Anmeldung Teilnehmende
    case 'reg':
        $token = get_str('t');
        $event = find_event_by_token($token) ?? not_found();
        $user = current_user();
        $mode = get_str('mode', 10);
        if (!event_registration_open($event)) {
            render('reg_closed', compact('event'));
            break;
        }
        if ($user) {
            $existing = db_one('SELECT * FROM registrations WHERE event_id = ? AND user_id = ?', [$event['id'], $user['id']]);
            if ($existing && !is_post()) {
                flash('info', t('reg.already_registered'));
                redirect(url('mine', ['k' => $existing['edit_token']]));
            }
        } elseif ($mode !== 'anon' && !is_post()) {
            render('reg_choice', compact('event', 'token'));
            break;
        }
        $errors = [];
        $data = $user ? (load_profile((int)$user['id']) ?? empty_participant()) : empty_participant();
        if ($user && $data['notify_email'] === '') {
            $data['notify_email'] = $user['email'];
        }
        if (is_post()) {
            require_post();
            $data = participant_from_post();
            $errors = validate_participant($data);
            if (empty($_POST['consent'])) {
                $errors['consent'] = t('reg.consent_required');
            }
            $regBucket = throttle_key('anon-reg-ip', client_ip());
            if (!$errors && !$user && throttle_exceeded($regBucket, ANON_REG_MAX_PER_IP, 3600)) {
                $errors['consent'] = t('throttle.too_many');
            }
            if (!$errors) {
                if (!$user) {
                    throttle_hit($regBucket);
                }
                $existing = $user ? db_one('SELECT * FROM registrations WHERE event_id = ? AND user_id = ?', [$event['id'], $user['id']]) : null;
                $reg = registration_save($event, $data, $user ? (int)$user['id'] : null, $existing);
                if ($user && !empty($_POST['save_profile'])) {
                    save_profile((int)$user['id'], $data);
                }
                $link = mail_url('mine', ['k' => $reg['edit_token']]);
                send_mail($data['notify_email'], t('mail.reg.subject', ['event' => $event['title']]),
                    t('mail.reg.body', ['name' => participant_label($data), 'event' => $event['title'], 'link' => $link,
                        'until' => format_date(access_until($event))]));
                $_SESSION['last_reg'] = $reg['edit_token'];
                redirect(url('reg/done', ['k' => $reg['edit_token']]));
            }
        }
        render('reg_form', compact('event', 'data', 'errors', 'user', 'token') + ['isEdit' => false]);
        break;

    case 'reg/done':
        $reg = find_registration_by_token(get_str('k', 100)) ?? not_found();
        if (($_SESSION['last_reg'] ?? null) !== $reg['edit_token']) {
            redirect(url('mine', ['k' => $reg['edit_token']]));
        }
        $event = find_event((int)$reg['event_id']);
        render('reg_done', compact('reg', 'event'));
        break;

    case 'mine':
        $reg = find_registration_by_token(get_str('k', 100)) ?? not_found();
        $event = find_event((int)$reg['event_id']) ?? not_found();
        $user = current_user();
        if ($reg['user_id'] !== null && (!$user || (int)$user['id'] !== (int)$reg['user_id'])) {
            $_SESSION['after_login'] = url('mine', ['k' => $reg['edit_token']]);
            flash('info', t('reg.login_to_view'));
            redirect(url('login'));
        }
        $data = registration_data($reg);
        $errors = [];
        $canEdit = event_access_active($event);
        if (is_post()) {
            require_post();
            $action = post_str('action', 10);
            if ($action === 'delete') {
                db_exec('DELETE FROM access_log WHERE registration_id = ?', [$reg['id']]);
                db_exec('DELETE FROM registrations WHERE id = ?', [$reg['id']]);
                flash('success', t('reg.deleted'));
                redirect($user ? url('dashboard') : url());
            }
            if ($canEdit) {
                $data = participant_from_post();
                $errors = validate_participant($data);
                if (!$errors) {
                    registration_save($event, $data, $reg['user_id'] !== null ? (int)$reg['user_id'] : null, $reg);
                    if ($user && !empty($_POST['save_profile'])) {
                        save_profile((int)$user['id'], $data);
                    }
                    flash('success', t('reg.updated'));
                    redirect(url('mine', ['k' => $reg['edit_token']]));
                }
            }
        }
        $log = access_log_for_registration((int)$reg['id']);
        render('reg_mine', compact('reg', 'event', 'data', 'errors', 'log', 'user', 'canEdit'));
        break;

    // ------------------------------------------------------- Vereinsauftritt
    case 'theme.css':
        $c = valid_hex_color((string)setting('primary_color')) ? (string)setting('primary_color') : '#b3261e';
        header('Content-Type: text/css; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        echo ":root{--primary:$c;--primary-hover:" . shade_color($c, -0.18) . ';--on-primary:' . contrast_text($c) . ";}\n";
        echo "@media (prefers-color-scheme: dark){:root{--primary:" . shade_color($c, 0.25) . ';--primary-hover:' . shade_color($c, 0.4) . ';--on-primary:' . contrast_text(shade_color($c, 0.25)) . ";}}\n";
        exit;

    case 'logo':
        $path = logo_path() ?? not_found();
        $mime = array_search(pathinfo($path, PATHINFO_EXTENSION), LOGO_TYPES, true);
        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;

    case 'legal':
        render('legal', [
            'imprint' => trim((string)setting('imprint', '')),
            'privacy' => setting_text('privacy'),
        ]);
        break;

    // ---------------------------------------------------------------- Admin
    case 'admin':
        $user = require_admin();
        $errors = [];
        $s = settings_all();
        if (is_post()) {
            require_post();
            $action = post_str('action', 20);
            if ($action === 'logo_remove') {
                remove_logo();
                flash('success', t('admin.logo_removed'));
                redirect(url('admin') . '#logo');
            }
            if ($action === 'logo') {
                if ($err = store_logo($_FILES['logo'] ?? [])) {
                    flash('error', $err);
                } else {
                    flash('success', t('admin.logo_saved'));
                }
                redirect(url('admin') . '#logo');
            }
            if ($action === 'mail' || $action === 'mail_test') {
                $mail = [
                    'mail_transport' => post_str('mail_transport', 10),
                    'mail_from' => post_str('mail_from', 190),
                    'mail_from_name' => post_str('mail_from_name', 120),
                    'mail_reply_to' => post_str('mail_reply_to', 190),
                    'mail_smtp_host' => post_str('mail_smtp_host', 253),
                    'mail_smtp_port' => (int)post_str('mail_smtp_port', 5),
                    'mail_smtp_secure' => post_str('mail_smtp_secure', 3),
                    'mail_smtp_user' => post_str('mail_smtp_user', 190),
                ];
                $pass = (string)($_POST['mail_smtp_pass'] ?? '');
                if (!in_array($mail['mail_transport'], MAIL_TRANSPORTS, true)) {
                    $errors['mail_transport'] = t('validation.required');
                }
                if (!valid_email($mail['mail_from'])) {
                    $errors['mail_from'] = t('validation.email');
                }
                if ($mail['mail_reply_to'] !== '' && !valid_email($mail['mail_reply_to'])) {
                    $errors['mail_reply_to'] = t('validation.email');
                }
                if (!in_array($mail['mail_smtp_secure'], SMTP_SECURE, true)) {
                    $mail['mail_smtp_secure'] = '';
                }
                if ($mail['mail_transport'] === 'smtp') {
                    if (!valid_hostname($mail['mail_smtp_host'])) {
                        $errors['mail_smtp_host'] = t('admin.smtp_host_invalid');
                    }
                    if ($mail['mail_smtp_port'] < 1 || $mail['mail_smtp_port'] > 65535) {
                        $errors['mail_smtp_port'] = t('admin.smtp_port_invalid');
                    }
                } elseif ($mail['mail_smtp_port'] < 1 || $mail['mail_smtp_port'] > 65535) {
                    $mail['mail_smtp_port'] = 587;
                }
                if (strlen($pass) > 500 || preg_match('/[\r\n]/', $pass)) {
                    $errors['mail_smtp_pass'] = t('admin.smtp_pass_invalid');
                }
                if (!$errors) {
                    foreach ($mail as $k => $v) {
                        setting_set($k, $v);
                    }
                    if (!empty($_POST['mail_smtp_pass_clear'])) {
                        smtp_password_set(null);
                    } elseif ($pass !== '') {
                        smtp_password_set($pass);
                    }
                    if ($action === 'mail_test') {
                        $ok = send_mail($user['email'], t('admin.mail_test_subject'), t('admin.mail_test_body', ['name' => $user['name']]));
                        $ok ? flash('success', t('admin.mail_test_sent', ['email' => $user['email']]))
                            : flash('error', t('admin.mail_test_failed', ['error' => mail_last_error()]));
                    } else {
                        flash('success', t('admin.mail_saved'));
                    }
                    redirect(url('admin') . '#mail');
                }
                $s = $mail + $s;
                render('admin_settings', compact('s', 'errors'));
                break;
            }
            // Allgemeine Einstellungen
            $new = [
                'base_url' => rtrim(post_str('base_url', 300), '/'),
                'club_name' => post_str('club_name', 120),
                'primary_color' => post_str('primary_color', 7),
                'contact_email' => post_str('contact_email', 190),
                'website' => post_str('website', 300),
                'imprint' => post_str('imprint', 5000),
                'default_lang' => post_str('default_lang', 5),
                'default_retention_days' => (int)post_str('default_retention_days', 3),
                'enabled_langs' => array_values(array_intersect(array_keys(SUPPORTED_LANGS), array_filter((array)($_POST['enabled_langs'] ?? []), 'is_string'))),
            ];
            foreach (array_keys(SUPPORTED_LANGS) as $l) {
                $new['home_title_' . $l] = post_str('home_title_' . $l, 200);
                $new['home_text_' . $l] = post_str('home_text_' . $l, 5000);
                $new['privacy_' . $l] = post_str('privacy_' . $l, 20000);
            }
            if ($new['club_name'] === '') {
                $errors['club_name'] = t('validation.required');
            }
            if ($new['base_url'] === '') {
                $errors['base_url'] = t('validation.required');
            } elseif (!valid_base_url($new['base_url'])) {
                $errors['base_url'] = t('admin.base_url_invalid');
            }
            if (!valid_hex_color($new['primary_color'])) {
                $errors['primary_color'] = t('admin.color_invalid');
            }
            if ($new['contact_email'] !== '' && !valid_email($new['contact_email'])) {
                $errors['contact_email'] = t('validation.email');
            }
            if ($new['website'] !== '' && !preg_match('#^https?://[^\s<>"]+$#i', $new['website'])) {
                $errors['website'] = t('admin.website_invalid');
            }
            if (!$new['enabled_langs']) {
                $errors['enabled_langs'] = t('admin.langs_required');
            } elseif (!in_array($new['default_lang'], $new['enabled_langs'], true)) {
                $errors['default_lang'] = t('admin.default_lang_disabled');
            }
            if ($new['default_retention_days'] < 0 || $new['default_retention_days'] > 90) {
                $errors['default_retention_days'] = t('validation.retention');
            }
            if (!$errors) {
                foreach ($new as $k => $v) {
                    setting_set($k, $v);
                }
                if (!in_array(current_lang(), $new['enabled_langs'], true)) {
                    $_SESSION['lang'] = $new['default_lang'];
                }
                flash('success', t('admin.saved'));
                redirect(url('admin'));
            }
            $s = $new + $s;
        }
        render('admin_settings', compact('s', 'errors'));
        break;

    case 'admin/users':
        $user = require_admin();
        if (is_post()) {
            require_post();
            $uid = (int)post_str('user_id');
            $role = post_str('role', 20);
            $target = db_one('SELECT * FROM users WHERE id = ?', [$uid]) ?? not_found();
            if (post_str('action', 20) === 'delete') {
                if ($uid === (int)$user['id']) {
                    flash('error', t('admin.cannot_delete_self'));
                } else {
                    $moved = user_open_event_count($uid);
                    admin_log($user, $target, 'user_deleted', $moved > 0 ? 'events_transferred=' . $moved : '');
                    delete_user_account($uid, (int)$user['id']);
                    flash('success', t('admin.user_deleted', ['name' => $target['name']])
                        . ($moved > 0 ? ' ' . t('admin.events_transferred', ['count' => $moved]) : ''));
                }
            } elseif (!in_array($role, ROLES, true)) {
                flash('error', t('error.not_found'));
            } elseif ($uid === (int)$user['id'] && $role !== 'admin') {
                flash('error', t('admin.cannot_demote_self'));
            } elseif ($role !== $target['role']) {
                db_exec('UPDATE users SET role = ? WHERE id = ?', [$role, $uid]);
                admin_log($user, $target, 'role_changed', $target['role'] . ' → ' . $role);
                if ($role !== 'user' && $target['role'] === 'user') {
                    send_mail($target['email'], t_lang($target['lang'], 'mail.organizer.subject', ['club' => club_name()]),
                        t_lang($target['lang'], 'mail.organizer.body', ['name' => $target['name'], 'club' => club_name(), 'link' => mail_url('event/new')]));
                }
                flash('success', t('admin.role_changed', ['name' => $target['name'], 'role' => t('role.' . $role)]));
            }
            redirect(url('admin/users', ['q' => get_str('q', 100)]));
        }
        $q = get_str('q', 100);
        $users = $q === ''
            ? db_all('SELECT u.id, u.name, u.email, u.role, u.created_at, u.email_verified_at, (SELECT COUNT(*) FROM events e WHERE e.owner_id = u.id) AS events, (SELECT COUNT(*) FROM events e WHERE e.owner_id = u.id AND e.purged_at IS NULL) AS open_events FROM users u ORDER BY CASE u.role WHEN \'admin\' THEN 0 WHEN \'organizer\' THEN 1 ELSE 2 END, u.name')
            : db_all('SELECT u.id, u.name, u.email, u.role, u.created_at, u.email_verified_at, (SELECT COUNT(*) FROM events e WHERE e.owner_id = u.id) AS events, (SELECT COUNT(*) FROM events e WHERE e.owner_id = u.id AND e.purged_at IS NULL) AS open_events FROM users u WHERE u.name LIKE ? OR u.email LIKE ? ORDER BY u.name', ['%' . $q . '%', '%' . $q . '%']);
        render('admin_users', compact('users', 'q', 'user'));
        break;

    case 'admin/user':
        $user = require_admin();
        $target = db_one('SELECT * FROM users WHERE id = ?', [(int)get_str('id', 12)]) ?? not_found();
        $errors = [];
        $shown = null;
        if (is_post()) {
            require_post();
            $action = post_str('action', 20);
            $adminFull = db_one('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
            // Nach bestätigter Auskunft darf sie 10 Minuten lang ohne erneute Passworteingabe
            // in anderen Formaten heruntergeladen werden (z. B. PDF aus der Druckansicht).
            $grantKey = 'extract_grant_' . (int)$target['id'];
            $granted = $action === 'extract' && post_str('grant', 10) === '1' && ($_SESSION[$grantKey] ?? 0) > time() - 600;
            if (!$granted && !password_verify((string)($_POST['admin_password'] ?? ''), $adminFull['password_hash'])) {
                $errors[$action . '_admin_password'] = t('auth.invalid_password');
            } elseif ($action === 'password') {
                $manual = (string)($_POST['new_password'] ?? '');
                if ((int)$target['id'] === (int)$user['id']) {
                    $errors['password_admin_password'] = t('admin.password_self');
                } elseif ($manual !== '' && ($p = password_problem($manual))) {
                    $errors['new_password'] = $p;
                } else {
                    $new = $manual !== '' ? $manual : generate_password();
                    set_user_password((int)$target['id'], $new, true);
                    $mailed = false;
                    if (!empty($_POST['send_mail'])) {
                        $mailed = send_mail($target['email'], t_lang($target['lang'], 'mail.password_reset.subject'),
                            t_lang($target['lang'], 'mail.password_reset.body', ['name' => $target['name'], 'password' => $new, 'link' => mail_url('login')]));
                    }
                    admin_log($user, $target, 'password_reset', $mailed ? 'mail' : '');
                    // Passwort nur in dieser Antwort anzeigen (nicht in URL, Session oder Protokoll)
                    $shown = ['password' => $new, 'mailed' => $mailed];
                }
            } elseif ($action === 'extract') {
                $format = post_str('format', 5);
                $format = in_array($format, ['html', 'pdf', 'json'], true) ? $format : 'html';
                $lang = post_str('lang', 5);
                $lang = isset(SUPPORTED_LANGS[$lang]) ? $lang : $target['lang'];
                // Die Person wird benachrichtigt, sobald ein Admin ihre Daten einsieht
                // (nicht erneut beim Herunterladen derselben Auskunft in einem anderen Format).
                $notified = null;
                if (!$granted) {
                    $notified = notify_data_extract($user, $target);
                    $_SESSION[$grantKey] = time();
                }
                // Zuerst protokollieren, damit die Auskunft ihre eigene Erstellung enthält
                admin_log($user, $target, 'data_extract', $format . ($notified !== null ? ', notified=' . $notified : ''));
                $extract = user_data_extract((int)$target['id']);
                if ($format === 'json') {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . extract_filename($target, 'json') . '"');
                    echo json_encode($extract, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    exit;
                }
                if ($format === 'pdf') {
                    $pdf = user_extract_pdf($extract, $lang);
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: attachment; filename="' . extract_filename($target, 'pdf') . '"');
                    header('Content-Length: ' . strlen($pdf));
                    echo $pdf;
                    exit;
                }
                render('admin_extract', ['x' => $extract, 'lang' => $lang, 'target' => $target, 'notified' => $notified]);
                break;
            }
        }
        $stats = [
            'events' => (int)db_one('SELECT COUNT(*) c FROM events WHERE owner_id = ?', [$target['id']])['c'],
            'open_events' => user_open_event_count((int)$target['id']),
            'registrations' => (int)db_one('SELECT COUNT(*) c FROM registrations WHERE user_id = ?', [$target['id']])['c'],
            'teams' => (int)db_one('SELECT COUNT(*) c FROM event_team WHERE user_id = ?', [$target['id']])['c'],
            'profile' => (bool)db_one('SELECT 1 FROM profiles WHERE user_id = ?', [$target['id']]),
        ];
        $log = admin_log_for_user((int)$target['id'], 20);
        render('admin_user', compact('user', 'target', 'errors', 'shown', 'stats', 'log'));
        break;

    // ------------------------------------------------------------------ DEV
    case 'dev/mail':
        // Postausgang: bei Versandart „ablegen“ für Admins, auf DEV für alle Angemeldeten
        if (mail_transport() !== 'file') {
            not_found();
        }
        // Nur Admins: der Postausgang enthält Reset-Links und gesetzte Passwörter anderer Konten
        if (!is_admin(require_login())) {
            not_found();
        }
        $mails = [];
        foreach (array_reverse(glob(config('data_dir') . '/mail/*.json') ?: []) as $f) {
            $m = json_decode((string)file_get_contents($f), true);
            if (is_array($m)) {
                $mails[] = $m;
            }
            if (count($mails) >= 50) {
                break;
            }
        }
        render('dev_mail', compact('mails'));
        break;

    default:
        not_found();
}
