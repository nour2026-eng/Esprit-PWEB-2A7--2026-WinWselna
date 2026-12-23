<?php
/**
 * View/frontoffice/reset-password.php — step 2 of the password reset: the code received by email.
 * If the code is correct the router opens step 3 (new-password.php); otherwise this page shows the error.
 * Expects: $errors (array), $csrfToken (string), $maskedEmail (string)
 */
$page = 'login'; $title = 'Enter your code';
$errors = $errors ?? [];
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
    <a href="<?= e(url('home')) ?>" class="brand"><span class="logo-disc"><img src="img/logo.svg" alt=""></span><b>WIN WSELNA<i>?</i></b></a>
    <div>
      <p class="ar">شوف الإيمايل متاعك</p>
      <h2>Check your inbox.</h2>
      <p style="color:var(--body);max-width:420px">We sent a 6-digit code<?= $maskedEmail !== '' ? ' to <b style="color:var(--ink)">' . e($maskedEmail) . '</b>' : '' ?>. It is valid <?= (int) RESET_CODE_LIFETIME ?> minutes and works only once.</p>
    </div>
    <div class="auth-am3"><span class="am3"><img src="img/am3.webp" alt=""></span><small>“Never share this code with anyone.” · 3am Win</small></div>
  </div>
  <div class="auth-form">
    <?php require __DIR__ . '/includes/theme-toggle.php'; ?>
    <form method="POST" action="<?= e(url('reset_password')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <span class="kicker">Password reset · step 2 of 3</span>
      <h1>Enter your code</h1>
      <p class="muted">Wrong email? <a href="<?= e(url('forgot_password')) ?>" style="color:var(--flag-t);font-weight:700">Start again</a></p>

      <?php require __DIR__ . '/includes/flash.php'; ?>
      <?php if (!empty($errors['form'])): ?>
        <div class="alert alert-error" role="alert"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div>
      <?php endif; ?>

      <div class="field<?= isset($errors['code']) ? ' has-error' : '' ?>"><label for="r-code">Code received by email <span class="req">*</span></label><input id="r-code" name="code" class="input" required data-digits data-min="6" data-max="6" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="••••••" style="letter-spacing:.5em;font-size:22px;font-weight:700;text-align:center"><span class="err">The 6 digits of the code</span><?php if (isset($errors['code'])): ?><span class="err-srv"><?= e($errors['code']) ?></span><?php endif; ?></div>
      <button class="btn btn-primary btn-lg" type="submit" style="width:100%"><img class="ico ico-sm" src="img/ico/check.svg" alt="">Confirm the code</button>
    </form>
    <!-- separate form: ask for a new code -->
    <form method="POST" action="<?= e(url('reset_resend')) ?>" style="text-align:center;margin-top:16px">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <span class="muted" style="font-size:13px">No email after a minute?</span>
      <button type="submit" class="btn btn-ghost btn-sm" style="margin-inline-start:6px"><img class="ico ico-sm" src="img/ico/send.svg" alt="">Send a new code</button>
    </form>
  </div>
</main>

<div class="toasts"></div>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
