<?php
/**
 * View/layout.php — main layout of the FRONT OFFICE.
 * Includes every shared block (frontoffice/includes/) in the right order and injects the
 * page content ($content) in the middle. The pages themselves contain only their own HTML.
 *
 * Variables expected (set by the page before it includes this file):
 *   $title        string  - text of the <title> tab
 *   $currentPage  string  - key of the current page (to mark the active navbar link)
 *   $content      string  - HTML of the page, captured with ob_start() / ob_get_clean()
 *   $bareLayout   bool    - optional: true = no navbar / footer (log in, sign up, error pages)
 */
$currentPage = $currentPage ?? '';
$bareLayout  = $bareLayout ?? false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/frontoffice/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/frontoffice/includes/spinner.php'; ?>
<?php if (!$bareLayout) { require __DIR__ . '/frontoffice/includes/navbar.php'; } ?>

<?= $content ?>

<?php if (!$bareLayout) { require __DIR__ . '/frontoffice/includes/footer.php'; } ?>
<?php require __DIR__ . '/frontoffice/includes/scripts.php'; ?>
</body>
</html>
