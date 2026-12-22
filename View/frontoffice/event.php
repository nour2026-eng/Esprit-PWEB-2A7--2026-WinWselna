<?php
/**
 * View/frontoffice/event.php — Win Event: details of one event, my registration (with my guests),
 * the invitation I received, the "Invite someone" form and the invitations I sent.
 * My TICKET (QR code + PDF) when I have a place, my CERTIFICATE when my attendance was confirmed.
 * Expects: $event (EventModel), $user (?UserModel), $mine (?ParticipationModel), $ticketQr (string SVG or ''),
 *          $invitation (?InvitationModel), $sent (InvitationModel[]), $errors, $old (invite form), $csrfToken
 */
$ev = $event;
$myReg = $mine;
$from = 'event';
$typeBadge = ['CONSULTATION' => 'b-violet', 'MEETING' => 'b-info', 'OPENING' => 'b-ok'];
$ts = strtotime($ev->getEventDate());
$page = 'events'; $title = $event->getTitle();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
<?php if ($ev->hasPosition()): ?><link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""><?php endif; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-event">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('events')) ?>">Win Event</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span><bdi data-mt><?= e($ev->getTitle()) ?></bdi></span></div>
        <h1><bdi data-mt><?= e($ev->getTitle()) ?></bdi></h1>
        <p><span class="badge <?= $typeBadge[$ev->getType()] ?? 'b-gray' ?>"><?= e(EventModel::TYPES[$ev->getType()] ?? $ev->getType()) ?></span>
          <?php if ($ev->isCanceled()): ?><span class="badge b-bad">Canceled</span><?php endif; ?></p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-event"/></svg></span>
    </div>
  </div>
</section>

