<?php
/**
 * View/layout_admin.php — main layout of the BACK OFFICE (dashboard), visually distinct from the front office.
 * Includes every shared block (backoffice/includes/) in the right order and injects the page content.
 *
 * Variables expected (set by the page before it includes this file):
 *   $title        string  - text of the <title> tab
 *   $currentPage  string  - key of the current page (to mark the active sidebar link)
 *   $content      string  - HTML of the page, captured with ob_start() / ob_get_clean()
 *   $mainClass    string  - optional: module colour class of <main> (e.g. 'm-news')
 *   $mainStyle    string  - optional: inline style of <main>
 *   $modals       string  - optional: HTML of the page's modals (placed outside the layout wrapper)
 */
$currentPage = $currentPage ?? 'dashboard';
$mainClass   = $mainClass ?? '';
$mainStyle   = $mainStyle ?? '';
$modals      = $modals ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/backoffice/includes/head.php'; ?>
</head>
<body class="admin">
<div class="admin-wrap">
<?php require __DIR__ . '/backoffice/includes/sidebar.php'; ?>
<div class="main">
<?php require __DIR__ . '/backoffice/includes/topbar.php'; ?>
<main class="<?= e(trim('content ' . $mainClass)) ?>"<?= $mainStyle !== '' ? ' style="' . e($mainStyle) . '"' : '' ?>>
  <?php require __DIR__ . '/frontoffice/includes/flash.php'; ?>
<?= $content ?>
</main>
<?php require __DIR__ . '/backoffice/includes/footer.php'; ?>
</div>
</div>
<?= $modals ?>
<?php require __DIR__ . '/backoffice/includes/scripts.php'; ?>
</body>
</html>
