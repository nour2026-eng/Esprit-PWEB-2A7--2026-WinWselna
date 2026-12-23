<?php /* Topbar — shows the logged-in user (from the session, escaped) */ ?>
<header class="topbar">
  <button class="sb-toggle" aria-label="Open menu"><svg class="ico"><use href="img/icons.svg#i-menu"/></svg></button>
  <div class="tb-actions">
    <?php require __DIR__ . '/../../frontoffice/includes/theme-toggle.php'; ?>
    <?= Lang::switcher() ?>
    <?php $sosBellClass = 'tb-btn'; require __DIR__ . '/../../frontoffice/includes/sos-bell.php'; ?>
    <a href="<?= e(url('home')) ?>" class="tb-btn" title="View the website"><img class="ico" src="img/ico/globe.svg" alt=""></a>
    <a href="<?= e(url('logout')) ?>" class="tb-btn" title="Log out"><img class="ico" src="img/ico/logout.svg" alt=""></a>
    <a href="<?= e(url('admin_profile')) ?>" class="tb-user" title="My profile">
      <?= avatar((int) ($_SESSION['user_id'] ?? 0), $_SESSION['image'] ?? null, mb_strtoupper(mb_substr($_SESSION['full_name'] ?? '?', 0, 1)), 'background:linear-gradient(135deg,var(--flag),var(--flag-deep))') ?>
      <div><b><?= e($_SESSION['full_name'] ?? '') ?></b><small><?= e($_SESSION['role'] ?? '') ?></small></div>
    </a>
  </div>
</header>
