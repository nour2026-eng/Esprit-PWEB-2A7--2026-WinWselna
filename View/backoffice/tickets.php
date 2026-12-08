<?php
/**
 * View/backoffice/tickets.php — Win Transport, entity 2: tickets (JOIN transport_lines + users).
 * ADMIN only (the back office is reserved to administrators): Create (sell for a client) / Read / Update / Delete,
 * check by QR code, statistics, PDF. Agents check tickets on board from their agent space (agent.php → agent_ticket_check).
 * Expects: $user, $tickets (TicketModel[]), $ticketStats, $lineOptions, $clientOptions, $filters, $errors, $old, $csrfToken
 */
$page = 'tickets'; $title = 'Tickets';
$errors = $errors ?? []; $old = $old ?? [];
$isAdmin = $user->getRole() === 'ADMIN';
$filtered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['when'] !== '' || $filters['line'] !== '';
$pdfParams = array_filter($filters, fn($v) => $v !== '');
$checkFailed = $errors && isset($old['check']);
$reopen = $isAdmin && $errors && !isset($old['delete']) && !isset($old['check']);
$editing = (int) ($old['id'] ?? 0) > 0;
$o = fn(string $f, string $default = '') => e($old[$f] ?? $default);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$fmtDate = fn(string $d) => date('d M Y', strtotime($d));
$statusColors = ['VALID' => '#0F9488', 'USED' => '#8A97A8', 'CANCELED' => '#E70013'];
$monthLabels = array_map(fn($m) => date('M', strtotime($m . '-01')), array_keys($ticketStats['perMonth']));
$today = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+' . TicketModel::SALE_WINDOW_DAYS . ' days'));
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
<main class="content m-transport">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Transport</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Tickets</span></div>
      <h1><span class="m-dot"></span>Tickets</h1>
      <p>Entity 2 of Win Transport · bought by clients (user_id) for a line (line_id). The total is always computed by the server (fare × quantity). Agents check them on board with the QR code from their agent space.</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <?php if ($isAdmin): ?><a class="btn btn-ghost" href="<?= e(url('admin_lines')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-transport"/></svg>Lines</a><?php endif; ?>
      <a class="btn btn-ghost" href="<?= e(url('admin_tickets_pdf', $pdfParams)) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <?php if ($isAdmin): ?><button class="btn btn-primary" data-crud-add="ticket-modal" data-title="Sell a ticket"><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Sell a ticket</button><?php endif; ?>
    </div>
  </div>

  <!-- ===== check on board (agent + admin) ===== -->
  <div class="panel" id="qr-check" style="margin-bottom:16px">
    <div class="panel-head"><h3><svg class="ico ico-sm" style="vertical-align:-3px;color:var(--m)"><use href="img/icons.svg#i-qr"/></svg> Check a ticket on board</h3><span class="muted" style="font-size:12.5px">Today: <?= (int) $ticketStats['todayUsed'] ?> checked / <?= (int) $ticketStats['today'] ?> tickets</span></div>
    <div class="panel-body">
      <form class="qr-check" method="POST" action="<?= e(url('admin_ticket_check')) ?>" data-validate data-server novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <div class="field<?= $checkFailed ? ' has-error' : '' ?>">
          <input name="qr_code" class="input" required data-qr maxlength="20" placeholder="QR code, e.g. WW-3F9A1C7B20" autocomplete="off" value="<?= $checkFailed ? $o('qr_code') : '' ?>" aria-label="QR code">
          <span class="err">Format: WW- followed by 10 characters (0-9, A-F)</span>
          <?php if ($checkFailed): ?><span class="err-srv"><?= e(reset($errors)) ?></span><?php endif; ?>
        </div>
        <button class="btn btn-teal" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Validate the ticket</button>
      </form>
      <small class="muted">Rules: the ticket must exist, be valid, be for today and its line must not be suspended. It then becomes "used" and can never be used again.</small>
    </div>
  </div>

  <!-- ===== statistics of the module ===== -->
  <div class="sum-chips">
    <div class="sum-chip" style="--c:var(--c-transport)"><i></i><b><?= (int) $ticketStats['total'] ?></b>tickets</div>
    <?php foreach (TicketModel::STATUSES as $k => $l): ?>
      <div class="sum-chip" style="--c:<?= $statusColors[$k] ?>"><i></i><b><?= (int) $ticketStats['byStatus'][$k] ?></b><?= e(strtolower($l)) ?></div>
    <?php endforeach; ?>
    <div class="sum-chip" style="--c:var(--navy)"><i></i><b><?= (int) $ticketStats['passengers'] ?></b>passengers</div>
    <div class="sum-chip" style="--c:#2F9E44"><i></i><b><?= e(number_format($ticketStats['revenue'], 3)) ?></b>TND revenue</div>
  </div>
  <div class="tr-stats" style="grid-template-columns:2fr 1fr">
    <div class="panel"><div class="panel-head"><h3>Tickets sold per month</h3><div class="legend-row"><span><i style="background:#0F9488"></i>Tickets (not canceled)</span></div></div><div class="panel-body">
      <svg class="chart" data-line="<?= e(json_encode([array_column($ticketStats['perMonth'], 'tickets')])) ?>" data-colors='["#0F9488"]' data-labels="<?= e(json_encode($monthLabels)) ?>" role="img" aria-label="Tickets sold per month"></svg>
    </div></div>
    <div class="panel"><div class="panel-head"><h3>Tickets by status</h3></div><div class="panel-body">
      <svg class="donut" data-donut="<?= e(json_encode(array_values($ticketStats['byStatus']))) ?>" data-colors="<?= e(json_encode(array_values($statusColors))) ?>" data-label="tickets" role="img" aria-label="Tickets by status"></svg>
      <div class="tr-legend"><?php foreach (TicketModel::STATUSES as $k => $l): ?><span><i style="background:<?= $statusColors[$k] ?>"></i><?= e($l) ?> · <?= (int) $ticketStats['byStatus'][$k] ?></span><?php endforeach; ?></div>
    </div></div>
  </div>

  <div class="panel" data-table>
    <!-- live search / filters / sort (common.js) -->
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_tickets">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="QR code, client, email, line, stop…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (TicketModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="when" aria-label="Filter by travel date"><option value="">Any travel date</option><?php foreach (TicketController::WHEN as $k => $l): ?><option value="<?= $k ?>" <?= $filters['when'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="line" aria-label="Filter by line"><option value="">All lines</option><?php foreach ($lineOptions as $lo): ?><option value="<?= (int) $lo['id'] ?>" <?= $filters['line'] === (string) $lo['id'] ? 'selected' : '' ?>><?= e($lo['name']) ?> · <?= e($lo['governorate']) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (TicketController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_tickets')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($tickets) ?> ticket<?= count($tickets) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Ticket</th><th>Client</th><th>Line</th><th>Travel date</th><th>Total (TND)</th><th>Status</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $t):
          $row = ['id' => $t->getId(), 'user_id' => $t->getUserId(), 'line_id' => $t->getLineId(), 'travel_date' => $t->getTravelDate(),
                  'quantity' => $t->getQuantity(), 'status' => $t->getStatus()];
        ?>
          <tr>
            <td data-v="<?= e($t->getQrCode()) ?>"><div class="who-txt"><b><span class="qr-code"><?= e($t->getQrCode()) ?></span></b><small>#<?= $t->getId() ?> · bought <?= e(date('d M Y H:i', strtotime($t->getPurchasedAt()))) ?></small></div></td>
            <td data-v="<?= e(mb_strtolower($t->getUserFullName())) ?>"><div class="cell-2"><span><?= e($t->getUserFullName()) ?></span><small><?= e($t->getUserEmail()) ?></small></div></td>
            <td data-v="<?= e(mb_strtolower($t->getLineName())) ?>"><div class="cell-2"><span><?= e($t->getLineName()) ?><?= $t->getLineStatus() === 'SUSPENDED' ? ' <span class="badge b-bad">suspended</span>' : '' ?></span><small><?= e($t->getDeparture()) ?> → <?= e($t->getArrival()) ?></small></div></td>
            <td data-v="<?= e($t->getTravelDate()) ?>"><div class="cell-2"><span><?= e($fmtDate($t->getTravelDate())) ?></span><small><?= $t->isToday() ? '<b style="color:var(--teal-d)">today</b>' : ($t->isPast() ? 'past' : 'upcoming') ?></small></div></td>
            <td data-v="<?= $t->getTotalPrice() ?>"><div class="cell-2"><span class="strong"><?= e($t->getTotalLabel()) ?></span><small><?= $t->getQuantity() ?> passenger<?= $t->getQuantity() > 1 ? 's' : '' ?></small></div></td>
            <td data-v="<?= e($t->getStatus()) ?>"><span class="badge <?= $t->getDisplayBadge() ?>"><?= e($t->getDisplayStatus()) ?></span></td>
            <td><div class="row-actions">
              <?php if ($isAdmin): ?>
                <?php if ($t->getStatus() !== 'USED'): ?>
                <button class="act edit" title="Edit" data-crud-edit="ticket-modal" data-title="Edit ticket #<?= $t->getId() ?>" data-row="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
                <?php endif; ?>
                <form method="POST" action="<?= e(url('admin_ticket_delete')) ?>" data-confirm="Ticket <?= e($t->getQrCode()) ?> of <?= e($t->getUserFullName()) ?> (<?= e($t->getLineName()) ?>, <?= e($fmtDate($t->getTravelDate())) ?>) will be permanently deleted. This cannot be undone." data-confirm-title="Delete this ticket?" data-confirm-ok="Yes, delete">
                  <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                  <input type="hidden" name="id" value="<?= $t->getId() ?>">
                  <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
                </form>
              <?php elseif ($t->getStatus() === 'VALID' && $t->isToday()): ?>
                <form method="POST" action="<?= e(url('admin_ticket_check')) ?>" data-confirm="Mark ticket <?= e($t->getQrCode()) ?> (<?= $t->getQuantity() ?> passenger(s), <?= e($t->getLineName()) ?>) as used?" data-confirm-title="Check this ticket?" data-confirm-ok="Yes, validate" data-confirm-safe>
                  <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                  <input type="hidden" name="qr_code" value="<?= e($t->getQrCode()) ?>">
                  <button class="act view" type="submit" title="Validate on board"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg></button>
                </form>
              <?php else: ?>
                <span class="muted" style="font-size:12px">—</span>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?>
          <tr class="empty-row"><td colspan="7"><?= $filtered ? 'No ticket matches your search.' : 'No ticket sold yet. Clients buy them on the website (Transport page).' ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="t-info"></span><div class="pager"></div></div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</div>
</div>

<?php if ($isAdmin): ?>
<!-- Create (sell for a client) / Update form — an empty id = create -->
<div class="modal" id="ticket-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Sell a ticket" data-title-edit="Edit ticket #<?= (int) ($old['id'] ?? 0) ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(640px,100%)">
    <div class="modal-head"><h3 data-modal-title>Sell a ticket</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_ticket_save')) ?>" data-validate data-server novalidate data-ticket-form>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editing ? (int) $old['id'] : '' ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('user_id') ?>" style="grid-column:1/-1" data-create-only><label>Client <span class="req">*</span></label><select name="user_id" class="select" required><option value="">Choose…</option><?php foreach ($clientOptions as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (string) ($old['user_id'] ?? '') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?> · <?= e($c['email']) ?></option><?php endforeach; ?></select><span class="err">Choose a client</span><?= $fm('user_id') ?></div>
          <div class="field<?= $fe('line_id') ?>" style="grid-column:1/-1"><label>Line <span class="req">*</span></label><select name="line_id" class="select" required data-fare-source><option value="">Choose…</option><?php foreach ($lineOptions as $lo): ?><option value="<?= (int) $lo['id'] ?>" data-fare="<?= e($lo['fare']) ?>" <?= (string) ($old['line_id'] ?? '') === (string) $lo['id'] ? 'selected' : '' ?>><?= e($lo['name']) ?> · <?= e($lo['governorate']) ?> · <?= e(number_format((float) $lo['fare'], 3)) ?> TND<?= $lo['status'] === 'SUSPENDED' ? ' (suspended)' : '' ?></option><?php endforeach; ?></select><span class="err">Choose a line</span><?= $fm('line_id') ?></div>
          <div class="field<?= $fe('travel_date') ?>"><label>Travel date <span class="req">*</span></label><input name="travel_date" type="date" class="input" required data-max-date="<?= $maxDate ?>" value="<?= $o('travel_date', $today) ?>" data-default="<?= $today ?>"><span class="err">A valid date (today → <?= e($fmtDate($maxDate)) ?> for a valid ticket)</span><?= $fm('travel_date') ?></div>
          <div class="field<?= $fe('quantity') ?>"><label>Passengers <span class="req">*</span></label><input name="quantity" type="number" class="input" required min="1" max="<?= TicketModel::MAX_QUANTITY ?>" step="1" data-digits data-qty value="<?= $o('quantity', '1') ?>" data-default="1"><span class="err">A whole number from 1 to <?= TicketModel::MAX_QUANTITY ?></span><?= $fm('quantity') ?></div>
          <div class="field<?= $fe('status') ?>" style="grid-column:1/-1" data-edit-only hidden><label>Status <span class="req">*</span></label><select name="status" class="select" data-default="VALID"><?php foreach (TicketModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['status'] ?? 'VALID') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><span class="err">Choose a status</span><small class="muted">A used ticket can no longer be modified. A canceled ticket becomes valid again only for a date from today, on a line that is not suspended.</small><?= $fm('status') ?></div>
        </div>
        <div class="tk-preview"><span>Total computed by the server <small class="muted" data-fare-label></small></span><b data-total>—</b></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/transport.js?v=<?= filemtime(__DIR__ . '/../js/transport.js') ?>"></script>
</body>
</html>
