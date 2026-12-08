<?php
/**
 * View/frontoffice/transport.php — Win Transport (website).
 *  - everybody: Read the lines (live search, filters, sort) with their status, route, fare and frequency
 *  - client: buy a ticket (Create), "My tickets" (Read), change date / passengers (Update), cancel, remove a canceled one (Delete)
 * Data from TransportLineController + TicketController (index.php?action=transport).
 * Expects: $lines (TransportLineModel[]), $lineOptions, $myTickets (TicketModel[]), $isClient, $filters, $errors, $old,
 *          $csrfToken, $governorates
 */
$page = 'transport'; $title = 'Win Transport';
$errors = $errors ?? []; $old = $old ?? [];
$filtered = $filters['q'] !== '' || $filters['type'] !== '' || $filters['status'] !== '' || $filters['gov'] !== '';
$frontSorts = array_intersect_key(TransportLineController::SORTS, array_flip(['newest', 'name', 'fare_asc', 'fare_desc', 'frequency']));
$fmtDate = fn(string $d) => date('d M Y', strtotime($d));
$today = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+' . TicketModel::SALE_WINDOW_DAYS . ' days'));
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';

// a failed form re-opens with its values (the line name / fare are read again from the database)
$failed = $errors ? (string) ($old['_form'] ?? '') : '';
$buyLine = null;
if ($failed === 'ticket_buy') {
    foreach ($lineOptions as $lo) {
        if ((string) $lo['id'] === (string) ($old['line_id'] ?? '')) $buyLine = $lo;
    }
}
$editTicket = null;
if ($failed === 'ticket_update') {
    foreach ($myTickets as $t) {
        if ((string) $t->getId() === (string) ($old['id'] ?? '')) $editTicket = $t;
    }
}
$upcoming = array_filter($myTickets, fn($t) => $t->isEditable());
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-transport">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Transport</span></div>
        <h1>Where's my bus?</h1>
        <p>Bus, metro, train and louage lines near you, with their status during public works. Buy your ticket online and show the QR code on board.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-transport"/></svg></span>
    </div>
  </div>
</section>

