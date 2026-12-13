<?php
/** Datenschutzauskunft (Art. 25 DSG) als Druckansicht, in der Sprache der betroffenen Person. */
$T = fn(string $k, array $v = []) => t_lang($lang, $k, $v);
$title = $T('extract.title') . ' – ' . $x['account']['name'];
$yesNo = fn($b) => $b ? $T('common.yes') : $T('common.no');

$showData = function (array $d) use ($T): void {
    echo '<h4>' . h($T('form.person')) . '</h4><dl class="facts">';
    foreach (array_merge(PERSON_FIELDS, ['notify_email']) as $f) {
        $v = (string)($d[$f] ?? '');
        echo '<dt>' . h($T('field.' . $f)) . '</dt><dd class="pre">' . ($v !== '' ? h($f === 'birthdate' ? format_date($v) : $v) : '<span class="muted">–</span>') . '</dd>';
    }
    echo '</dl><h4>' . h($T('form.contacts')) . '</h4>';
    $any = false;
    foreach ($d['contacts'] ?? [] as $i => $c) {
        if (trim(implode('', $c)) === '') {
            continue;
        }
        $any = true;
        echo '<p><strong>' . h($T('form.contact_n', ['n' => $i + 1])) . ':</strong> ' . h(implode(' · ', array_filter([$c['name'], $c['relation'], $c['phone'], $c['email']], fn($s) => $s !== ''))) . '</p>';
    }
    if (!$any) {
        echo '<p class="muted">–</p>';
    }
    echo '<h4>' . h($T('form.medical')) . '</h4>';
    if (!empty($d['no_medical'])) {
        echo '<p>' . h($T('field.no_medical')) . '</p>';
    }
    echo '<dl class="facts">';
    foreach (MEDICAL_FIELDS as $f) {
        $v = (string)($d[$f] ?? '');
        echo '<dt>' . h($T('field.' . $f)) . '</dt><dd class="pre">' . ($v !== '' ? h($v) : '<span class="muted">–</span>') . '</dd>';
    }
    echo '</dl>';
};
?>
<div class="page-head no-print">
  <h1><?= h($T('extract.title')) ?></h1>
  <div class="actions">
    <form method="post" action="<?= h(url('admin/user', ['id' => $target['id']])) ?>" class="inline">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="extract"><input type="hidden" name="grant" value="1">
      <input type="hidden" name="format" value="pdf"><input type="hidden" name="lang" value="<?= h($lang) ?>">
      <button type="submit" class="btn btn-primary"><?= h(t('admin.extract_download_pdf')) ?></button>
    </form>
    <button type="button" class="btn" data-print><?= h(t('common.print')) ?></button>
    <a class="btn" href="<?= h(url('admin/user', ['id' => $target['id']])) ?>"><?= h(t('common.back')) ?></a>
  </div>
</div>
<?php if (isset($notified)): ?>
  <div class="flash <?= $notified > 0 ? 'flash-info' : 'flash-error' ?> no-print" role="status"><?= h($notified > 0 ? t('admin.extract_notified', ['count' => $notified]) : t('admin.extract_not_notified')) ?></div>
<?php endif; ?>
<p class="hint no-print"><?= h(t('admin.extract_print_hint')) ?></p>

