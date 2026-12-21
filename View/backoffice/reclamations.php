<?php
/**
 * View/backoffice/reclamations.php — Win Safe, entity 1: reclamations (ADMIN). Statistics + Create (on behalf of a
 * citizen) / Read / Update / Delete, live search + filters + sort, PDF export. Data: ReclamationController.
 * Expects: $user, $reclamations (ReclamationModel[]), $safeStats, $filters, $projectOptions, $clientOptions,
 *          $errors, $old, $csrfToken, $sosAlerts + $sosSig (Win Safe SOS live alerts)
 */
$page = 'reclamations'; $title = 'Reclamations';
$errors = $errors ?? []; $old = $old ?? [];
$filtered = $filters['q'] !== '' || $filters['type'] !== '' || $filters['status'] !== '' || $filters['project'] !== '';
$pdfParams = array_filter($filters, fn($v) => $v !== '');
$reopen = $errors && !isset($old['delete']);                 // a failed create/update re-opens the form with its values
$editing = (int) ($old['id'] ?? 0) > 0;
$o = fn(string $f, string $default = '') => e($old[$f] ?? $default);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '—';
$s = $safeStats;
$pct = fn($n, $t) => $t ? (int) round($n * 100 / $t) : 0;
$maxMonth = max(1, ...array_values($s['perMonth']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
</head>
<body class="admin">
<div class="admin-wrap">
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<div class="main">
<?php require __DIR__ . '/includes/topbar.php'; ?>
<main class="content m-safe">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Safe</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Reclamations</span></div>
      <h1><span class="m-dot"></span>Reclamations</h1>
      <p>Entity 1 of Win Safe · sent by citizens (user_id), optionally about a project. Agents answer them with Responses (entity 2).</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_reclamations_pdf', $pdfParams)) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <button class="btn btn-primary" data-crud-add="reclamation-modal" data-title="Record a reclamation"><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Record a reclamation</button>
    </div>
  </div>

  <!-- ===== Win Safe SOS: live alerts (position, citizen's phone, numbers to call, nearest help) ===== -->
  <?php $sosViewer = 'ADMIN'; require __DIR__ . '/../frontoffice/includes/sos-panel.php'; ?>

  <!-- ===== Statistics (computed by ReclamationController::stats()) ===== -->
  <div class="kpis">
    <div class="kpi m-safe"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg><span class="trend"><?= (int) $s['byStatus']['SENT'] ?> to process</span><b data-count="<?= (int) $s['total'] ?>">0</b><span>Reclamations</span></div>
    <div class="kpi kpi-light m-safe"><svg class="ico"><use href="img/icons.svg#i-sos"/></svg><span class="trend">priority</span><b><?= (int) $s['urgent'] ?></b><span>Open SOS emergencies</span></div>
    <div class="kpi kpi-light m-safe"><svg class="ico"><use href="img/icons.svg#i-check"/></svg><span class="trend"><?= (int) $s['byStatus']['DONE'] ?> done</span><b><?= (int) $s['resolvedPct'] ?>%</b><span>Resolution rate</span></div>
    <div class="kpi kpi-light m-safe"><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><span class="trend"><?= (int) $s['responses'] ?> responses</span><b><?= e(ReclamationController::formatDelay($s['avgMinutes'])) ?></b><span>Average time to first response</span></div>
  </div>
  <div class="grid-3" style="margin-bottom:16px">
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-chart"/></svg>By status</h3></div>
      <div class="panel-body mod-bars">
        <?php foreach (ReclamationModel::STATUSES as $k => $l): ?>
          <div class="mod-bar" style="--m:var(--<?= ['SENT' => 'navy-3', 'ONGOING' => 'c-transport', 'DONE' => 'teal'][$k] ?>)"><div class="lbl"><span><?= e($l) ?></span><b><?= (int) $s['byStatus'][$k] ?></b></div><div class="progress"><i data-v="<?= $pct($s['byStatus'][$k], $s['total']) ?>"></i></div></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-filter"/></svg>By type</h3></div>
      <div class="panel-body mod-bars">
        <?php foreach (ReclamationModel::TYPES as $k => $l): ?>
          <div class="mod-bar" style="--m:var(--<?= ['INCIDENT' => 'c-transport', 'DAMAGE' => 'c-event', 'SOS' => 'red'][$k] ?>)"><div class="lbl"><span><?= e($l) ?></span><b><?= (int) $s['byType'][$k] ?></b></div><div class="progress"><i data-v="<?= $pct($s['byType'][$k], $s['total']) ?>"></i></div></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg>Last 6 months</h3></div>
      <div class="panel-body mod-bars">
        <?php foreach ($s['perMonth'] as $m => $n): ?>
          <div class="mod-bar" style="--m:var(--c-safe)"><div class="lbl"><span><?= e(date('M Y', strtotime($m . '-01'))) ?></span><b><?= (int) $n ?></b></div><div class="progress"><i data-v="<?= $pct($n, $maxMonth) ?>"></i></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <?php if ($s['topProjects']): ?>
  <div class="sum-chips">
    <span class="sum-chip" style="--c:var(--c-projects)">Most reported projects:</span>
    <?php foreach ($s['topProjects'] as $tp): ?><span class="sum-chip" style="--c:var(--c-projects)"><i></i><?= e($tp['title']) ?> <b><?= (int) $tp['n'] ?></b></span><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="panel" data-table>
    <!-- live search / filters / sort (common.js): no Apply button, no page reload -->
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_reclamations">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="#id, location, description, citizen, project…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="type" aria-label="Filter by type"><option value="">All types</option><?php foreach (ReclamationModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <select class="select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (ReclamationModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <select class="select" name="project" aria-label="Filter by project"><option value="">Any project</option><option value="none" <?= $filters['project'] === 'none' ? 'selected' : '' ?>>No project</option><?php foreach ($projectOptions as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $filters['project'] === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (ReclamationController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_reclamations')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($reclamations) ?> reclamation<?= count($reclamations) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Reclamation</th><th>Citizen</th><th>Type</th><th>Status</th><th>Responses</th><th>Sent</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($reclamations as $r):
          $row = ['id' => $r->getId(), 'type' => $r->getType(), 'status' => $r->getStatus(), 'location' => $r->getLocation(),
                  'description' => $r->getDescription(), 'project_id' => (string) ($r->getProjectId() ?? ''), 'user_id' => $r->getUserId()];
          $msg = 'Reclamation #' . $r->getId() . ' (' . $r->getLocation() . ') will be permanently deleted'
               . ($r->getResponsesCount() ? ', with its ' . $r->getResponsesCount() . ' response' . ($r->getResponsesCount() > 1 ? 's' : '') : '')
               . ($r->hasPhoto() ? ' and its photo' : '') . '. This cannot be undone.';
        ?>
          <tr>
            <td data-v="<?= $r->getId() ?>"><div class="who"><?php if ($r->hasPhoto()): ?><span class="thumb" style="width:54px;height:38px;border-radius:9px;overflow:hidden;flex:none"><img src="<?= e(url('reclamation_photo', ['id' => $r->getId()])) ?>" alt="" style="width:100%;height:100%;object-fit:cover;display:block"></span><?php endif; ?><div class="who-txt"><b>#<?= $r->getId() ?> · <?= e($r->getLocation()) ?></b><small><?= e(mb_strimwidth($r->getDescription(), 0, 90, '…')) ?></small><?php if ($r->getProjectTitle() !== ''): ?><small style="color:var(--c-projects);font-weight:600"><?= e($r->getProjectTitle()) ?></small><?php endif; ?></div></div></td>
            <td data-v="<?= e(mb_strtolower($r->getClientName())) ?>"><div class="cell-2"><b style="font-weight:600;color:var(--ink)"><?= e($r->getClientName()) ?></b><small style="overflow-wrap:anywhere"><?= e($r->getClientEmail()) ?></small></div></td>
            <td data-v="<?= e($r->getType()) ?>"><span class="badge <?= ReclamationModel::TYPE_BADGES[$r->getType()] ?? 'b-gray' ?>" title="<?= e($r->getTypeLabel()) ?>"><?= e($r->getType() === 'SOS' ? 'SOS' : $r->getTypeLabel()) ?></span></td>
            <td data-v="<?= e($r->getStatus()) ?>"><span class="badge <?= ReclamationModel::STATUS_BADGES[$r->getStatus()] ?? 'b-gray' ?>"><?= e($r->getStatusLabel()) ?></span></td>
            <td data-v="<?= $r->getResponsesCount() ?>"><div class="cell-2"><b style="color:var(--ink)"><?= $r->getResponsesCount() ?></b><?php if ($r->getLastResponseAt()): ?><small>last <?= e($fmtDate($r->getLastResponseAt())) ?></small><?php endif; ?></div></td>
            <td data-v="<?= e($r->getCreatedAt()) ?>"><?= e($fmtDate($r->getCreatedAt())) ?></td>
            <td><div class="row-actions">
              <a class="act view" title="Responses of this reclamation" href="<?= e(url('admin_responses', ['reclamation' => $r->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-reply"/></svg></a>
              <button class="act edit" title="Edit" data-crud-edit="reclamation-modal" data-title="Edit reclamation #<?= $r->getId() ?>" data-row="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <form method="POST" action="<?= e(url('admin_reclamation_delete')) ?>" data-confirm="<?= e($msg) ?>" data-confirm-title="Delete this reclamation?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $r->getId() ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$reclamations): ?>
          <tr class="empty-row"><td colspan="7"><?= $filtered ? 'No reclamation matches your search.' : 'No reclamation yet. Citizens send them from the website.' ?></td></tr>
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
<div class="modal" id="reclamation-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Record a reclamation" data-title-edit="Edit reclamation #<?= (int) ($old['id'] ?? 0) ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(720px,100%)">
    <div class="modal-head"><h3 data-modal-title>Record a reclamation</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_reclamation_save')) ?>" enctype="multipart/form-data" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editing ? (int) $old['id'] : '' ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) PHOTO_MAX_BYTES ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('user_id') ?>" style="grid-column:1/-1" data-create-only><label>Citizen <span class="req">*</span> <small class="muted">(reclamation received by phone or at the desk)</small></label><select name="user_id" class="select" <?= $editing ? '' : 'required' ?>><option value="">Choose…</option><?php foreach ($clientOptions as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (string) ($old['user_id'] ?? '') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?> · <?= e($c['email']) ?></option><?php endforeach; ?></select><span class="err">Choose the citizen</span><?= $fm('user_id') ?></div>
          <div class="field<?= $fe('type') ?>"><label>Type <span class="req">*</span></label><select name="type" class="select" required><option value="">Choose…</option><?php foreach (ReclamationModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['type'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><span class="err">Choose a type</span><?= $fm('type') ?></div>
          <div class="field<?= $fe('status') ?>"><label>Status <span class="req">*</span></label><select name="status" class="select" required data-default="SENT"><?php foreach (ReclamationModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['status'] ?? 'SENT') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><span class="err">Choose a status</span><small class="muted">Done needs at least one response · Sent is impossible once answered.</small><?= $fm('status') ?></div>
          <div class="field<?= $fe('location') ?>" style="grid-column:1/-1"><label>Location <span class="req">*</span></label><input name="location" class="input" required data-min="5" data-max="200" maxlength="200" placeholder="Street, neighbourhood, city" value="<?= $o('location') ?>"><span class="err">5 to 200 characters</span><?= $fm('location') ?></div>
          <div class="field<?= $fe('project_id') ?>" style="grid-column:1/-1"><label>Concerned project</label><select name="project_id" class="select"><option value="">None</option><?php foreach ($projectOptions as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (string) ($old['project_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?> · <?= e($p['governorate']) ?></option><?php endforeach; ?></select><span class="err">Choose a project from the list</span><?= $fm('project_id') ?></div>
          <div class="field<?= $fe('description') ?>" style="grid-column:1/-1"><label>Description <span class="req">*</span></label><textarea name="description" class="textarea" rows="4" required data-min="<?= ReclamationController::DESC_MIN ?>" data-max="<?= ReclamationController::DESC_MAX ?>" maxlength="<?= ReclamationController::DESC_MAX ?>"><?= $o('description') ?></textarea><span class="err"><?= ReclamationController::DESC_MIN ?> to <?= ReclamationController::DESC_MAX ?> characters</span><?= $fm('description') ?></div>
          <div class="field<?= $fe('photo') ?>" style="grid-column:1/-1"><label>Photo <small class="muted">(JPG, PNG or WEBP · 2 MB max)</small></label><input name="photo" type="file" class="input" accept="image/jpeg,image/png,image/webp" data-max-mb="2"><span class="err">JPG, PNG or WEBP of 2 MB maximum</span><small class="muted" data-edit-only hidden>Leave empty to keep the current photo.</small><?= $fm('photo') ?></div>
          <div class="field" style="grid-column:1/-1" data-edit-only hidden><label class="check"><input type="checkbox" name="remove_photo" value="1">Remove the current photo</label></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>

<!-- map of the SOS alerts: Leaflet 1.9.4 (before js/sos-staff.js, loaded by scripts.php) -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/safe.js?v=<?= filemtime(__DIR__ . '/../js/safe.js') ?>"></script>
</body>
</html>
