<?php
$title = $target['name'];
$self = (int)$target['id'] === (int)$user['id'];
$err = fn(string $k) => isset($errors[$k]) ? '<small class="error">' . h($errors[$k]) . '</small>' : '';
?>
<div class="page-head">
  <h1><?= h($target['name']) ?></h1>
  <a class="btn" href="<?= h(url('admin/users')) ?>"><?= h(t('admin.users_title')) ?></a>
</div>

<section class="card">
  <dl class="facts">
    <dt><?= h(t('field.email')) ?></dt><dd><?= h($target['email']) ?></dd>
    <dt><?= h(t('admin.role')) ?></dt><dd><?= h(t('role.' . $target['role'])) ?></dd>
    <dt><?= h(t('admin.language')) ?></dt><dd><?= h(SUPPORTED_LANGS[$target['lang']] ?? $target['lang']) ?></dd>
    <dt><?= h(t('admin.created_at')) ?></dt><dd><?= h(format_datetime($target['created_at'])) ?></dd>
    <dt><?= h(t('admin.stats')) ?></dt>
    <dd><?= h(t('admin.stats_text', ['regs' => $stats['registrations'], 'events' => $stats['events'], 'teams' => $stats['teams']])) ?>
      · <?= h($stats['profile'] ? t('admin.profile_yes') : t('admin.profile_no')) ?></dd>
    <?php if ((int)$target['must_change_password'] === 1): ?><dt><?= h(t('field.password')) ?></dt><dd class="warn"><?= h(t('admin.must_change_pending')) ?></dd><?php endif; ?>
  </dl>
</section>

<section class="card" id="password">
  <h2><?= h(t('admin.password_title')) ?></h2>
  <?php if ($shown): ?>
    <div class="flash flash-success" role="status">
      <p><?= h(t('admin.password_set')) ?></p>
      <div class="copy-row"><input type="text" id="newpw" class="secret" value="<?= h($shown['password']) ?>" readonly aria-label="<?= h(t('field.new_password')) ?>">
        <button type="button" class="btn btn-small" data-copy="newpw" data-copied="<?= h(t('common.copied')) ?>"><?= h(t('common.copy')) ?></button></div>
      <p class="hint"><?= h($shown['mailed'] ? t('admin.password_mailed', ['email' => $target['email']]) : t('admin.password_show_once')) ?></p>
    </div>
  <?php endif; ?>
  <?php if ($self): ?>
    <p class="muted"><?= h(t('admin.password_self')) ?> <a href="<?= h(url('account')) ?>#password"><?= h(t('nav.account')) ?></a></p>
  <?php else: ?>
  <p class="hint"><?= h(t('admin.password_intro')) ?></p>
  <form method="post" action="<?= h(url('admin/user', ['id' => $target['id']])) ?>#password" class="narrow-form" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <?= field('new_password', t('field.new_password'), '', $errors, ['type' => 'password', 'autocomplete' => 'new-password', 'hint' => t('admin.password_empty_generates')]) ?>
    <label class="check"><input type="checkbox" name="send_mail" value="1"> <?= h(t('admin.password_send_mail', ['email' => $target['email']])) ?></label>
    <div class="field<?= isset($errors['password_admin_password']) ? ' has-error' : '' ?>">
      <label for="f_pw_admin"><?= h(t('admin.confirm_own_password')) ?></label>
      <input type="password" id="f_pw_admin" name="admin_password" required autocomplete="current-password">
      <?= $err('password_admin_password') ?>
    </div>
    <button type="submit" class="btn"><?= h(t('admin.password_button')) ?></button>
  </form>
  <?php endif; ?>
</section>

<section class="card" id="extract">
  <h2><?= h(t('admin.extract_title')) ?></h2>
  <p class="hint"><?= h(t('admin.extract_intro')) ?></p>
  <form method="post" action="<?= h(url('admin/user', ['id' => $target['id']])) ?>" class="narrow-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="extract">
    <div class="row2">
      <?= field('lang', t('admin.language'), $target['lang'], $errors, ['type' => 'select', 'options' => SUPPORTED_LANGS]) ?>
      <?= field('format', t('admin.extract_format'), 'html', $errors, ['type' => 'select', 'options' => ['html' => t('admin.extract_html'), 'pdf' => t('admin.extract_pdf'), 'json' => t('admin.extract_json')]]) ?>
    </div>
    <div class="field<?= isset($errors['extract_admin_password']) ? ' has-error' : '' ?>">
      <label for="f_ex_admin"><?= h(t('admin.confirm_own_password')) ?></label>
      <input type="password" id="f_ex_admin" name="admin_password" required autocomplete="current-password">
      <?= $err('extract_admin_password') ?>
    </div>
    <button type="submit" class="btn"><?= h(t('admin.extract_button')) ?></button>
  </form>
</section>

<?php if (!$self): ?>
<section class="card danger">
  <h2><?= h(t('account.delete_title')) ?></h2>
  <p><?= h(t('admin.delete_hint')) ?></p>
  <form method="post" action="<?= h(url('admin/users')) ?>" data-confirm="<?= h(t('admin.delete_confirm', ['name' => $target['name'], 'email' => $target['email']]) . ($stats['open_events'] > 0 ? ' ' . t('admin.delete_confirm_events', ['count' => $stats['open_events']]) : '')) ?>">
    <?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$target['id'] ?>"><input type="hidden" name="action" value="delete">
    <button type="submit" class="btn btn-danger"><?= h(t('admin.delete_user')) ?></button>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <h2><?= h(t('admin.log_title')) ?></h2>
  <?php if (!$log): ?>
    <p class="muted"><?= h(t('admin.log_empty')) ?></p>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th><?= h(t('admin.log_when')) ?></th><th><?= h(t('admin.log_who')) ?></th><th><?= h(t('admin.log_what')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($log as $l): ?>
      <tr><td><?= h(format_datetime($l['created_at'])) ?></td><td><?= h($l['admin_name']) ?></td><td><?= h(t('admin.action.' . $l['action'])) ?><?= $l['detail'] !== '' ? ' <span class="muted">(' . h($l['detail']) . ')</span>' : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
