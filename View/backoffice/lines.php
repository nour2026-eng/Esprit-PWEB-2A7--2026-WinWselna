<?php
/**
 * View/backoffice/lines.php — Win Transport, entity 1: transport lines (ADMIN). Create / Read / Update / Delete,
 * live search + filters + sort, statistics, PDF export. Data from TransportLineController (index.php?action=admin_lines).
 * Expects: $user, $lines (TransportLineModel[]), $lineStats, $projectOptions, $filters, $errors, $old, $csrfToken, $governorates
 */
$page = 'lines'; $title = 'Transport lines';
$errors = $errors ?? []; $old = $old ?? [];
$filtered = $filters['q'] !== '' || $filters['type'] !== '' || $filters['status'] !== '' || $filters['gov'] !== '';
$pdfParams = array_filter($filters, fn($v) => $v !== '');
$reopen = $errors && !isset($old['delete']);                 // a failed create/update re-opens the form with its values
$editing = (int) ($old['id'] ?? 0) > 0;
$o = fn(string $f, string $default = '') => e($old[$f] ?? $default);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$typeColors = ['BUS' => '#1F57B8', 'METRO' => '#7B5CFF', 'TRAIN' => '#2F9E44', 'LOUAGE' => '#E8A317'];
$statusColors = ['ACTIVE' => '#0F9488', 'DISRUPTED' => '#E8A317', 'SUSPENDED' => '#E70013'];
$topMax = $lineStats['top'] ? max(array_map(fn($r) => (float) $r['revenue'], $lineStats['top'])) : 0;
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
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Transport</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Transport lines</span></div>
      <h1><span class="m-dot"></span>Transport lines</h1>
      <p>Entity 1 of Win Transport · bus, metro, train and louage lines, optionally served or improved by a project. A suspended line sells no ticket.</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_tickets')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-ticket"/></svg>Tickets</a>
      <a class="btn btn-ghost" href="<?= e(url('admin_lines_pdf', $pdfParams)) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <button class="btn btn-primary" data-crud-add="line-modal" data-title="Add a line"><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Add a line</button>
    </div>
  </div>

  <!-- ===== statistics of the module (read from the database) ===== -->
  <div class="sum-chips">
    <div class="sum-chip" style="--c:var(--c-transport)"><i></i><b><?= (int) $lineStats['total'] ?></b>lines</div>
    <?php foreach (TransportLineModel::STATUSES as $k => $l): ?>
      <div class="sum-chip" style="--c:<?= $statusColors[$k] ?>"><i></i><b><?= (int) $lineStats['byStatus'][$k] ?></b><?= e(strtolower($l)) ?></div>
    <?php endforeach; ?>
    <div class="sum-chip" style="--c:var(--navy)"><i></i><b><?= e(number_format($lineStats['avgFare'], 3)) ?></b>TND average fare</div>
  </div>
  <div class="tr-stats">
    <div class="panel"><div class="panel-head"><h3>Lines by type</h3></div><div class="panel-body">
      <svg class="donut" data-donut="<?= e(json_encode(array_values($lineStats['byType']))) ?>" data-colors="<?= e(json_encode(array_values($typeColors))) ?>" data-label="lines" role="img" aria-label="Lines by type"></svg>
      <div class="tr-legend"><?php foreach (TransportLineModel::TYPES as $k => $l): ?><span><i style="background:<?= $typeColors[$k] ?>"></i><?= e($l) ?> · <?= (int) $lineStats['byType'][$k] ?></span><?php endforeach; ?></div>
    </div></div>
    <div class="panel"><div class="panel-head"><h3>Lines by status</h3></div><div class="panel-body">
      <svg class="donut" data-donut="<?= e(json_encode(array_values($lineStats['byStatus']))) ?>" data-colors="<?= e(json_encode(array_values($statusColors))) ?>" data-label="lines" role="img" aria-label="Lines by status"></svg>
      <div class="tr-legend"><?php foreach (TransportLineModel::STATUSES as $k => $l): ?><span><i style="background:<?= $statusColors[$k] ?>"></i><?= e($l) ?> · <?= (int) $lineStats['byStatus'][$k] ?></span><?php endforeach; ?></div>
    </div></div>
    <div class="panel"><div class="panel-head"><h3>Top lines by revenue</h3></div><div class="panel-body">
      <?php if (!$lineStats['top']): ?>
        <p class="muted" style="margin:0">No ticket sold yet: the most profitable lines will appear here.</p>
      <?php else: ?>
        <div class="mod-bars">
          <?php foreach ($lineStats['top'] as $r): $pct = $topMax > 0 ? (int) round((float) $r['revenue'] / $topMax * 100) : 0; ?>
            <div class="mod-bar m-transport"><div class="lbl"><span><?= e($r['name']) ?> <small class="muted">· <?= e($r['governorate']) ?> · <?= (int) $r['passengers'] ?> passengers</small></span><b><?= e(number_format((float) $r['revenue'], 3)) ?> TND</b></div><div class="progress"><i data-v="<?= $pct ?>"></i></div></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div></div>
  </div>

  <div class="panel" data-table>
    <!-- live search / filters / sort (common.js): no Apply button, no page reload -->
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_lines">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Line, departure, arrival, governorate, project…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="type" aria-label="Filter by type"><option value="">All types</option><?php foreach (TransportLineModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (TransportLineModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="gov" aria-label="Filter by governorate"><option value="">All governorates</option><?php foreach ($governorates as $g): ?><option value="<?= e($g) ?>" <?= $filters['gov'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (TransportLineController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_lines')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($lines) ?> line<?= count($lines) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Line</th><th>Route</th><th>Fare (TND)</th><th>Frequency</th><th>Status</th><th>Tickets</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($lines as $l):
          $msg = 'The line "' . $l->getName() . '" (' . $l->getGovernorate() . ') will be permanently deleted'
               . ($l->getTicketsCount() > 0 ? ', with its ' . $l->getTicketsCount() . ' ticket' . ($l->getTicketsCount() > 1 ? 's' : '') . ' (history)' : '') . '.'
               . ($l->getUpcomingValid() > 0 ? ' It still has ' . $l->getUpcomingValid() . ' valid upcoming ticket(s): the deletion will be refused until you suspend it.' : '')
               . ' This cannot be undone.';
          $row = ['id' => $l->getId(), 'name' => $l->getName(), 'type' => $l->getType(), 'departure' => $l->getDeparture(), 'arrival' => $l->getArrival(),
                  'governorate' => $l->getGovernorate(), 'fare' => number_format($l->getFare(), 3, '.', ''), 'frequency_min' => $l->getFrequencyMin() ?? '',
                  'status' => $l->getStatus(), 'project_id' => $l->getProjectId() ?? ''];
        ?>
          <tr>
            <td data-v="<?= e(mb_strtolower($l->getName())) ?>"><div class="who-txt"><b><?= e($l->getName()) ?> <span class="badge <?= $l->getTypeBadge() ?>"><?= e($l->getTypeLabel()) ?></span></b><small><?= e($l->getGovernorate()) ?> · #<?= $l->getId() ?><?= $l->getProjectTitle() ? ' · project: ' . e($l->getProjectTitle()) : '' ?></small></div></td>
            <td data-v="<?= e(mb_strtolower($l->getDeparture())) ?>"><div class="cell-2"><span><?= e($l->getDeparture()) ?></span><small>→ <?= e($l->getArrival()) ?></small></div></td>
            <td data-v="<?= $l->getFare() ?>" class="strong"><?= e($l->getFareLabel()) ?></td>
            <td data-v="<?= $l->getFrequencyMin() ?? 9999 ?>"><?= $l->getFrequencyMin() ? 'every ' . $l->getFrequencyMin() . ' min' : '<span class="muted">—</span>' ?></td>
            <td data-v="<?= e($l->getStatus()) ?>"><span class="badge <?= $l->getStatusBadge() ?>"><?= e($l->getStatusLabel()) ?></span></td>
            <td data-v="<?= $l->getTicketsCount() ?>"><div class="cell-2"><span><?= $l->getTicketsCount() ?> sold</span><small><?= e(number_format($l->getRevenue(), 3)) ?> TND<?= $l->getUpcomingValid() ? ' · ' . $l->getUpcomingValid() . ' upcoming' : '' ?></small></div></td>
            <td><div class="row-actions">
              <a class="act view" title="Tickets of this line" href="<?= e(url('admin_tickets', ['line' => $l->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-ticket"/></svg></a>
              <button class="act edit" title="Edit" data-crud-edit="line-modal" data-title="Edit line #<?= $l->getId() ?>" data-row="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <form method="POST" action="<?= e(url('admin_line_delete')) ?>" data-confirm="<?= e($msg) ?>" data-confirm-title="Delete this line?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $l->getId() ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$lines): ?>
          <tr class="empty-row"><td colspan="7"><?= $filtered ? 'No line matches your search.' : 'No transport line yet. Click "Add a line" to create the first one.' ?></td></tr>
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

