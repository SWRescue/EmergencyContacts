<?php $title = t('reset.title'); ?>
<div class="card narrow">
  <h1><?= h(t('reset.title')) ?></h1>
  <?php if (!$reset): ?>
    <div class="flash flash-error" role="alert"><?= h(t('reset.invalid')) ?></div>
    <p><a class="btn" href="<?= h(url('forgot')) ?>"><?= h(t('reset.request_new')) ?></a></p>
  <?php else: ?>
    <p class="muted"><?= h(t('reset.intro', ['email' => $reset['email']])) ?></p>
    <form method="post" action="<?= h(url('reset', ['t' => $token])) ?>">
      <?= csrf_field() ?>
      <input type="text" name="username" value="<?= h($reset['email']) ?>" autocomplete="username" hidden>
      <?= field('password', t('field.new_password'), '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'hint' => t('auth.password_hint')]) ?>
      <?= field('password2', t('field.password_repeat'), '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
      <button type="submit" class="btn btn-primary"><?= h(t('reset.button')) ?></button>
    </form>
  <?php endif; ?>
</div>
