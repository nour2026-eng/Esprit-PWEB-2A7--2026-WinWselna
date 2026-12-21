<?php
/**
 * View/frontoffice/includes/sos-bell.php — notification bell of the staff (admin topbar, agent navbar).
 * Filled and refreshed by js/sos-staff.js (SOS alerts: banner + sound when a citizen asks for help).
 * Expects: $sosBellClass (class of the button: 'tb-btn' in the back office, 'btn btn-ghost btn-sm' on the website)
 */
?>
<div class="sos-bell-wrap">
  <button type="button" class="<?= e($sosBellClass) ?> sos-bell" aria-label="Notifications" aria-haspopup="true" aria-expanded="false" title="Notifications · SOS alerts"
          data-sos-bell
          data-feed-url="<?= e(url('sos_feed')) ?>"
          data-read-url="<?= e(url('sos_notifications_read')) ?>"
          data-panel-url="<?= e(url('sos_panel')) ?>"
          data-csrf="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <svg class="ico<?= str_contains($sosBellClass, 'btn-sm') ? ' ico-sm' : '' ?>"><use href="img/icons.svg#i-bell"/></svg>
    <span class="sos-bell-count" data-sos-count hidden>0</span>
  </button>
  <div class="sos-menu" data-sos-menu hidden></div>
</div>