<!-- Create / Update form (same form: an empty id = create) -->
<div class="modal" id="line-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Add a line" data-title-edit="Edit line #<?= (int) ($old['id'] ?? 0) ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(680px,100%)">
    <div class="modal-head"><h3 data-modal-title>Add a line</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_line_save')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editing ? (int) $old['id'] : '' ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('name') ?>"><label>Line name <span class="req">*</span></label><input name="name" class="input" required data-min="2" data-max="100" maxlength="100" placeholder="e.g. Bus 28" value="<?= $o('name') ?>"><span class="err">2 to 100 characters</span><?= $fm('name') ?></div>
          <div class="field<?= $fe('type') ?>"><label>Type <span class="req">*</span></label><select name="type" class="select" required><option value="">Choose…</option><?php foreach (TransportLineModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['type'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><span class="err">Choose a type</span><?= $fm('type') ?></div>
          <div class="field<?= $fe('departure') ?>"><label>Departure <span class="req">*</span></label><input name="departure" class="input" required data-min="2" data-max="120" maxlength="120" placeholder="e.g. Tunis Marine" value="<?= $o('departure') ?>"><span class="err">2 to 120 characters</span><?= $fm('departure') ?></div>
          <div class="field<?= $fe('arrival') ?>"><label>Arrival <span class="req">*</span></label><input name="arrival" class="input" required data-min="2" data-max="120" maxlength="120" data-differs="departure" placeholder="e.g. La Marsa" value="<?= $o('arrival') ?>"><span class="err">2 to 120 characters, different from the departure</span><?= $fm('arrival') ?></div>
          <div class="field<?= $fe('governorate') ?>"><label>Governorate <span class="req">*</span></label><select name="governorate" class="select" required><option value="">Choose…</option><?php foreach ($governorates as $g): ?><option value="<?= e($g) ?>" <?= ($old['governorate'] ?? '') === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select><span class="err">Choose a governorate</span><?= $fm('governorate') ?></div>
          <div class="field<?= $fe('fare') ?>"><label>Fare (TND) <span class="req">*</span></label><input name="fare" type="number" class="input" required min="0.1" max="100" step="0.001" placeholder="e.g. 0.800" value="<?= $o('fare') ?>"><span class="err">Between 0.100 and 100.000 TND</span><?= $fm('fare') ?></div>
          <div class="field<?= $fe('frequency_min') ?>"><label>Frequency (minutes)</label><input name="frequency_min" type="number" class="input" min="1" max="240" step="1" data-digits placeholder="e.g. 15" value="<?= $o('frequency_min') ?>"><span class="err">A whole number between 1 and 240</span><?= $fm('frequency_min') ?></div>
          <div class="field<?= $fe('status') ?>"><label>Status <span class="req">*</span></label><select name="status" class="select" required data-default="ACTIVE"><?php foreach (TransportLineModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['status'] ?? 'ACTIVE') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><span class="err">Choose a status</span><small class="muted">Suspended: no ticket can be bought, and the upcoming valid tickets are canceled.</small><?= $fm('status') ?></div>
          <div class="field<?= $fe('project_id') ?>" style="grid-column:1/-1"><label>Linked project <small class="muted">(optional)</small></label><select name="project_id" class="select"><option value="">None</option><?php foreach ($projectOptions as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (string) ($old['project_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?> · <?= e($p['governorate']) ?></option><?php endforeach; ?></select><span class="err">Choose a project from the list</span><?php if (!$projectOptions): ?><small class="muted">No project in the database yet (Win Projects).</small><?php endif; ?><?= $fm('project_id') ?></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/transport.js?v=<?= filemtime(__DIR__ . '/../js/transport.js') ?>"></script>
</body>
</html>