<article class="extract" lang="<?= h($lang) ?>">
  <header class="extract-head">
    <h1><?= h($T('extract.title')) ?></h1>
    <p><?= h($T('extract.subtitle', ['name' => $x['account']['name'], 'club' => $x['controller']['name']])) ?></p>
    <p class="muted"><?= h($T('extract.generated', ['date' => format_datetime($x['generated_at'])])) ?></p>
  </header>

  <section>
    <h2>1. <?= h($T('extract.controller')) ?></h2>
    <dl class="facts">
      <dt><?= h($T('field.name')) ?></dt><dd><?= h($x['controller']['name']) ?></dd>
      <?php if ($x['controller']['contact_email'] !== ''): ?><dt><?= h($T('field.email')) ?></dt><dd><?= h($x['controller']['contact_email']) ?></dd><?php endif; ?>
      <?php if ($x['controller']['website'] !== ''): ?><dt><?= h($T('admin.website')) ?></dt><dd><?= h($x['controller']['website']) ?></dd><?php endif; ?>
      <?php if ($x['controller']['imprint'] !== ''): ?><dt><?= h($T('legal.imprint')) ?></dt><dd class="pre"><?= h($x['controller']['imprint']) ?></dd><?php endif; ?>
    </dl>
  </section>

  <section>
    <h2>2. <?= h($T('extract.account')) ?></h2>
    <dl class="facts">
      <dt><?= h($T('field.name')) ?></dt><dd><?= h($x['account']['name']) ?></dd>
      <dt><?= h($T('field.email')) ?></dt><dd><?= h($x['account']['email']) ?></dd>
      <dt><?= h($T('admin.language')) ?></dt><dd><?= h(SUPPORTED_LANGS[$x['account']['language']] ?? $x['account']['language']) ?></dd>
      <dt><?= h($T('admin.role')) ?></dt><dd><?= h($T('role.' . $x['account']['role'])) ?></dd>
      <dt><?= h($T('admin.created_at')) ?></dt><dd><?= h(format_datetime($x['account']['created_at'])) ?></dd>
      <dt><?= h($T('field.password')) ?></dt><dd><?= h($T('extract.password_hashed')) ?></dd>
    </dl>
  </section>

  <section>
    <h2>3. <?= h($T('extract.profile')) ?></h2>
    <?php if ($x['profile']): ?>
      <p class="muted"><?= h($T('extract.updated', ['date' => format_datetime($x['profile']['updated_at'])])) ?></p>
      <?php $showData($x['profile']['data']); ?>
    <?php else: ?>
      <p class="muted"><?= h($T('extract.none')) ?></p>
    <?php endif; ?>
  </section>

  <section>
    <h2>4. <?= h($T('extract.registrations')) ?></h2>
    <?php if (!$x['registrations']): ?><p class="muted"><?= h($T('extract.none')) ?></p><?php endif; ?>
    <?php foreach ($x['registrations'] as $r): $e = $r['event']; ?>
      <div class="extract-item">
        <h3><?= h($e['title']) ?></h3>
        <p><?= h(format_date($e['starts_on'])) ?><?= $e['ends_on'] !== $e['starts_on'] ? ' – ' . h(format_date($e['ends_on'])) : '' ?><?= $e['location'] !== '' ? ' · ' . h($e['location']) : '' ?>
          <?php if ($e['organizer']): ?> · <?= h($T('extract.organizer', ['name' => $e['organizer']])) ?><?php endif; ?></p>
        <p class="muted"><?= h($T('extract.registered', ['created' => format_datetime($r['created_at']), 'updated' => format_datetime($r['updated_at'])])) ?>
          · <?= h($T($e['team_access_active'] ? 'extract.access_until' : 'extract.access_ended', ['date' => format_date($e['team_access_until'])])) ?></p>
        <?php $showData($r['data']); ?>
        <h4><?= h($T('extract.access_log')) ?></h4>
        <?php if (!$r['access_log']): ?>
          <p class="muted"><?= h($T('extract.no_access')) ?></p>
        <?php else: ?>
          <table><thead><tr><th><?= h($T('admin.log_when')) ?></th><th><?= h($T('admin.log_who')) ?></th><th><?= h($T('extract.reason')) ?></th><th><?= h($T('extract.notified')) ?></th></tr></thead><tbody>
          <?php foreach ($r['access_log'] as $a): ?>
            <tr><td><?= h(format_datetime($a['accessed_at'])) ?></td><td><?= h($a['accessed_by']) ?></td><td><?= h($a['reason']) ?></td><td><?= h($yesNo($a['notified'])) ?></td></tr>
          <?php endforeach; ?>
          </tbody></table>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>

  <section>
    <h2>5. <?= h($T('extract.teams')) ?></h2>
    <?php if (!$x['team_memberships']): ?><p class="muted"><?= h($T('extract.none')) ?></p><?php else: ?>
      <table><thead><tr><th><?= h($T('extract.event')) ?></th><th><?= h($T('extract.date')) ?></th><th><?= h($T('admin.role')) ?></th><th><?= h($T('extract.since')) ?></th></tr></thead><tbody>
      <?php foreach ($x['team_memberships'] as $m): ?>
        <tr><td><?= h($m['event']) ?></td><td><?= h(format_date($m['starts_on'])) ?></td><td><?= h($T($m['role'] === 'owner' ? 'extract.team_owner' : 'extract.team_member')) ?></td><td><?= h(format_datetime($m['added_at'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    <?php endif; ?>
  </section>

  <section>
    <h2>6. <?= h($T('extract.own_accesses')) ?></h2>
    <?php if (!$x['emergency_accesses_as_team_member']): ?><p class="muted"><?= h($T('extract.none')) ?></p><?php else: ?>
      <p class="hint"><?= h($T('extract.own_accesses_hint')) ?></p>
      <table><thead><tr><th><?= h($T('admin.log_when')) ?></th><th><?= h($T('extract.event')) ?></th><th><?= h($T('extract.reason')) ?></th></tr></thead><tbody>
      <?php foreach ($x['emergency_accesses_as_team_member'] as $a): ?>
        <tr><td><?= h(format_datetime($a['accessed_at'])) ?></td><td><?= h($a['event']) ?></td><td><?= h($a['reason']) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    <?php endif; ?>
  </section>

  <section>
    <h2>7. <?= h($T('extract.admin_actions')) ?></h2>
    <?php if (!$x['admin_actions']): ?><p class="muted"><?= h($T('extract.none')) ?></p><?php else: ?>
      <table><thead><tr><th><?= h($T('admin.log_when')) ?></th><th><?= h($T('admin.log_who')) ?></th><th><?= h($T('admin.log_what')) ?></th></tr></thead><tbody>
      <?php foreach ($x['admin_actions'] as $a): ?>
        <tr><td><?= h(format_datetime($a['at'])) ?></td><td><?= h($a['by']) ?></td><td><?= h($T('admin.action.' . $a['action'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    <?php endif; ?>
  </section>

  <section>
    <h2>8. <?= h($T('extract.processing')) ?></h2>
    <dl class="facts facts-wide">
      <dt><?= h($T('extract.purpose')) ?></dt><dd><?= h($T('extract.purpose_text')) ?></dd>
      <dt><?= h($T('extract.origin')) ?></dt><dd><?= h($T('extract.origin_text')) ?></dd>
      <dt><?= h($T('extract.recipients')) ?></dt><dd><?= h($T('extract.recipients_text')) ?></dd>
      <dt><?= h($T('extract.retention')) ?></dt><dd><?= h($T('extract.retention_text')) ?></dd>
      <dt><?= h($T('extract.security')) ?></dt><dd><?= h($T('extract.security_text')) ?></dd>
      <dt><?= h($T('extract.automated')) ?></dt><dd><?= h($T('extract.automated_text')) ?></dd>
      <dt><?= h($T('extract.rights')) ?></dt><dd><?= h($T('extract.rights_text', ['contact' => $x['controller']['contact_email'] ?: $x['controller']['name']])) ?></dd>
    </dl>
    <?php $privacy = setting_text('privacy', $lang); if ($privacy !== ''): ?>
      <h3><?= h($T('legal.privacy')) ?></h3>
      <div class="pre"><?= h($privacy) ?></div>
    <?php endif; ?>
  </section>
</article>
