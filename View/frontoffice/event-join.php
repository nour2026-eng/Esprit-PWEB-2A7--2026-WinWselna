<?php
/**
 * View/frontoffice/event-join.php — Win Event: the registration FORM of one event.
 * The same form is used for a direct registration and for the waiting list: the server decides
 * (Check capacity) when the form is sent. The citizen can come with up to 3 guests.
 * Expects: $event (EventModel), $user (UserModel), $errors (array), $old (array), $csrfToken
 */
$ev = $event;
$errors = $errors ?? []; $old = $old ?? [];
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$max = GuestModel::MAX_PER_REGISTRATION;
$gName = (array) ($old['guest_name'] ?? []);
$gEmail = (array) ($old['guest_email'] ?? []);
$gPhone = (array) ($old['guest_phone'] ?? []);
$guestCount = count(array_filter(array_map(fn($i) => trim(($gName[$i] ?? '') . ($gEmail[$i] ?? '') . ($gPhone[$i] ?? '')), range(0, $max - 1))));
$withGuests = $guestCount > 0 || !empty($old['with_guests']);
$waitlist = $ev->isFull() || $ev->getWaiting() > 0;
$ts = strtotime($ev->getEventDate());
$page = 'events'; $title = 'Register · ' . $event->getTitle();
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
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('events')) ?>">Win Event</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('event', ['id' => $ev->getId()])) ?>"><bdi data-mt><?= e($ev->getTitle()) ?></bdi></a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Register</span></div>
        <h1><?= $waitlist ? 'Join the waiting list' : 'Register for this event' ?></h1>
        <p><bdi data-mt><?= e($ev->getTitle()) ?></bdi> · <?= e(date('l d F Y · H:i', $ts)) ?> · <?= e($ev->getPlace()) ?></p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-event"/></svg></span>
    </div>
  </div>
</section>

