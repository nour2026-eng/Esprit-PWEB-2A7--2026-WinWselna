<?php
/**
 * View/frontoffice/face-login.php — log in with the face: email + photo taken by the camera,
 * compared on the SERVER with the profile photo of the account (Face++). Behaviour in js/face.js.
 * Expects: $errors (array), $old (array), $csrfToken, $bannedPopup (bool), $faceReady (bool: Face++ keys set)
 */
$page = 'login'; $title = 'Log in with my face';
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
    <a href="<?= e(url('home')) ?>" class="brand"><span class="logo-disc"><img src="img/logo.svg" alt=""></span><b>WIN WSELNA<i>?</i></b></a>
    <div>
      <p class="ar">وجهك هو كلمة السر</p>
      <h2>Log in with your face.</h2>
      <p style="color:var(--body);max-width:420px">Enter your email, look at the camera and take a photo. It is compared with the profile photo of your account, then deleted: the camera photo is never stored.</p>
    </div>
    <div class="auth-am3"><span class="am3"><img src="img/am3.webp" alt=""></span><small>“Good light, face the camera, no sunglasses.” · 3am Win</small></div>
  </div>
  <div class="auth-form">
    <?php require __DIR__ . '/includes/theme-toggle.php'; ?>
    <form method="POST" action="<?= e(url('face_login')) ?>" data-validate novalidate id="face-form">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="image" value="">
      <span class="kicker">Face login</span>
      <h1>Show us your face</h1>
      <p class="muted">Prefer your password? <a href="<?= e(url('login')) ?>" style="color:var(--flag-t);font-weight:700">Back to log in</a></p>

      <?php require __DIR__ . '/includes/flash.php'; ?>
      <?php if (!$faceReady): ?>
        <div class="alert alert-error" role="alert"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span>Face login is not configured on this server yet (Face++ key missing). Please log in with your password.</span></div>
      <?php endif; ?>
      <?php if (!empty($errors['form'])): ?>
        <div class="alert alert-error" role="alert"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div>
      <?php endif; ?>

      <div class="field<?= isset($errors['email']) ? ' has-error' : '' ?>"><label for="fl-email">Email of your account <span class="req">*</span></label><div class="input-ico"><img class="ico" src="img/ico/mail.svg" alt=""><input id="fl-email" name="email" type="email" class="input" required maxlength="150" autocomplete="email" placeholder="you@example.com" value="<?= e($old['email'] ?? '') ?>"></div><span class="err">Enter a valid email</span><?php if (isset($errors['email'])): ?><span class="err-srv"><?= e($errors['email']) ?></span><?php endif; ?></div>

      <div class="face-cam" data-face-cam>
        <video autoplay playsinline muted hidden></video>
        <img alt="Your photo" hidden>
        <div class="face-guide" hidden></div>
        <div class="face-off"><div><img class="ico" src="img/ico/user.svg" alt="">The camera is off.<br>Click <b style="color:#fff">Open the camera</b> and allow access.</div></div>
      </div>
      <canvas hidden></canvas>

      <div class="face-actions">
        <button type="button" class="btn btn-navy" data-face-start><img class="ico ico-sm" src="img/ico/camera.svg" alt="">Open the camera</button>
        <button type="button" class="btn btn-teal" data-face-shot hidden><img class="ico ico-sm" src="img/ico/check.svg" alt="">Take the photo</button>
        <button type="button" class="btn btn-ghost" data-face-retake hidden>Retake</button>
      </div>
      <button class="btn btn-primary btn-lg" type="submit" style="width:100%" data-face-submit disabled<?= $faceReady ? '' : ' aria-disabled="true"' ?>>Log in with my face</button>
      <p class="muted" style="text-align:center;margin:16px 0 0;font-size:12.5px">No profile photo yet? Log in with your password and add one in your profile. <?= (int) FACE_MAX_ATTEMPTS ?> attempts per 10 minutes.</p>
    </form>
  </div>
</main>

<?php if (!empty($bannedPopup)): ?>
<div class="modal ww-ask open" id="banned-modal" role="alertdialog" aria-modal="true" aria-labelledby="banned-title">
  <div class="modal-backdrop"></div>
  <div class="modal-box ask-box">
    <div class="ask-ico danger"><img class="ico ico-lg" src="img/ico/ban.svg" alt=""></div>
    <h3 id="banned-title">Your account is banned</h3>
    <p class="muted"><?= e(AuthController::BANNED_MESSAGE) ?></p>
    <div class="ask-actions"><a class="btn btn-ghost" href="<?= e(url('home')) ?>">Back to the website</a><button type="button" class="btn btn-primary" data-close>I understand</button></div>
  </div>
</div>
<?php endif; ?>

<div class="toasts"></div>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/face.js?v=<?= filemtime(__DIR__ . '/../js/face.js') ?>"></script>
</body>
</html>
