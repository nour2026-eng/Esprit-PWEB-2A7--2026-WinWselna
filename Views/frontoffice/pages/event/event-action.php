<?php
/**
 * Views/frontoffice/pages/event/event-action.php — Win Event: the action area of ONE event
 * (used by the events list and the details page, so the rules are shown the same way everywhere).
 * Expects: $ev (EventModel), $myReg (?ParticipationModel, the viewer's registration), $user (?UserModel),
 *          $csrfToken (string), $from ('events' | 'event': where to come back after the POST)
 */
$closesAt = strtotime($ev->getEventDate()) - ParticipationController::CLOSE_HOURS_BEFORE * 3600;
?>
<div class="ev-actions">
<?php if ($myReg): ?>
  <?php if ($myReg->getStatus() === 'ACTIVE'): ?>
    <span class="badge b-ok">You are registered</span>
  <?php else: ?>
    <span class="badge b-warn">Waiting list · #<?= (int) $myReg->getWaitPosition() ?></span>
  <?php endif; ?>
  <?php if ($myReg->getSeats() > 1): ?><span class="badge b-gray">+<?= $myReg->getSeats() - 1 ?> guest<?= $myReg->getSeats() > 2 ? 's' : '' ?></span><?php endif; ?>
  <?php if (!$myReg->eventStarted()): ?>
    <form method="POST" action="<?= e(url('event_cancel')) ?>" data-confirm="Your place will be given to the next citizen on the waiting list." data-confirm-title="Cancel your registration?" data-confirm-ok="Yes, cancel">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="participation_id" value="<?= $myReg->getId() ?>">
      <input type="hidden" name="event_id" value="<?= $ev->getId() ?>">
      <input type="hidden" name="from" value="<?= e($from) ?>">
      <button class="btn btn-ghost btn-sm" type="submit">Cancel my registration</button>
    </form>
  <?php endif; ?>
<?php elseif ($ev->isCanceled()): ?>
  <span class="badge b-bad">Canceled by the organiser</span>
<?php elseif ($ev->isPast()): ?>
  <span class="badge b-gray">This event took place</span>
<?php elseif (time() >= $closesAt): ?>
  <span class="badge b-gray">Registrations closed</span>
<?php elseif (!$user): ?>
  <a class="btn btn-primary btn-sm" href="<?= e(url('login')) ?>">Log in to register</a>
<?php elseif ($user->getRole() !== 'CLIENT'): ?>
  <span class="muted" style="font-size:12.5px">Registrations are for citizen accounts.</span>
<?php else: ?>
  <?php /* both open the registration FORM: the server decides "place" or "waiting list" when it is sent */ ?>
  <?php if ($ev->isFull() || $ev->getWaiting() > 0): ?>
    <a class="btn btn-navy btn-sm" href="<?= e(url('event_join', ['id' => $ev->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-clock"/></svg>Join the waiting list</a>
  <?php else: ?>
    <a class="btn btn-primary btn-sm" href="<?= e(url('event_join', ['id' => $ev->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Register</a>
  <?php endif; ?>
<?php endif; ?>
</div>