<section class="container m-event" style="padding-bottom:60px">
  <?php require __DIR__ . '/includes/flash.php'; ?>
  <div class="with-aside">
    <div class="card card-pad">
      <h3 style="font-size:18px;margin-top:0">About this event</h3>
      <?php if ($ev->getDescription() !== ''): ?>
        <p class="ev-desc"><bdi data-mt><?= nl2br(e($ev->getDescription())) ?></bdi></p>
      <?php else: ?>
        <p class="muted">The organiser has not added a description yet.</p>
      <?php endif; ?>
      <?php if ($ev->getProjectTitle() !== ''): ?>
        <p class="muted" style="font-size:13.5px">This event is about the public project <b><bdi data-mt><?= e($ev->getProjectTitle()) ?></bdi></b> (<?= e($ev->getProjectGovernorate()) ?>).</p>
      <?php endif; ?>

      <?php if ($invitation && $invitation->getStatus() === 'PENDING' && !$myReg): ?>
      <!-- ===== Invitation received for this event ===== -->
      <div class="card card-pad invite-card" style="margin-top:18px;box-shadow:none;background:var(--sand-2)">
        <b><?= e($invitation->getInviterName()) ?> invited you to this event.</b>
        <?php if ($invitation->getMessage() !== ''): ?><p class="muted" style="margin:6px 0 0">“<?= e($invitation->getMessage()) ?>”</p><?php endif; ?>
        <?php if ($invitation->isOpen() && !$ev->isFull()): ?><p class="muted" style="font-size:12.5px;margin:6px 0 0">Register with the form to accept it.</p><?php endif; ?>
        <div class="ev-actions">
          <?php if ($invitation->isOpen()): ?><a class="btn btn-primary btn-sm" href="<?= e(url('event_join', ['id' => $ev->getId()])) ?>">Accept and register</a><?php endif; ?>
          <form method="POST" action="<?= e(url('event_invitation_decline')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="invitation_id" value="<?= $invitation->getId() ?>">
            <input type="hidden" name="event_id" value="<?= $ev->getId() ?>"><input type="hidden" name="from" value="event">
            <button class="btn btn-ghost btn-sm" type="submit">Decline</button>
          </form>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($myReg): ?>
      <!-- ===== My registration (data of my form) ===== -->
      <h3 style="font-size:18px;margin-top:24px">My registration</h3>
      <div class="list-row m-event">
        <span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-user"/></svg></span>
        <div class="grow"><h4><?= e($user->getFullName()) ?> <small class="muted">(you)</small></h4><small><?= e($myReg->getPhone()) ?><?= $myReg->needsAccess() ? ' · accessible access requested' : '' ?></small></div>
      </div>
      <?php foreach ($myReg->getGuests() as $g): ?>
      <div class="list-row m-event">
        <span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-users"/></svg></span>
        <div class="grow"><h4><?= e($g->getFullName()) ?> <small class="muted">(guest)</small></h4><small><?= e(implode(' · ', array_filter([$g->getEmail(), $g->getPhone()]))) ?: '—' ?></small></div>
      </div>
      <?php endforeach; ?>
      <?php if ($myReg->getNote() !== ''): ?><p class="muted" style="font-size:13.5px">Your question: “<?= e($myReg->getNote()) ?>”</p><?php endif; ?>

      <?php if ($ticketQr !== ''): ?>
      <!-- ===== My ticket: QR code scanned at the entrance (A9) ===== -->
      <div class="ticket-card" id="ticket">
        <div class="ticket-qr"><?= $ticketQr /* SVG built by the server (QrCode::svg), no user text inside */ ?></div>
        <div class="ticket-info">
          <small class="muted">Your ticket · admits <?= $myReg->getSeats() ?> person<?= $myReg->getSeats() > 1 ? 's' : '' ?></small>
          <b class="ticket-code"><?= e(EventDocuments::prettyCode($myReg->getTicketCode())) ?></b>
          <?php if ($myReg->isAttended()): ?>
            <span class="badge b-ok">Checked in<?= $myReg->getCheckedInAt() ? ' at ' . e(date('H:i', strtotime($myReg->getCheckedInAt()))) : '' ?></span>
          <?php else: ?>
            <p class="muted" style="font-size:13px;margin:6px 0 10px">Show this QR code at the entrance (on your phone or printed).</p>
          <?php endif; ?>
          <div class="ev-actions" style="margin:8px 0 0">
            <a class="btn btn-primary btn-sm" href="<?= e(url('event_ticket', ['id' => $myReg->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Ticket (PDF)</a>
            <?php if (!$myReg->eventStarted()): ?>
              <a class="btn btn-ghost btn-sm" href="<?= e(url('event_ics', ['id' => $myReg->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-calendar"/></svg>Add to my calendar</a>
              <a class="btn btn-ghost btn-sm" href="<?= e(IcsBuilder::googleLink($ev)) ?>" target="_blank" rel="noopener">Google Calendar</a>
            <?php endif; ?>
            <?php if ($myReg->canGetCertificate()): ?>
              <a class="btn btn-teal btn-sm" href="<?= e(url('event_certificate', ['id' => $myReg->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-file"/></svg>Certificate of participation</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php elseif ($myReg->getStatus() === 'WAITLIST'): ?>
        <p class="muted" style="font-size:13.5px"><svg class="ico ico-sm"><use href="img/icons.svg#i-clock"/></svg> You are #<?= (int) $myReg->getWaitPosition() ?> on the waiting list. As soon as places are freed for your group, you are registered automatically and you receive your ticket by mail.</p>
      <?php endif; ?>
      <?php endif; ?>

      <?php if ($user && $user->getRole() === 'CLIENT' && !$ev->isCanceled() && !$ev->isPast() && time() < $ts - ParticipationController::CLOSE_HOURS_BEFORE * 3600): ?>
      <!-- ===== Invite someone ===== -->
      <h3 style="font-size:18px;margin-top:26px">Invite someone</h3>
      <p class="muted" style="font-size:13.5px;margin-top:0">Your invitation is sent by mail and does not reserve a place: the person also sees it on the Win Event page when logged in with this email, and registers with her own form.</p>
      <?php $errors = $errors ?? []; $old = $old ?? []; $fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : ''; $fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : ''; ?>
      <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
      <form method="POST" action="<?= e(url('event_invite')) ?>" data-validate data-server novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="event_id" value="<?= $ev->getId() ?>">
        <div class="grid-2">
          <div class="field<?= $fe('invitee_email') ?>"><label>Their email <span class="req">*</span></label><input name="invitee_email" type="email" class="input" required maxlength="150" placeholder="name@example.tn" value="<?= e($old['invitee_email'] ?? '') ?>"><span class="err">Valid email required</span><?= $fm('invitee_email') ?></div>
          <div class="field<?= $fe('message') ?>"><label>Message</label><input name="message" class="input" data-max="300" placeholder="Optional — why should they come?" value="<?= e($old['message'] ?? '') ?>"><span class="err">At most 300 characters</span><?= $fm('message') ?></div>
        </div>
        <button class="btn btn-teal btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg>Send the invitation</button>
      </form>
      <?php if ($sent): ?>
        <ul class="sent-list">
          <?php foreach ($sent as $s): ?>
            <li><span><?= e($s->getInviteeEmail()) ?></span><span class="badge <?= ['PENDING' => 'b-warn', 'ACCEPTED' => 'b-ok', 'DECLINED' => 'b-gray'][$s->getStatus()] ?>"><?= e(InvitationModel::STATUSES[$s->getStatus()]) ?></span></li>
          <?php endforeach; ?>
        </ul>
        <p class="muted" style="font-size:12px"><?= count($sent) ?> / <?= InvitationModel::MAX_PER_EVENT ?> invitations sent for this event.</p>
      <?php endif; ?>
      <?php endif; ?>
    </div>

    <aside class="card card-pad aside-sticky">
      <div class="ev-facts">
        <div><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg><span><b><?= e(date('l d F Y', $ts)) ?></b><br><?= e(date('H:i', $ts)) ?> – <?= e(date('H:i', $ev->endsAt())) ?> <span class="muted">(<?= $ev->durationLabel() ?>)</span></span></div>
        <div><svg class="ico"><use href="img/icons.svg#i-pin"/></svg><span><i translate="no" style="font-style:normal"><?= e($ev->getPlace()) ?><?= $ev->getGovernorate() !== '' ? '<br>' . e($ev->getGovernorate()) : '' ?></i><?php if ($ev->isOutdoor()): ?> · <span>outdoors</span><?php endif; ?></span></div>
        <div><svg class="ico"><use href="img/icons.svg#i-users"/></svg><span><?= $ev->getTaken() ?> / <?= $ev->getCapacity() ?> places taken<?= $ev->getWaiting() ? ' · ' . $ev->getWaiting() . ' on the waiting list' : '' ?></span></div>
      </div>
      <div class="progress" style="--teal:var(--c-event);margin-top:14px"><i data-v="<?= $ev->fillRate() ?>" style="--v:<?= $ev->fillRate() ?>%"></i></div>
      <?php if ($ev->isOutdoor() && $ev->getWeather() && !$ev->isPast() && !$ev->isCanceled()): ?>
      <div class="ev-weather<?= $ev->isWeatherRisk() ? ' is-risk' : '' ?>"><i aria-hidden="true"><?= $ev->weatherIcon() ?></i><span><b><?= $ev->isWeatherRisk() ? 'Bad weather is expected' : 'Weather of the event' ?></b><?= e($ev->weatherText()) ?></span></div>
      <?php endif; ?>
      <?php require __DIR__ . '/event-action.php'; ?>
      <?php if ($ev->hasPosition()): ?>
      <div class="ev-mini-map" data-mini-map data-lat="<?= $ev->getLatitude() ?>" data-lon="<?= $ev->getLongitude() ?>"></div>
      <a class="link-arrow" style="font-size:13px" href="<?= e(Geo::mapsLink($ev->getLatitude(), $ev->getLongitude())) ?>" target="_blank" rel="noopener">Get directions <svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></a>
      <?php endif; ?>
      <p class="muted" style="font-size:12px;margin:14px 0 0">Registrations close <?= ParticipationController::CLOSE_HOURS_BEFORE ?> hour before the start. When the event is full you can join the waiting list: the first one in the list gets the next free place automatically.</p>
    </aside>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<?php if ($ev->hasPosition()): ?><script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="js/event-page.js?v=<?= filemtime(__DIR__ . '/../js/event-page.js') ?>"></script><?php endif; ?>
</body>
</html>
