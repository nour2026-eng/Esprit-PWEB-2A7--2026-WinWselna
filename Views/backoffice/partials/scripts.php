<!-- JavaScript (external files only: inline scripts are blocked by the Content-Security-Policy) -->
<script src="js/common.js?v=<?= filemtime(__DIR__ . "/../../assets/js/common.js") ?>"></script>
<script src="js/admin.js?v=<?= filemtime(__DIR__ . "/../../assets/js/admin.js") ?>"></script>
<?php foreach ($pageScripts ?? [] as $js): /* extra script of one page, e.g. lib/jsQR.js on the check-in page */ ?>
<script src="<?= e($js) ?>?v=<?= filemtime(__DIR__ . '/../../assets/' . $js) ?>"></script>
<?php endforeach; ?>
