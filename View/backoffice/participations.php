<?php
/**
 * View/backoffice/participations.php — Participations (Win Event, entity 2), JOIN events + users.
 * Use cases: List participants (filter by event) with their form (phone, guests, note, accessibility)
 * · Confirm attendance (by hand here, or by scanning the QR ticket: admin_checkin) · export the sign-in sheet (CSV, one line per guest).
 * Expects: $participations (ParticipationModel[]), $events (EventModel[]), $selected (?EventModel),
 *          $stats (array), $filters (array event_id/status/q), $csrfToken
 */
$statusBadge = ['ACTIVE' => 'b-ok', 'WAITLIST' => 'b-warn', 'CANCELED' => 'b-gray'];
$filtered = $filters['event_id'] || $filters['status'] !== '' || $filters['q'] !== '';
$page = 'participations'; $title = 'Participations';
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
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Event</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Participations</span></div>
      <h1><span class="m-dot"></span>Participations</h1>
      <p>Entity 2 of Win Event · a client (user_id) registered to an event (event_id) — JOIN ON participations.event_id. Admins confirm attendance.</p>
    </div>
    <div class="flex">
      <a class="btn btn-ghost" href="<?= e(url('admin_events')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-event"/></svg>Events</a>
      <?php if ($selected): ?>
        <?php if (strtotime($selected->getEventDate()) <= time()): ?>
        <form method="POST" action="<?= e(url('admin_participation_certificate')) ?>" onsubmit="return confirm('Send the certificate of participation to every citizen marked present (mail + SMS)?')">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="event" value="<?= $selected->getId() ?>">
          <button class="btn btn-teal" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg>Send certificates to present citizens</button>
        </form>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('admin_checkin', ['event' => $selected->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-qr"/></svg>Check-in (scan)</a>
        <a class="btn btn-primary" href="<?= e(url('admin_participations_export', ['event' => $selected->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export sign-in sheet (CSV)</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($selected): ?>
  <!-- ===== Selected event ===== -->
  <div class="panel" style="margin-bottom:16px">
    <div class="panel-body flex wrap" style="justify-content:space-between">
      <div><b><?= e($selected->getTitle()) ?></b><br><small class="muted"><?= e(date('l d M Y · H:i', strtotime($selected->getEventDate()))) ?> · <?= e($selected->getPlace()) ?></small></div>
      <div class="sum-chips" style="margin:0">
        <div class="sum-chip" style="--c:var(--teal)"><i></i><b><?= $selected->getTaken() ?>/<?= $selected->getCapacity() ?></b>places taken</div>
        <div class="sum-chip" style="--c:var(--gold)"><i></i><b><?= $selected->getWaiting() ?></b>waiting</div>
        <div class="sum-chip" style="--c:var(--c-event)"><i></i><b><?= $selected->fillRate() ?>%</b>full</div>
      </div>
    </div>
  </div>
  <?php else: ?>
  <div class="sum-chips">
    <div class="sum-chip" style="--c:var(--teal)"><i></i><b><?= $stats['registrations'] ?></b>registrations</div>
    <div class="sum-chip" style="--c:var(--gold)"><i></i><b><?= $stats['waitlist'] ?></b>on waiting lists</div>
    <div class="sum-chip" style="--c:var(--c-news)"><i></i><b><?= $stats['attendanceRate'] ?>%</b>attendance rate (past events)</div>
  </div>
  <?php endif; ?>

  <div class="panel" data-table>
    <form class="table-tools" method="GET" action="<?= e(BASE_URL) ?>index.php">
      <input type="hidden" name="action" value="admin_participations">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Citizen name or email…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <div class="flex">
        <select class="select" name="event" aria-label="Event"><option value="">All events</option><?php foreach ($events as $ev): ?><option value="<?= $ev->getId() ?>" <?= $filters['event_id'] === $ev->getId() ? 'selected' : '' ?>><?= e(date('d/m/Y', strtotime($ev->getEventDate()))) ?> · <?= e(mb_strimwidth($ev->getTitle(), 0, 40, '…')) ?></option><?php endforeach; ?></select>
        <select class="select" name="status" aria-label="Status"><option value="">All statuses</option><?php foreach (ParticipationModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Filter</button>
        <?php if ($filtered): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin_participations')) ?>">Reset</a><?php endif; ?>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>ID</th><th>Citizen</th><th>Event</th><th>Registered</th><th>Status</th><th>Attended</th><th class="no-sort" style="text-align:right">Attendance · certificate</th></tr></thead>
        <tbody>
        <?php foreach ($participations as $p):
          // R14 — attendance from 2 hours before the start (same rule as the QR check-in)
          $canMark = $p->getStatus() === 'ACTIVE' && strtotime($p->getEventDate()) - time() <= ParticipationModel::CHECKIN_OPENS_HOURS_BEFORE * 3600; ?>
          <tr>
            <td class="strong"><?= $p->getId() ?></td>
            <td class="ev-wrap"><b><?= e($p->getUserName()) ?></b>
              <?php if ($p->getSeats() > 1): ?><span class="badge b-gray" title="Places taken by this registration">+<?= $p->getSeats() - 1 ?> guest<?= $p->getSeats() > 2 ? 's' : '' ?></span><?php endif; ?>
              <?php if ($p->needsAccess()): ?><span class="badge b-info" title="Accessible access requested">Access</span><?php endif; ?>
              <br><small class="muted"><?= e($p->getUserEmail()) ?><?= ($p->getPhone() ?: $p->getUserPhone()) ? ' · ' . e($p->getPhone() ?: $p->getUserPhone()) : '' ?></small>
              <?php if ($p->getGuests()): ?><div class="guests-line"><small>Guests: <?= e(implode(', ', array_map(fn($g) => $g->getFullName(), $p->getGuests()))) ?></small></div><?php endif; ?>
              <?php if ($p->getNote() !== ''): ?><div class="guests-line"><small class="muted">“<?= e(mb_strimwidth($p->getNote(), 0, 120, '…')) ?>”</small></div><?php endif; ?>
            </td>
            <td class="ev-wrap"><a href="<?= e(url('admin_participations', ['event' => $p->getEventId()])) ?>"><?= e($p->getEventTitle()) ?></a><br><small class="muted"><?= e(date('d M Y · H:i', strtotime($p->getEventDate()))) ?><?= $p->getEventStatus() === 'CANCELED' ? ' · event canceled' : '' ?></small></td>
            <td data-v="<?= e($p->getRegisteredAt()) ?>"><?= e(date('d M Y H:i', strtotime($p->getRegisteredAt()))) ?></td>
            <td data-v="<?= e($p->getStatus()) ?>"><span class="badge <?= $statusBadge[$p->getStatus()] ?>"><?= e(ParticipationModel::STATUSES[$p->getStatus()]) ?><?= $p->getWaitPosition() ? ' #' . $p->getWaitPosition() : '' ?></span></td>
            <td><?php if ($p->getStatus() !== 'ACTIVE'): ?><span class="muted">—</span><?php elseif ($p->isAttended()): ?><span class="badge b-ok">Present</span><?php if ($p->getCheckedInAt()): ?><br><small class="muted">checked in <?= e(date('d/m H:i', strtotime($p->getCheckedInAt()))) ?></small><?php endif; ?><?php elseif ($p->eventStarted()): ?><span class="badge b-bad">Absent</span><?php else: ?><span class="badge b-gray">Not yet</span><?php endif; ?></td>
            <td class="no-dl"><div class="row-actions">
              <?php if ($canMark): ?>
              <form method="POST" action="<?= e(url('admin_participation_attendance')) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $p->getId() ?>">
                <input type="hidden" name="event" value="<?= (int) $filters['event_id'] ?: '' ?>">
                <input type="hidden" name="attended" value="<?= $p->isAttended() ? '0' : '1' ?>">
                <?php if ($p->isAttended()): ?>
                  <button class="btn btn-ghost btn-sm" type="submit">Mark absent</button>
                <?php else: ?>
                  <button class="btn btn-teal btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Present</button>
                <?php endif; ?>
              </form>
              <?php else: ?>
                <small class="muted"><?= $p->getStatus() === 'ACTIVE' ? 'From ' . ParticipationModel::CHECKIN_OPENS_HOURS_BEFORE . ' h before the start' : '—' ?></small>
              <?php endif; ?>
              <?php if ($p->canGetCertificate()): ?>
              <form method="POST" action="<?= e(url('admin_participation_certificate')) ?>" onsubmit="return confirm('Send the certificate of participation to <?= e(addslashes($p->getUserName())) ?> (mail + SMS)?')">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $p->getId() ?>">
                <input type="hidden" name="event" value="<?= (int) $filters['event_id'] ?: '' ?>">
                <button class="btn btn-ghost btn-sm" type="submit" title="Send the certificate (PDF) by mail"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg>Certificate</button>
              </form>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$participations): ?>
          <tr class="empty-row"><td colspan="7"><?= $filtered ? 'No registration matches your filters.' : 'No registration yet: citizens register from the website (Win Event page).' ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="t-info"></span><div class="pager"></div></div>
  </div>
</main>
</div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