<section class="container" style="padding-bottom:40px">
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <!-- live search / filters / sort: the cards below refresh without reloading the page -->
  <form class="toolbar live-toolbar" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live data-live-target="#line-results">
    <input type="hidden" name="action" value="transport">
    <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Search a line, a stop, a city…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
    <div class="flex wrap" style="gap:8px">
      <select class="select" name="type" aria-label="Filter by type"><option value="">All types</option><?php foreach (TransportLineModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (TransportLineModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="gov" aria-label="Filter by governorate"><option value="">All governorates</option><?php foreach ($governorates as $g): ?><option value="<?= e($g) ?>" <?= $filters['gov'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach ($frontSorts as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
      <button class="btn btn-navy btn-sm" type="submit">Search</button>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('transport')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
    </div>
    <span class="muted live-count" data-live-count aria-live="polite"><?= count($lines) ?> line<?= count($lines) === 1 ? '' : 's' ?></span>
  </form>

  <div id="line-results" data-live-results>
    <?php if (!$lines): ?>
      <div class="empty m-transport"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-transport"/></svg></div><h3><?= $filtered ? 'No line matches your search' : 'No transport line yet' ?></h3><p><?= $filtered ? 'Try another word, type, status or governorate.' : 'Lines, fares and their status will be listed here. Tickets can then be bought online.' ?></p></div>
    <?php else: ?>
    <div class="grid-3">
      <?php foreach ($lines as $l): ?>
      <div class="card line-card m-transport<?= $l->isBookable() ? '' : ' is-suspended' ?>">
        <div class="line-top">
          <span class="line-no"><?= e($l->getShortCode()) ?></span>
          <div class="grow"><h3><?= e($l->getName()) ?></h3><small class="muted"><?= e($l->getTypeLabel()) ?> · <?= e($l->getGovernorate()) ?></small></div>
          <span class="badge <?= $l->getStatusBadge() ?>"><?= e($l->getStatusLabel()) ?></span>
        </div>
        <div class="route"><span><?= e($l->getDeparture()) ?></span><i></i><span><?= e($l->getArrival()) ?></span></div>
        <div class="line-meta">
          <span><svg class="ico ico-sm" style="vertical-align:-3px"><use href="img/icons.svg#i-clock"/></svg> <?= $l->getFrequencyMin() ? 'Every ' . $l->getFrequencyMin() . ' min' : 'Frequency not given' ?></span>
          <?php if ($l->getProjectTitle()): ?><span title="Linked public project"><svg class="ico ico-sm" style="vertical-align:-3px"><use href="img/icons.svg#i-projects"/></svg> <?= e($l->getProjectTitle()) ?></span><?php endif; ?>
        </div>
        <div class="line-foot">
          <span class="fare"><?= e($l->getFareLabel()) ?> <small class="muted">TND</small></span>
          <?php if (!$l->isBookable()): ?>
            <span class="badge b-bad">No ticket sales</span>
          <?php elseif ($isClient): ?>
            <button class="btn btn-module btn-sm" type="button" data-buy-line="<?= $l->getId() ?>" data-name="<?= e($l->getName() . ' · ' . $l->getDeparture() . ' → ' . $l->getArrival()) ?>" data-fare="<?= e(number_format($l->getFare(), 3, '.', '')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-ticket"/></svg>Buy a ticket</button>
          <?php elseif (!AuthController::isAuthenticated()): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('login')) ?>">Log in to buy</a>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($isClient): ?>
<!-- ===== My tickets (client) ===== -->
<section class="container" style="padding-bottom:60px" id="my-tickets">
  <div class="sec-head" style="margin-bottom:16px">
    <div><span class="kicker">My tickets</span><h2 style="margin:4px 0 0">Your tickets and their QR codes</h2></div>
    <span class="muted" style="font-size:13.5px;font-weight:600"><?= count($upcoming) ?> upcoming · <?= count($myTickets) ?> in total</span>
  </div>
  <?php if (!$myTickets): ?>
    <div class="empty m-transport"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-ticket"/></svg></div><h3>No ticket yet</h3><p>Choose a line above and click "Buy a ticket". Your QR code will appear here.</p></div>
  <?php else: ?>
  <div class="my-tickets">
    <?php foreach ($myTickets as $t): ?>
    <div class="card ticket m-transport<?= $t->isEditable() ? '' : ' is-off' ?>">
      <div class="tk-qr" title="QR code"><svg class="ico"><use href="img/icons.svg#i-qr"/></svg></div>
      <div class="grow">
        <h4><?= e($t->getLineName()) ?> · <?= e($t->getDeparture()) ?> → <?= e($t->getArrival()) ?></h4>
        <small><svg class="ico ico-sm" style="vertical-align:-3px"><use href="img/icons.svg#i-calendar"/></svg> <?= e($fmtDate($t->getTravelDate())) ?><?= $t->isToday() ? ' (today)' : '' ?> · <?= $t->getQuantity() ?> passenger<?= $t->getQuantity() > 1 ? 's' : '' ?> · <b><?= e($t->getTotalLabel()) ?> TND</b></small>
        <small>Code: <span class="tk-code"><?= e($t->getQrCode()) ?></span></small>
      </div>
      <span class="badge <?= $t->getDisplayBadge() ?>"><?= e($t->getDisplayStatus()) ?></span>
      <div class="tk-actions">
        <?php if ($t->isEditable()): ?>
          <button class="btn btn-ghost btn-sm" type="button" data-edit-ticket="<?= e(json_encode(['id' => $t->getId(), 'travel_date' => $t->getTravelDate(), 'quantity' => $t->getQuantity(), 'fare' => number_format($t->getFare(), 3, '.', ''), 'name' => $t->getLineName() . ' · ' . $t->getDeparture() . ' → ' . $t->getArrival()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg>Change</button>
          <form method="POST" action="<?= e(url('ticket_cancel')) ?>" data-confirm="Your ticket <?= e($t->getQrCode()) ?> for <?= e($fmtDate($t->getTravelDate())) ?> will be canceled and can no longer be used." data-confirm-title="Cancel this ticket?" data-confirm-ok="Yes, cancel it">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="id" value="<?= $t->getId() ?>">
            <button class="btn btn-ghost btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-close"/></svg>Cancel</button>
          </form>
        <?php elseif ($t->isDeletableByClient()): ?>
          <form method="POST" action="<?= e(url('ticket_delete')) ?>" data-confirm="The canceled ticket <?= e($t->getQrCode()) ?> will be removed from your history. This cannot be undone." data-confirm-title="Remove this ticket?" data-confirm-ok="Yes, remove">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="id" value="<?= $t->getId() ?>">
            <button class="btn btn-ghost btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg>Remove</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<!-- Buy a ticket (Create) -->
<div class="modal" id="buy-modal" aria-hidden="true" data-reopen="<?= $buyLine ? '1' : '' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(520px,100%)">
    <div class="modal-head"><h3>Buy a ticket</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('ticket_buy')) ?>" data-validate data-server novalidate data-ticket-form>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="line_id" value="<?= $buyLine ? (int) $buyLine['id'] : '' ?>" data-fare="<?= $buyLine ? e($buyLine['fare']) : '' ?>">
      <div class="modal-body">
        <?php if ($buyLine && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <p style="margin:0 0 14px"><b data-line-name><?= $buyLine ? e($buyLine['name']) : '' ?></b><br><small class="muted"><span data-fare-label><?= $buyLine ? e(number_format((float) $buyLine['fare'], 3)) . ' TND per passenger' : '' ?></span></small></p>
        <?php if ($buyLine && isset($errors['line_id'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['line_id']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $buyLine ? $fe('travel_date') : '' ?>"><label>Travel date <span class="req">*</span></label><input name="travel_date" type="date" class="input" required data-future min="<?= $today ?>" max="<?= $maxDate ?>" data-max-date="<?= $maxDate ?>" value="<?= $buyLine ? e($old['travel_date'] ?? $today) : $today ?>"><span class="err">From today to <?= e($fmtDate($maxDate)) ?></span><?= $buyLine ? $fm('travel_date') : '' ?></div>
          <div class="field<?= $buyLine ? $fe('quantity') : '' ?>"><label>Passengers <span class="req">*</span></label><input name="quantity" type="number" class="input" required min="1" max="<?= TicketModel::MAX_QUANTITY ?>" step="1" data-digits data-qty value="<?= $buyLine ? e($old['quantity'] ?? '1') : '1' ?>"><span class="err">From 1 to <?= TicketModel::MAX_QUANTITY ?> passengers</span><?= $buyLine ? $fm('quantity') : '' ?></div>
        </div>
        <div class="tk-total"><span>Total</span><b data-total>—</b></div>
        <small class="muted">The price is computed again by the server. You can change or cancel the ticket until its travel date.</small>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-ticket"/></svg>Buy</button></div>
    </form>
  </div>
</div>

<!-- Change a ticket (Update) -->
<div class="modal" id="edit-ticket-modal" aria-hidden="true" data-reopen="<?= $editTicket ? '1' : '' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(520px,100%)">
    <div class="modal-head"><h3>Change my ticket</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('ticket_update')) ?>" data-validate data-server novalidate data-ticket-form>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editTicket ? $editTicket->getId() : '' ?>" data-fare="<?= $editTicket ? e($editTicket->getFare()) : '' ?>">
      <div class="modal-body">
        <?php if ($editTicket && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <p style="margin:0 0 14px"><b data-line-name><?= $editTicket ? e($editTicket->getLineName() . ' · ' . $editTicket->getDeparture() . ' → ' . $editTicket->getArrival()) : '' ?></b><br><small class="muted"><span data-fare-label><?= $editTicket ? e(number_format($editTicket->getFare(), 3)) . ' TND per passenger' : '' ?></span></small></p>
        <div class="grid-2">
          <div class="field<?= $editTicket ? $fe('travel_date') : '' ?>"><label>Travel date <span class="req">*</span></label><input name="travel_date" type="date" class="input" required data-future min="<?= $today ?>" max="<?= $maxDate ?>" data-max-date="<?= $maxDate ?>" value="<?= $editTicket ? e($old['travel_date'] ?? '') : '' ?>"><span class="err">From today to <?= e($fmtDate($maxDate)) ?></span><?= $editTicket ? $fm('travel_date') : '' ?></div>
          <div class="field<?= $editTicket ? $fe('quantity') : '' ?>"><label>Passengers <span class="req">*</span></label><input name="quantity" type="number" class="input" required min="1" max="<?= TicketModel::MAX_QUANTITY ?>" step="1" data-digits data-qty value="<?= $editTicket ? e($old['quantity'] ?? '') : '' ?>"><span class="err">From 1 to <?= TicketModel::MAX_QUANTITY ?> passengers</span><?= $editTicket ? $fm('quantity') : '' ?></div>
        </div>
        <div class="tk-total"><span>New total</span><b data-total>—</b></div>
        <small class="muted">The line cannot be changed: cancel this ticket and buy a new one instead.</small>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Close</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save the changes</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/transport.js?v=<?= filemtime(__DIR__ . '/../js/transport.js') ?>"></script>
</body>
</html>
