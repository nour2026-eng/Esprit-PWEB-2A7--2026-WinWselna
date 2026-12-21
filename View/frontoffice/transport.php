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

  <!-- Live map (advanced feature): stations, vehicles with their speed, stations near you -->
  <a class="card tm-cta m-transport lift" href="<?= e(url('transport_map')) ?>">
    <span class="tm-cta-text">
      <span class="tm-live"><i></i>Live map</span>
      <b>Where's my metro? See it coming.</b>
      <small class="muted">Metro, TGM and trains on the map: the vehicles moving with their speed, the next arrivals and the stations closest to you.</small>
      <span class="btn btn-module btn-sm">Open the live map<svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></span>
    </span>
    <!-- mini-map (drawn, not a screenshot): lines, stations, vehicles moving, you + the nearest station -->
    <span class="tm-cta-map" aria-hidden="true">
      <svg viewBox="0 0 300 170" preserveAspectRatio="xMidYMid slice">
        <rect width="300" height="170" class="mm-land"/>
        <path class="mm-street" d="M0 30 L300 48 M0 112 L300 96 M60 0 L48 170 M200 0 L222 170 M0 150 L120 170"/>
        <path class="mm-water" d="M178 118 C190 96 250 94 282 110 C300 120 292 148 262 150 C226 154 172 142 178 118 Z"/>
        <g class="mm-lines">
          <path id="mm-a" style="--c:#2F6FDB" d="M20 140 C80 120 110 90 150 85 S240 60 285 20"/>
          <path id="mm-b" style="--c:#E8590C" d="M150 165 C150 130 150 100 150 85 S160 30 170 8"/>
          <path id="mm-c" style="--c:#0F9488" d="M150 85 C190 95 230 110 290 140"/>
          <path id="mm-d" style="--c:#2F9E44" d="M15 60 C60 70 110 80 150 85"/>
        </g>
        <g class="mm-stops">
          <circle cx="20" cy="140" r="3.4" style="--c:#2F6FDB"/><circle cx="92.5" cy="107" r="3.4" style="--c:#2F6FDB"/>
          <circle cx="215.6" cy="65.6" r="3.4" style="--c:#2F6FDB"/><circle cx="285" cy="20" r="3.4" style="--c:#2F6FDB"/>
          <circle cx="150" cy="125" r="3.4" style="--c:#E8590C"/><circle cx="156" cy="49" r="3.4" style="--c:#E8590C"/>
          <circle cx="212.5" cy="105" r="3.4" style="--c:#0F9488"/><circle cx="290" cy="140" r="3.4" style="--c:#0F9488"/>
          <circle cx="15" cy="60" r="3.4" style="--c:#2F9E44"/><circle cx="84.4" cy="74.4" r="3.4" style="--c:#2F9E44"/>
          <circle cx="150" cy="85" r="5.2" class="mm-hub"/>
        </g>
        <!-- the vehicles follow the line paths (CSS offset-path) -->
        <circle class="mm-veh v-a" r="5.2" style="--c:#2F6FDB"/>
        <circle class="mm-veh v-a2" r="5.2" style="--c:#2F6FDB"/>
        <circle class="mm-veh v-b" r="5.2" style="--c:#E8590C"/>
        <circle class="mm-veh v-c" r="5.2" style="--c:#0F9488"/>
        <circle class="mm-veh v-d" r="5.2" style="--c:#2F9E44"/>
        <!-- you + the nearest station -->
        <circle class="mm-near" cx="92.5" cy="107" r="7"/>
        <circle class="mm-me-ring" cx="108" cy="130" r="7"/>
        <circle class="mm-me" cx="108" cy="130" r="5"/>
      </svg>
      <span class="tm-cta-tag"><svg class="ico ico-sm"><use href="img/icons.svg#i-locate"/></svg>Nearest station: 3 min walk</span>
    </span>
  </a>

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
      <?php if (isset($ticketQr[$t->getId()])): ?>
      <!-- real QR code (built by the server, QrCode::svg): the agent scans it on board -->
      <button class="tk-qr has-qr" type="button" data-open="qr-<?= $t->getId() ?>" aria-label="Show the QR code of ticket <?= e($t->getQrCode()) ?> in big"><?= $ticketQr[$t->getId()] ?></button>
      <?php else: ?>
      <div class="tk-qr" title="This ticket can no longer be used"><svg class="ico"><use href="img/icons.svg#i-qr"/></svg></div>
      <?php endif; ?>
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

<!-- QR code of a ticket, in big: shown to the agent on board -->
<?php foreach ($myTickets as $t): if (!isset($ticketQr[$t->getId()])) continue; ?>
<div class="modal" id="qr-<?= $t->getId() ?>" aria-hidden="true">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(400px,100%)">
    <div class="modal-head"><h3>My ticket</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <div class="modal-body qr-big">
      <div class="ticket-qr"><?= $ticketQr[$t->getId()] ?></div>
      <span class="tk-code"><?= e($t->getQrCode()) ?></span>
      <p style="margin:0"><b><?= e($t->getLineName()) ?></b> · <?= e($t->getDeparture()) ?> → <?= e($t->getArrival()) ?><br>
        <small class="muted"><?= e($fmtDate($t->getTravelDate())) ?><?= $t->isToday() ? ' (today)' : '' ?> · <?= $t->getQuantity() ?> passenger<?= $t->getQuantity() > 1 ? 's' : '' ?></small></p>
      <p class="muted" style="font-size:13px;margin:0">Show this QR code to the agent on board: it is valid once, on its travel date.</p>
    </div>
  </div>
</div>
<?php endforeach; ?>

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
