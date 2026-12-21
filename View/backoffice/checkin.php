<?php
/**
 * View/backoffice/checkin.php — Win Event: CHECK-IN at the entrance (scan of the QR ticket).
 * Scanning fills « Confirm attendance » (ParticipationController::checkIn, rules C1–C6).
 * Expects: $events (EventModel[] that can be checked in), $selected (?EventModel), $arrivals (ParticipationModel[]),
 *          $present (int places checked in), $code (string), $scanned (?ParticipationModel opened from a QR link),
 *          $result (?array last scan result), $csrfToken
 */
$resultStyle = ['ok' => ['alert-success', 'i-check'], 'already' => ['alert-warn', 'i-clock'], 'error' => ['alert-error', 'i-close']];
$eventParam = $selected ? $selected->getId() : 0;
$page = 'checkin'; $title = 'Check-in';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="admin">
<div class="admin-wrap">
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<div class="main">
<?php require __DIR__ . '/includes/topbar.php'; ?>
<main class="content m-event">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Event</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Check-in</span></div>
      <h1><span class="m-dot"></span>Check-in at the entrance</h1>
      <p>Scan the QR code of the ticket: the attendance is confirmed automatically. Check-in opens <?= ParticipationModel::CHECKIN_OPENS_HOURS_BEFORE ?> hours before the start; a ticket is valid only once.</p>
    </div>
    <div class="flex">
      <a class="btn btn-ghost" href="<?= e(url('admin_participations', array_filter(['event' => $eventParam]))) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-users"/></svg>Participants</a>
    </div>
  </div>

  <?php if ($result): [$cls, $ico] = $resultStyle[$result['type']] ?? $resultStyle['error']; ?>
  <!-- ===== Result of the last scan ===== -->
  <div class="alert <?= $cls ?> checkin-result" role="status">
    <svg class="ico"><use href="img/icons.svg#<?= $ico ?>"/></svg>
    <div>
      <b><?= e($result['message']) ?></b>
      <?php if ($result['name'] !== ''): ?>
        <small><?= e($result['name']) ?> · <?= e($result['event']) ?> · <?= (int) $result['seats'] ?> place(s)<?= $result['guests'] ? ' — guests: ' . e(implode(', ', $result['guests'])) : '' ?></small>
        <?php if ($result['access'] && $result['type'] === 'ok'): ?><span class="badge b-info">Accessible access requested</span><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($code !== '' && !$result): ?>
  <!-- ===== Ticket opened from its QR code (phone camera): confirm with one tap ===== -->
  <div class="panel" style="margin-bottom:16px">
    <div class="panel-body">
      <?php if (!$scanned): ?>
        <div class="alert alert-error" style="margin:0"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span>Unknown ticket: this QR code is not a Win Event ticket, or it was replaced by a newer one.</span></div>
      <?php else: ?>
        <div class="flex wrap" style="justify-content:space-between;gap:16px">
          <div>
            <small class="muted">Ticket <?= e(EventDocuments::prettyCode($scanned->getTicketCode())) ?></small>
            <h3 style="margin:4px 0"><?= e($scanned->getUserName()) ?><?= $scanned->getSeats() > 1 ? ' <span class="badge b-gray">+' . ($scanned->getSeats() - 1) . ' guest(s)</span>' : '' ?></h3>
            <p class="muted" style="margin:0"><?= e($scanned->getEventTitle()) ?> · <?= e(date('d M Y · H:i', strtotime($scanned->getEventDate()))) ?></p>
            <?php if ($scanned->getGuests()): ?><p style="margin:6px 0 0;font-size:13.5px">Guests: <?= e(implode(', ', array_map(fn($g) => $g->getFullName(), $scanned->getGuests()))) ?></p><?php endif; ?>
          </div>
          <form method="POST" action="<?= e(url('admin_checkin_confirm')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="code" value="<?= e($scanned->getTicketCode()) ?>">
            <input type="hidden" name="event" value="<?= $scanned->getEventId() ?>">
            <button class="btn btn-teal" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Confirm attendance</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="dash-grid">
    <!-- ===== Scanner ===== -->
    <div class="panel" data-scan-scope>
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-qr"/></svg>Scan a ticket</h3></div>
      <div class="panel-body">
        <form class="flex wrap" method="GET" action="<?= e(BASE_URL) ?>index.php" style="margin-bottom:14px">
          <input type="hidden" name="action" value="admin_checkin">
          <select class="select" name="event" aria-label="Event being checked in" data-autosubmit style="flex:1;min-width:220px">
            <option value="">Any event (no check of the event)</option>
            <?php foreach ($events as $ev): ?>
              <option value="<?= $ev->getId() ?>" <?= $eventParam === $ev->getId() ? 'selected' : '' ?>><?= e(date('d/m H:i', strtotime($ev->getEventDate()))) ?> · <?= e(mb_strimwidth($ev->getTitle(), 0, 50, '…')) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-ghost btn-sm" type="submit">Choose</button>
        </form>

        <div class="qr-scanner" data-qr-scanner>
          <video playsinline muted aria-label="Camera"></video>
          <div class="qr-frame" aria-hidden="true"></div>
          <div class="qr-idle"><svg class="ico"><use href="img/icons.svg#i-qr"/></svg><span>Point the camera at the QR code of the ticket</span></div>
        </div>
        <div class="flex wrap" style="justify-content:space-between;margin-top:10px">
          <button class="btn btn-primary btn-sm" type="button" data-scan-start><svg class="ico ico-sm"><use href="img/icons.svg#i-qr"/></svg>Start the camera</button>
          <small class="muted" data-scan-status>Or scan the ticket with the camera of a phone (logged in as admin): it opens this page.</small>
        </div>

        <div class="divider"></div>
        <form method="POST" action="<?= e(url('admin_checkin_confirm')) ?>" data-checkin-form data-scan-form data-scan-field="code" data-scan-param="code" class="flex wrap">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
          <input type="hidden" name="event" value="<?= $eventParam ?: '' ?>">
          <input class="input" name="code" required autocomplete="off" placeholder="Or type the ticket number: 3F9A-21C0-…" aria-label="Ticket number" style="flex:1;min-width:220px">
          <button class="btn btn-teal btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Check in</button>
        </form>
      </div>
    </div>

    <!-- ===== Live counter of the selected event ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-users"/></svg>Arrivals</h3></div>
      <div class="panel-body">
        <?php if (!$selected): ?>
          <p class="muted" style="margin:0">Choose the event being checked in to see the arrivals and to refuse the tickets of other events.</p>
        <?php else: $rate = $selected->getTaken() > 0 ? (int) round($present / $selected->getTaken() * 100) : 0; ?>
          <b><?= e($selected->getTitle()) ?></b><br><small class="muted"><?= e(date('l d M · H:i', strtotime($selected->getEventDate()))) ?> · <?= e($selected->getPlace()) ?></small>
          <div class="mod-bar" style="--m:var(--teal);margin-top:14px"><div class="lbl"><span>Present</span><b><?= $present ?> / <?= $selected->getTaken() ?> places</b></div><div class="progress"><i data-v="<?= $rate ?>" style="--v:<?= $rate ?>%"></i></div></div>
          <div class="divider"></div>
          <?php if (!$arrivals): ?><p class="muted" style="margin:0">Nobody checked in yet.</p><?php endif; ?>
          <?php foreach ($arrivals as $a): ?>
            <div class="list-row">
              <div class="grow"><h4 style="font-size:14px;margin:0"><?= e($a->getUserName()) ?><?= $a->getSeats() > 1 ? ' <small class="muted">+' . ($a->getSeats() - 1) . '</small>' : '' ?></h4></div>
              <small class="muted"><?= $a->getCheckedInAt() ? e(date('H:i', strtotime($a->getCheckedInAt()))) : '—' ?></small>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</main>
</div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="lib/jsQR.js?v=<?= filemtime(__DIR__ . '/../lib/jsQR.js') ?>"></script>
</body>
</html>