<section class="container m-event" style="padding-bottom:60px">
  <?php require __DIR__ . '/includes/flash.php'; ?>
  <div class="with-aside">
    <form class="card card-pad" method="POST" action="<?= e(url('event_register')) ?>" data-validate data-server novalidate data-guest-form data-free="<?= $waitlist ? 0 : $ev->placesLeft() ?>">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="event_id" value="<?= $ev->getId() ?>">

      <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
      <?php if (!empty($errors['guests'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['guests']) ?></span></div><?php endif; ?>

      <h3 style="font-size:18px;margin-top:0">Your details</h3>
      <div class="grid-2">
        <div class="field"><label>Full name</label><input class="input" value="<?= e($user->getFullName()) ?>" disabled></div>
        <div class="field"><label>Email</label><input class="input" value="<?= e($user->getEmail()) ?>" disabled></div>
        <div class="field<?= $fe('phone') ?>"><label>Phone to reach you <span class="req">*</span></label><input name="phone" class="input" required data-type="phone" placeholder="2X XXX XXX" value="<?= e($old['phone'] ?? $user->getPhone()) ?>"><span class="err">Valid Tunisian number (8 digits)</span><small class="muted">You receive the confirmation and the reminder by SMS on this number.</small><?= $fm('phone') ?></div>
        <div class="field" style="align-self:end"><label class="check"><input type="checkbox" name="needs_access" value="1" <?= !empty($old['needs_access']) ? 'checked' : '' ?>>I need an accessible access (wheelchair, help…)</label></div>
        <div class="field<?= $fe('note') ?>" style="grid-column:1/-1"><label>Question or remark for the organiser</label><textarea name="note" class="textarea" data-max="500" placeholder="Optional — a question you would like to be answered during the event…"><?= e($old['note'] ?? '') ?></textarea><span class="err">At most 500 characters</span><?= $fm('note') ?></div>
      </div>

      <h3 style="font-size:18px">Coming with someone?</h3>
      <label class="check" style="margin-bottom:12px"><input type="checkbox" name="with_guests" value="1" data-guest-toggle <?= $withGuests ? 'checked' : '' ?>>Yes, I bring guests (up to <?= $max ?>) — each guest takes one place</label>

      <div data-guest-list <?= $withGuests ? '' : 'hidden' ?>>
        <?php for ($i = 0; $i < $max; $i++):
          $filled = trim(($gName[$i] ?? '') . ($gEmail[$i] ?? '') . ($gPhone[$i] ?? '')) !== '';
          $show = $filled || ($i === 0); ?>
        <fieldset class="guest-row" data-guest-row <?= $show ? '' : 'hidden' ?>>
          <legend>Guest <?= $i + 1 ?> <?php if ($i > 0): ?><button type="button" class="link-btn" data-guest-remove>Remove</button><?php endif; ?></legend>
          <div class="grid-3-tight">
            <div class="field<?= $fe("guest_name_$i") ?>"><label>Full name <span class="req">*</span></label><input name="guest_name[]" class="input" data-name data-min="3" data-max="100" data-guest-required value="<?= e($gName[$i] ?? '') ?>"><span class="err">3 to 100 letters</span><?= $fm("guest_name_$i") ?></div>
            <div class="field<?= $fe("guest_email_$i") ?>"><label>Email</label><input name="guest_email[]" type="email" class="input" maxlength="150" value="<?= e($gEmail[$i] ?? '') ?>"><span class="err">Valid email</span><?= $fm("guest_email_$i") ?></div>
            <div class="field<?= $fe("guest_phone_$i") ?>"><label>Phone</label><input name="guest_phone[]" class="input" data-type="phone" value="<?= e($gPhone[$i] ?? '') ?>"><span class="err">Valid Tunisian number</span><?= $fm("guest_phone_$i") ?></div>
          </div>
        </fieldset>
        <?php endfor; ?>
        <button type="button" class="btn btn-ghost btn-sm" data-guest-add><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Add a guest</button>
      </div>

      <div class="join-summary" data-guest-summary>
        <span>Places needed: <b data-seats>1</b></span>
        <span><?= $waitlist ? 'The event is full: your group will join the waiting list.' : 'Places left: <b>' . $ev->placesLeft() . '</b>' ?></span>
        <span class="muted" data-seats-warning hidden>Not enough places left for your whole group: it will join the waiting list.</span>
      </div>

      <div class="flex" style="justify-content:flex-end;margin-top:16px">
        <a class="btn btn-ghost" href="<?= e(url('event', ['id' => $ev->getId()])) ?>">Back</a>
        <button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg><?= $waitlist ? 'Join the waiting list' : 'Confirm my registration' ?></button>
      </div>
    </form>

    <aside class="card card-pad aside-sticky">
      <div class="ev-facts">
        <div><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg><span><b><?= e(date('l d F Y', $ts)) ?></b><br><?= e(date('H:i', $ts)) ?></span></div>
        <div><svg class="ico"><use href="img/icons.svg#i-pin"/></svg><span><?= e($ev->getPlace()) ?></span></div>
        <div><svg class="ico"><use href="img/icons.svg#i-users"/></svg><span><?= $ev->getTaken() ?> / <?= $ev->getCapacity() ?> places taken<?= $ev->getWaiting() ? ' · ' . $ev->getWaiting() . ' waiting' : '' ?></span></div>
      </div>
      <div class="progress" style="--teal:var(--c-event);margin-top:14px"><i style="--v:<?= $ev->fillRate() ?>%"></i></div>
      <ul class="muted rules-list">
        <li>Registrations close <?= ParticipationController::CLOSE_HOURS_BEFORE ?> hour before the start.</li>
        <li>Your guests come with you: if there are not enough places for the whole group, the group joins the waiting list and gets its places together, in order.</li>
        <li>You can cancel until the event starts — your places go to the next group waiting.</li>
        <li>You cannot be registered to two events less than 2 hours apart.</li>
      </ul>
    </aside>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
