<?php
/**
 * View/frontoffice/events.php — Win Event: browse events + my notifications + "Invitations for you" + "My registrations"
 * (with my ticket and my certificate).
 * Expects: $events (EventModel[]), $filters (array q/type/period), $user (?UserModel),
 *          $myMap (event_id => ParticipationModel), $mine (ParticipationModel[]), $invitations (InvitationModel[]),
 *          $notifications (NotificationModel[]), $unread (int), $csrfToken
 */
$typeBadge = ['CONSULTATION' => 'b-violet', 'MEETING' => 'b-info', 'OPENING' => 'b-ok'];
$statusBadge = ['ACTIVE' => 'b-ok', 'WAITLIST' => 'b-warn', 'CANCELED' => 'b-gray'];
$myGov = $user ? $user->getGovernorate() : '';
$from = 'events';
$page = 'events'; $title = 'Win Event';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-event">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Event</span></div>
        <h1>Can I have my say?</h1>
        <p>Public consultations, neighbourhood meetings and openings around the projects near you. Register with a short form, bring guests, invite your neighbours, cancel anytime before the event.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-event"/></svg></span>
    </div>
  </div>
</section>

<?php $eventTab = 'events'; require __DIR__ . '/includes/event-nav.php'; ?>

<section class="container m-event ev-page">
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <?php if ($notifications): ?>
  <!-- ===== My notifications (registration, place freed from the waiting list, reminder, event canceled…) ===== -->
  <div class="card card-pad notif-card" style="margin-bottom:20px">
    <div class="flex" style="justify-content:space-between;margin-bottom:4px">
      <h3 style="font-size:18px;margin:0">Notifications <?php if ($unread): ?><span class="badge b-bad"><?= $unread ?> new</span><?php endif; ?></h3>
      <?php if ($unread): ?>
      <form method="POST" action="<?= e(url('notifications_read')) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <button class="link-btn" type="submit">Mark all as read</button>
      </form>
      <?php endif; ?>
    </div>
    <?php foreach ($notifications as $n): ?>
      <div class="list-row m-event<?= $n->isRead() ? ' is-read' : '' ?>">
        <span class="m-ico"><svg class="ico"><use href="img/icons.svg#<?= e($n->icon()) ?>"/></svg></span>
        <div class="grow">
          <h4><?php if ($n->getLink() !== ''): ?><a href="<?= e(BASE_URL . $n->getLink()) ?>"><?= e($n->getTitle()) ?></a><?php else: ?><?= e($n->getTitle()) ?><?php endif; ?></h4>
          <small><?= e($n->getMessage()) ?></small>
        </div>
        <small class="muted" style="white-space:nowrap"><?= e(date('d M · H:i', strtotime($n->getCreatedAt()))) ?></small>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($invitations): ?>
  <!-- ===== Invitations received (by my email) ===== -->
  <div class="card card-pad invite-card" style="margin-bottom:20px">
    <h3 style="font-size:18px;margin:0 0 6px">Invitations for you</h3>
    <?php foreach ($invitations as $inv): ?>
      <div class="list-row m-event">
        <span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-mail"/></svg></span>
        <div class="grow">
          <h4><?= e($inv->getInviterName()) ?> invited you to <a href="<?= e(url('event', ['id' => $inv->getEventId()])) ?>"><bdi data-mt><?= e($inv->getEventTitle()) ?></bdi></a></h4>
          <small><?= e(date('D d M Y · H:i', strtotime($inv->getEventDate()))) ?> · <?= e($inv->getEventPlace()) ?><?= $inv->getMessage() !== '' ? ' — “' . e($inv->getMessage()) . '”' : '' ?></small>
        </div>
        <div class="ev-actions" style="margin:0">
          <?php if (!isset($myMap[$inv->getEventId()])): ?><a class="btn btn-primary btn-sm" href="<?= e(url('event_join', ['id' => $inv->getEventId()])) ?>">Register</a><?php endif; ?>
          <form method="POST" action="<?= e(url('event_invitation_decline')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="invitation_id" value="<?= $inv->getId() ?>">
            <input type="hidden" name="event_id" value="<?= $inv->getEventId() ?>"><input type="hidden" name="from" value="events">
            <button class="btn btn-ghost btn-sm" type="submit">Decline</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($mine): ?>
  <!-- ===== View my registrations ===== -->
  <div class="card card-pad" style="margin-bottom:26px">
    <h3 style="font-size:18px;margin:0 0 6px">My registrations</h3>
    <?php foreach ($mine as $p): ?>
      <div class="list-row m-event">
        <span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-event"/></svg></span>
        <div class="grow">
          <h4><a href="<?= e(url('event', ['id' => $p->getEventId()])) ?>"><bdi data-mt><?= e($p->getEventTitle()) ?></bdi></a></h4>
          <small><?= e(date('D d M Y · H:i', strtotime($p->getEventDate()))) ?> · <?= e($p->getEventPlace()) ?></small>
        </div>
        <?php if ($p->hasTicket() && !$p->eventStarted()): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('event_ticket', ['id' => $p->getId()])) ?>" title="Ticket with the QR code"><svg class="ico ico-sm"><use href="img/icons.svg#i-qr"/></svg>Ticket</a>
        <?php elseif ($p->canGetCertificate()): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('event_certificate', ['id' => $p->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-file"/></svg>Certificate</a>
        <?php endif; ?>
        <?php if ($p->getEventStatus() === 'CANCELED'): ?>
          <span class="badge b-bad">Event canceled</span>
        <?php elseif ($p->getStatus() === 'WAITLIST'): ?>
          <span class="badge b-warn">Waiting list · #<?= (int) $p->getWaitPosition() ?></span>
        <?php elseif ($p->getStatus() === 'ACTIVE' && $p->eventStarted()): ?>
          <span class="badge <?= $p->isAttended() ? 'b-ok' : 'b-gray' ?>"><?= $p->isAttended() ? 'Attended' : 'Took place' ?></span>
        <?php else: ?>
          <span class="badge <?= $statusBadge[$p->getStatus()] ?>"><?= e(ParticipationModel::STATUSES[$p->getStatus()]) ?></span>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- ===== Browse events: search + filters (GET, done by the server) ===== -->
  <form class="toolbar" method="GET" action="<?= e(BASE_URL) ?>index.php">
    <input type="hidden" name="action" value="events">
    <div class="chips">
      <a class="chip <?= $filters['period'] !== 'past' ? 'active' : '' ?>" href="<?= e(url('events')) ?>">Upcoming</a>
      <a class="chip <?= $filters['period'] === 'past' ? 'active' : '' ?>" href="<?= e(url('events', ['period' => 'past'])) ?>">Past events</a>
    </div>
    <div class="flex wrap">
      <input type="hidden" name="period" value="<?= e($filters['period']) ?>">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Title or place…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="type" aria-label="Type" style="width:auto">
        <option value="">All types</option>
        <?php foreach (EventModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Filter</button>
    </div>
  </form>

  <?php if (!$events): ?>
    <div class="empty m-event"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-event"/></svg></div>
      <h3><?= ($filters['q'] !== '' || $filters['type'] !== '') ? 'No event matches your search' : ($filters['period'] === 'past' ? 'No past event yet' : 'No event scheduled yet') ?></h3>
      <p>Upcoming consultations and meetings will be announced here.</p>
    </div>
  <?php else: ?>
  <div class="event-grid">
    <?php foreach ($events as $ev): $myReg = $myMap[$ev->getId()] ?? null; $near = $myGov !== '' && ($ev->getGovernorate() ?: $ev->getProjectGovernorate()) === $myGov; ?>
    <article class="card event m-event reveal<?= $ev->isCanceled() ? ' is-canceled' : '' ?>">
      <div class="date-box"><b><?= e(date('d', strtotime($ev->getEventDate()))) ?></b><span><?= e(date('M', strtotime($ev->getEventDate()))) ?></span></div>
      <div>
        <div class="flex wrap" style="gap:6px">
          <span class="badge <?= $typeBadge[$ev->getType()] ?? 'b-gray' ?>"><?= e(EventModel::TYPES[$ev->getType()] ?? $ev->getType()) ?></span>
          <?php if ($near): ?><span class="badge b-module" title="In your governorate">Near you</span><?php endif; ?>
          <?php if ($ev->getWeather() && !$ev->isPast()): ?><span class="evm-weather<?= $ev->isWeatherRisk() ? ' is-risk' : '' ?>" title="<?= e($ev->weatherText()) ?>"><?= $ev->weatherIcon() ?> <?= $ev->getWeather()['temp'] ?> °C</span><?php endif; ?>
          <?php if (!$ev->isCanceled() && !$ev->isPast() && $ev->isFull()): ?><span class="badge b-warn">Full</span><?php endif; ?>
        </div>
        <h3><a href="<?= e(url('event', ['id' => $ev->getId()])) ?>"><bdi data-mt><?= e($ev->getTitle()) ?></bdi></a></h3>
        <div class="meta">
          <span><svg class="ico"><use href="img/icons.svg#i-pin"/></svg><?= e($ev->getPlace()) ?></span>
          <span><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><?= e(date('H:i', strtotime($ev->getEventDate()))) ?></span>
          <?php if ($ev->getProjectTitle() !== ''): ?><span><svg class="ico"><use href="img/icons.svg#i-projects"/></svg><bdi data-mt><?= e($ev->getProjectTitle()) ?></bdi></span><?php endif; ?>
        </div>
        <div class="cap"><span><?= $ev->getTaken() ?> / <?= $ev->getCapacity() ?> places</span><span><?= $ev->isFull() ? ($ev->getWaiting() . ' waiting') : ($ev->placesLeft() . ' left') ?></span></div>
        <div class="progress" style="--teal:var(--c-event)"><i data-v="<?= $ev->fillRate() ?>"></i></div>
        <?php require __DIR__ . '/event-action.php'; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
