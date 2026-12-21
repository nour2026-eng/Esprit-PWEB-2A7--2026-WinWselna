<!-- JavaScript (external files only: inline scripts are blocked by the Content-Security-Policy) -->
<script src="js/common.js?v=<?= filemtime(__DIR__ . "/../../js/common.js") ?>"></script>
<script src="js/admin.js?v=<?= filemtime(__DIR__ . "/../../js/admin.js") ?>"></script>
<?php if (AuthController::isStaff()): ?>
<!-- Win Safe SOS: bell + live alerts of the staff (polls ?action=sos_feed) -->
<script src="js/sos-staff.js?v=<?= filemtime(__DIR__ . "/../../js/sos-staff.js") ?>"></script>
<?php endif; ?>
