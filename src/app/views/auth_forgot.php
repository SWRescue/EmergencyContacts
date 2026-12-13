<?php $title = t('forgot.title'); ?>
<div class="card narrow">
  <h1><?= h(t('forgot.title')) ?></h1>
  <?php if ($sent): ?>
    <div class="flash flash-success" role="status"><?= h(t('forgot.sent', ['email' => $email, 'minutes' => RESET_TTL_MINUTES])) ?></div>
    <p class="muted"><?= h(t('forgot.sent_hint')) ?></p>
    <p><a class="btn" href="<?= h(url('login')) ?>"><?= h(t('forgot.back_to_login')) ?></a></p>
  <?php else: ?>
    <p class="muted"><?= h(t('forgot.intro')) ?></p>
    <form method="post" action="<?= h(url('forgot')) ?>">
      <?= csrf_field() ?>
      <?= field('email', t('field.email'), $email, $errors, ['type' => 'email', 'required' => true, 'autocomplete' => 'email']) ?>
      <button type="submit" class="btn btn-primary"><?= h(t('forgot.button')) ?></button>
    </form>
    <p class="muted"><a href="<?= h(url('login')) ?>"><?= h(t('forgot.back_to_login')) ?></a></p>
  <?php endif; ?>
</div>
