<?php
/**
 * View/frontoffice/forgot-password.php — step 1 of the password reset: the email of the account.
 * Expects: $errors (array), $old (array), $csrfToken (string), $bannedPopup (bool)
 */
$page = 'login'; $title = 'Forgot password';
$errors = $errors ?? []; $old = $old ?? [];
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
      <p class="ar">نسيت كلمة السر؟ ما فما مشكل</p>
      <h2>Forgot your password?</h2>
      <p style="color:#C9D4E3;max-width:420px">Enter the email of your account: we send you a 6-digit code, valid <?= (int) RESET_CODE_LIFETIME ?> minutes, to choose a new password.</p>
    </div>
    <div class="flex" style="gap:12px"><img src="img/mascot.webp" alt="" style="width:52px;height:52px;border-radius:50%;object-fit:cover;object-position:62% 22%;border:2px solid var(--teal)"><small style="color:#C9D4E3">“It happens to everyone.” · 3am Win</small></div>
  </div>
  <div class="auth-form">
    <form method="POST" action="<?= e(url('forgot_password')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <span class="kicker">Password reset · step 1 of 2</span>
      <h1>Find your account</h1>
      <p class="muted">Remembered it? <a href="<?= e(url('login')) ?>" style="color:var(--red);font-weight:700">Back to log in</a></p>

      <?php require __DIR__ . '/includes/flash.php'; ?>
      <?php if (!empty($errors['form'])): ?>
        <div class="alert alert-error" role="alert"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div>
      <?php endif; ?>

      <div class="field<?= isset($errors['email']) ? ' has-error' : '' ?>"><label for="f-email">Email of your account <span class="req">*</span></label><div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-mail"/></svg><input id="f-email" name="email" type="email" class="input" required maxlength="150" autocomplete="email" placeholder="you@example.com" value="<?= e($old['email'] ?? '') ?>"></div><span class="err">Enter a valid email</span><?php if (isset($errors['email'])): ?><span class="err-srv"><?= e($errors['email']) ?></span><?php endif; ?></div>
      <button class="btn btn-primary btn-lg" type="submit" style="width:100%"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg>Send me a code</button>
      <p class="muted" style="text-align:center;margin:18px 0 0;font-size:13px">The email comes from Win Wselna?. Check your spam folder if you don't see it.</p>
    </form>
  </div>
</main>

<?php if (!empty($bannedPopup)): ?>
<div class="modal ww-ask open" id="banned-modal" role="alertdialog" aria-modal="true" aria-labelledby="banned-title">
  <div class="modal-backdrop"></div>
  <div class="modal-box ask-box">
    <div class="ask-ico danger"><svg class="ico ico-lg"><use href="img/icons.svg#i-ban"/></svg></div>
    <h3 id="banned-title">Your account is banned</h3>
    <p class="muted"><?= e(AuthController::BANNED_MESSAGE) ?></p>
    <div class="ask-actions"><a class="btn btn-ghost" href="<?= e(url('home')) ?>">Back to the website</a><button type="button" class="btn btn-primary" data-close>I understand</button></div>
  </div>
</div>
<?php endif; ?>

<div class="toasts"></div>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
