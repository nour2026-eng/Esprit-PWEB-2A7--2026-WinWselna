<?php
/* One-time message stored in the session by the router (success / error). Everything is escaped. */
$flashMsg = flash();
if ($flashMsg): ?>
<div class="alert alert-<?= $flashMsg['type'] === 'success' ? 'success' : 'error' ?>" role="status">
  <?= ico($flashMsg['type'] === 'success' ? 'check' : 'close', 'ico') ?>
  <span><?= e($flashMsg['message']) ?></span>
</div>
<?php endif; ?>
