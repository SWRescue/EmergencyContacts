<?php $title = t('check_mail.title'); ?>
<div class="card narrow">
  <h1><?= h(t('check_mail.title')) ?></h1>
  <div class="flash flash-success" role="status"><?= h(t('check_mail.text', ['email' => $email, 'hours' => VERIFY_TTL_HOURS])) ?></div>
  <p class="muted"><?= h(t('check_mail.hint')) ?></p>
  <p><a class="btn" href="<?= h(url('login')) ?>"><?= h(t('forgot.back_to_login')) ?></a></p>
</div>
