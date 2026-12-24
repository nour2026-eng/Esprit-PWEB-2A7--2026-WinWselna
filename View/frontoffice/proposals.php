<?php
/**
 * View/frontoffice/proposals.php — Win Event: events proposed by the citizens, votes, and the form (A3).
 * Expects: $voting, $accepted, $mine (ProposalModel[]), $openCount (int), $governorate (filter), $isClient, $user,
 *          $errors, $old (values of the form), $csrfToken
 */
$errors = $errors ?? []; $old = $old ?? [];
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$typeBadge = ['CONSULTATION' => 'b-violet', 'MEETING' => 'b-info', 'OPENING' => 'b-ok'];
$canPropose = $isClient && $openCount < ProposalController::MAX_OPEN;
$eventTab = 'proposals';
$page = 'events'; $title = 'Proposals';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-event">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('events')) ?>">Win Event</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Proposals</span></div>
        <h1>What should we organise?</h1>
        <p>Propose a meeting or a consultation for your neighbourhood and vote for the ideas of the others. With <?= PROPOSAL_VOTES ?> votes, the administration must answer.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-flag"/></svg></span>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/event-nav.php'; ?>

<section class="container m-event ev-page">
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <?php if ($canPropose): ?>
  <details class="card ev-propose" id="propose" <?= $errors || ($old['title'] ?? '') !== '' ? 'open' : '' ?>>
    <summary><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-plus"/></svg></span><span class="grow"><b>Propose an event</b><small>A title, a place on the map and a date: it takes two minutes.</small></span><svg class="ico ev-propose-arrow"><use href="img/icons.svg#i-chevron"/></svg></summary>
    <form method="POST" action="<?= e(url('proposal_save')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
      <div class="grid-2">
        <div class="field<?= $fe('title') ?>" style="grid-column:1/-1"><label>Title <span class="req">*</span></label><input name="title" class="input" required data-min="5" data-max="150" placeholder="Example: cleaning day of the beach" value="<?= e($old['title'] ?? '') ?>"><span class="err">5 to 150 characters</span><?= $fm('title') ?></div>
        <div class="field<?= $fe('type') ?>"><label>Type <span class="req">*</span></label><select name="type" class="select" required><option value="">Choose…</option><?php foreach (EventModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['type'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><span class="err">Choose a type</span><?= $fm('type') ?></div>
        <div class="field<?= $fe('wanted_date') ?>"><label>Date you would like <span class="req">*</span></label><input name="wanted_date" type="date" class="input" required min="<?= ProposalController::firstDate() ?>" value="<?= e($old['wanted_date'] ?? '') ?>"><span class="err">At least <?= ProposalController::MIN_DAYS_AHEAD ?> days from today</span><?= $fm('wanted_date') ?></div>
        <?php require __DIR__ . '/includes/geo-picker.php'; ?>
        <div class="field<?= $fe('place') ?>"><label>Place <span class="req">*</span></label><input name="place" class="input" required data-min="3" data-max="150" value="<?= e($old['place'] ?? '') ?>"><span class="err">3 to 150 characters</span><?= $fm('place') ?></div>
        <div class="field<?= $fe('description') ?>" style="grid-column:1/-1"><label>Description</label><textarea name="description" class="textarea" data-max="2000" placeholder="Why this event, and who should come?"><?= e($old['description'] ?? '') ?></textarea><span class="err">At most 2 000 characters</span><?= $fm('description') ?></div>
      </div>
      <div class="flex wrap between">
        <label class="check"><input type="checkbox" name="is_outdoor" value="1" <?= !empty($old['is_outdoor']) ? 'checked' : '' ?>>It takes place outdoors</label>
        <button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg>Publish my proposal</button>
      </div>
    </form>
  </details>
  <?php elseif ($isClient): ?>
  <p class="card card-pad ev-note" id="propose"><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><span>You already have <?= ProposalController::MAX_OPEN ?> proposals open for votes: you can propose again when one of them is closed.</span></p>
  <?php elseif (!$user): ?>
  <p class="card card-pad ev-note" id="propose"><svg class="ico"><use href="img/icons.svg#i-user"/></svg><span class="grow">Log in with your citizen account to propose an event and to vote.</span><a class="btn btn-primary btn-sm" href="<?= e(url('login')) ?>">Log in</a></p>
  <?php endif; ?>

  <?php if ($mine): ?>
  <h2 class="ev-h2">My proposals</h2>
  <div class="card card-pad">
    <?php foreach ($mine as $p): [$badge, $label] = ProposalModel::STATUSES[$p->getStatus()]; ?>
    <div class="list-row m-event"<?= in_array($p->getStatus(), ['REFUSED', 'EXPIRED'], true) ? ' id="proposal-' . $p->getId() . '"' : '' ?>>
      <span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-flag"/></svg></span>
      <div class="grow"><h4 translate="no"><?= e($p->getTitle()) ?></h4>
        <small><?= $p->getVotes() ?> of <?= PROPOSAL_VOTES ?> votes<?= $p->getStatus() === 'VOTING' ? ' · ' . $p->daysLeft() . ' days left' : '' ?></small>
        <?php if ($p->getRefusalReason() !== ''): ?><small class="ev-reason">Reason: <bdi data-mt><?= e($p->getRefusalReason()) ?></bdi></small><?php endif; ?></div>
      <?php if ($p->getStatus() === 'ACCEPTED' && $p->getEventId()): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('event', ['id' => $p->getEventId()])) ?>">See the event</a><?php endif; ?>
      <span class="badge <?= $badge ?>"><?= $label ?></span>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="ev-h2-row">
    <h2 class="ev-h2">Open for votes</h2>
    <form method="GET" action="<?= e(BASE_URL) ?>index.php"><input type="hidden" name="action" value="proposals">
      <select class="select" name="governorate" data-autosend aria-label="Governorate"><option value="">All governorates</option><?php foreach (AuthController::GOVERNORATES as $g): ?><option value="<?= e($g) ?>" <?= $governorate === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select>
      <noscript><button class="btn btn-navy btn-sm" type="submit">Filter</button></noscript></form>
  </div>
  <?php if (!$voting): ?>
  <div class="empty"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-flag"/></svg></div><h3>No proposal open for votes</h3><p>Be the first to propose an event here.</p></div>
  <?php else: ?>
  <div class="evp-grid">
    <?php foreach ($voting as $p): $own = $user && $p->getUserId() === $user->getId(); ?>
    <article class="card evp" id="proposal-<?= $p->getId() ?>">
      <div class="flex wrap" style="gap:6px"><span class="badge <?= $typeBadge[$p->getType()] ?>"><?= e(EventModel::TYPES[$p->getType()]) ?></span><span class="muted evp-days"><?= $p->daysLeft() ?> days left</span></div>
      <h3><bdi data-mt><?= e($p->getTitle()) ?></bdi></h3>
      <?php if ($p->getDescription() !== ''): ?><p class="evp-text"><bdi data-mt><?= e(mb_strimwidth($p->getDescription(), 0, 260, '…')) ?></bdi></p><?php endif; ?>
      <div class="meta"><span><svg class="ico"><use href="img/icons.svg#i-pin"/></svg><a href="https://www.openstreetmap.org/?mlat=<?= $p->getLatitude() ?>&amp;mlon=<?= $p->getLongitude() ?>#map=16/<?= $p->getLatitude() ?>/<?= $p->getLongitude() ?>" target="_blank" rel="noopener" translate="no"><?= e($p->getPlace()) ?></a></span><span><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg><?= e(date('d M Y', strtotime($p->getWantedDate()))) ?></span>
        <span><svg class="ico"><use href="img/icons.svg#i-user"/></svg><i translate="no"><?= e(CommunityPostModel::publicName($p->getAuthorFullName())) ?></i></span></div>
      <div class="evp-vote">
        <div class="grow"><div class="cap"><span><b data-votes><?= $p->getVotes() ?></b> of <?= PROPOSAL_VOTES ?> votes</span></div><div class="progress" style="--teal:var(--c-event)"><i data-v="<?= $p->votePercent() ?>"></i></div></div>
        <?php if ($own): ?><span class="badge b-gray">Your proposal</span>
        <?php elseif ($isClient): ?>
        <form method="POST" action="<?= e(url('proposal_vote')) ?>" data-vote data-goal="<?= PROPOSAL_VOTES ?>"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $p->getId() ?>"><input type="hidden" name="on" value="<?= $p->hasMyVote() ? 0 : 1 ?>">
          <button class="btn btn-sm evp-btn" type="submit" aria-pressed="<?= $p->hasMyVote() ? 'true' : 'false' ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-<?= $p->hasMyVote() ? 'check' : 'up' ?>"/></svg><span><?= $p->hasMyVote() ? 'Voted' : 'Vote' ?></span></button></form>
        <?php elseif (!$user): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('login')) ?>">Log in to vote</a><?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($accepted): ?>
  <h2 class="ev-h2">They became events</h2>
  <div class="evp-done">
    <?php foreach ($accepted as $p): ?><a class="card" href="<?= e(url('event', ['id' => $p->getEventId()])) ?>"><svg class="ico"><use href="img/icons.svg#i-check"/></svg><span><b><bdi data-mt><?= e($p->getTitle()) ?></bdi></b><small class="muted"><?= $p->getVotes() ?> votes · <i translate="no"><?= e($p->getGovernorate()) ?></i></small></span></a><?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="js/geo-picker.js?v=<?= filemtime(__DIR__ . '/../js/geo-picker.js') ?>"></script>
<script src="js/proposals.js?v=<?= filemtime(__DIR__ . '/../js/proposals.js') ?>"></script>
</body>
</html>
