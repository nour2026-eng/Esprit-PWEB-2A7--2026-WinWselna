<?php
/**
 * View/frontoffice/new-password.php — step 3 of the password reset: the new password twice.
 * The router opens this page ONLY after a correct code (PasswordResetController::isVerified()).
 * Expects: $errors (array), $csrfToken (string)
 */
$page = 'login'; $title = 'New password';
$errors = $errors ?? [];
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>

<main class="auth">
  <div class="auth-art">
    <a href="<?= e(url('home')) ?>" class="brand" style="color:#fff"><img src="img/logo-white.svg" alt=""><b>WIN WSELNA<i>?</i></b></a>
    <div>
      <p class="ar">كلمة سر جديدة</p>
      <h2>Almost done.</h2>
      <p style="color:#C9D4E3;max-width:420px">Your code is confirmed. Choose a new password you have not used before: at least 8 characters, with a letter and a digit.</p>
    </div>
    <div class="flex" style="gap:12px"><img src="img/mascot.webp" alt="" style="width:52px;height:52px;border-radius:50%;object-fit:cover;object-position:62% 22%;border:2px solid var(--teal)"><small style="color:#C9D4E3">“A strong password, a safe account.” · 3am Win</small></div>
  </div>
  <div class="auth-form">
    <form method="POST" action="<?= e(url('new_password')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <span class="kicker">Password reset · step 3 of 3</span>
      <h1>Choose a new password</h1>
      <p class="muted">You have <?= (int) RESET_VERIFIED_LIFETIME ?> minutes to save it.</p>

      <?php require __DIR__ . '/includes/flash.php'; ?>
      <?php if (!empty($errors['form'])): ?>
        <div class="alert alert-error" role="alert"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div>
      <?php endif; ?>

      <div class="field<?= $fe('new_password') ?>"><label for="n-pass">New password <span class="req">*</span></label><input id="n-pass" name="new_password" type="password" class="input" required data-strong autocomplete="new-password"><span class="err">8+ characters, a letter and a digit</span><?= $fm('new_password') ?></div>
      <div class="field<?= $fe('new_password_confirm') ?>"><label for="n-pass2">Confirm the new password <span class="req">*</span></label><input id="n-pass2" name="new_password_confirm" type="password" class="input" required data-match="new_password" autocomplete="new-password"><span class="err">Passwords don't match</span><?= $fm('new_password_confirm') ?></div>
      <button class="btn btn-primary btn-lg" type="submit" style="width:100%"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save my new password</button>
    </form>
  </div>
</main>

<div class="toasts"></div>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
