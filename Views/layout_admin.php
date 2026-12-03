<?php
/**
 * Views/layout_admin.php — main layout of the BACK OFFICE (dashboard), visually distinct from the front office.
 * Includes every shared block (backoffice/partials/) in the right order and injects the page content.
 *
 * Variables expected (given by Controller::render(): set by the page or by the router):
 *   $title        string  - text of the <title> tab
 *   $currentPage  string  - key of the current page (to mark the active sidebar link)
 *   $content      string  - HTML of the page, captured by Controller::render() (Controllers/Controller.php)
 *   $mainClass    string  - optional: module colour class of <main> (e.g. 'm-news')
 *   $mainStyle    string  - optional: inline style of <main>
 *   $modals       string  - optional: HTML of the page's modals (placed outside the layout wrapper)
 *   $pageScripts  array   - optional: extra JS files of the page, relative to Views/assets/ (e.g. ['lib/jsQR.js'])
 */
$currentPage = $currentPage ?? 'dashboard';
$mainClass   = $mainClass ?? '';
$mainStyle   = $mainStyle ?? '';
$modals      = $modals ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/backoffice/partials/head.php'; ?>
</head>
<body class="admin">
<div class="admin-wrap">
<?php require __DIR__ . '/backoffice/partials/sidebar.php'; ?>
<div class="main">
<?php require __DIR__ . '/backoffice/partials/header.php'; ?>
<main class="<?= e(trim('content ' . $mainClass)) ?>"<?= $mainStyle !== '' ? ' style="' . e($mainStyle) . '"' : '' ?>>
  <?php require __DIR__ . '/frontoffice/includes/flash.php'; ?>
<?= $content ?>
</main>
<?php require __DIR__ . '/backoffice/partials/footer.php'; ?>
</div>
</div>
<?= $modals ?>
<?php require __DIR__ . '/backoffice/partials/scripts.php'; ?>
</body>
</html>
