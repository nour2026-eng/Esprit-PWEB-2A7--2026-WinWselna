<?php
/**
 * View/backoffice/projects.php — Win Projects, entity 1: projects (ADMIN). Create / Read / Update / Delete,
 * live search + filters + sort, PDF export. Data from ProjectController (index.php?action=admin_projects).
 * Expects: $user, $projects (ProjectModel[]), $linked (id => counts of linked rows), $filters, $errors, $old,
 *          $csrfToken, $governorates
 */
$page = 'projects'; $title = 'Projects';
$errors = $errors ?? []; $old = $old ?? [];
$statusBadge = ['PLANNED' => 'b-info', 'ACTIVE' => 'b-warn', 'DONE' => 'b-ok'];
$filtered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['gov'] !== '';
$pdfParams = array_filter($filters, fn($v) => $v !== '');
$reopen = $errors && !isset($old['delete']);                 // a failed create/update re-opens the form with its values
$editing = (int) ($old['id'] ?? 0) > 0;
$o = fn(string $f, string $default = '') => e($old[$f] ?? $default);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '—';
$money = fn(float $n) => number_format($n, 0, '.', ' ');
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
<main class="content m-projects">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Projects</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Projects</span></div>
      <h1><span class="m-dot"></span>Projects</h1>
      <p>Entity 1 of Win Projects · the hub linked to milestones, job offers, articles, reclamations, transport lines and events. Progress is computed from the milestones.</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_projects_pdf', $pdfParams)) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <button class="btn btn-primary" data-crud-add="project-modal" data-title="Add a project"><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Add a project</button>
    </div>
  </div>

  <div class="panel" data-table data-ai-url="<?= e(url('project_predict')) ?>" data-ai-csrf="<?= e($csrfToken) ?>">
    <!-- live search / filters / sort (common.js): no Apply button, no page reload -->
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_projects">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Title, description or governorate…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (ProjectModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="gov" aria-label="Filter by governorate"><option value="">All governorates</option><?php foreach ($governorates as $g): ?><option value="<?= e($g) ?>" <?= $filters['gov'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (ProjectController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_projects')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($projects) ?> project<?= count($projects) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Project</th><th>Budget (TND)</th><th>Progress</th><th>Status</th><th>Dates</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($projects as $p): $l = $linked[$p->getId()] ?? [];
          $lost = array_filter(['milestones' => $l['milestones'] ?? 0, 'job offers' => $l['job offers'] ?? 0]);
          $unlinked = array_filter(['articles' => $l['articles'] ?? 0, 'reclamations' => $l['reclamations'] ?? 0, 'transport lines' => $l['transport lines'] ?? 0, 'events' => $l['events'] ?? 0]);
          $msg = 'The project "' . $p->getTitle() . '" will be permanently deleted'
               . ($lost ? ', with its ' . implode(' and ', array_map(fn($k, $v) => "$v $k", array_keys($lost), $lost)) : '') . '.'
               . ($unlinked ? ' ' . implode(', ', array_map(fn($k, $v) => "$v $k", array_keys($unlinked), $unlinked)) . ' will stay but lose their link.' : '')
               . ' This cannot be undone.';
          $row = ['id' => $p->getId(), 'title' => $p->getTitle(), 'description' => $p->getDescription(), 'governorate' => $p->getGovernorate(),
                  'budget' => number_format($p->getBudget(), 2, '.', ''), 'progress' => $p->getProgress(), 'status' => $p->getStatus(),
                  'start_date' => $p->getStartDate() ?? '', 'planned_end' => $p->getPlannedEnd() ?? ''];
        ?>
          <tr>
            <td data-v="<?= e(mb_strtolower($p->getTitle())) ?>"><div class="who"><span class="thumb"><img src="<?= e(projectImage($p->getImageUrl())) ?>" alt=""></span><div class="who-txt"><b><?= e($p->getTitle()) ?></b><small><?= e($p->getGovernorate()) ?> · #<?= $p->getId() ?></small></div></div></td>
            <td data-v="<?= $p->getBudget() ?>"><?= e($money($p->getBudget())) ?></td>
            <td data-v="<?= $p->getProgress() ?>"><div class="cell-2" style="min-width:84px"><div class="mini-progress" style="min-width:84px"><div class="progress"><i data-v="<?= $p->getProgress() ?>"></i></div><b><?= $p->getProgress() ?>%</b></div><small><?= $p->getMilestonesDone() ?> / <?= $p->getMilestonesTotal() ?> milestones</small></div></td>
            <td data-v="<?= e($p->getStatus()) ?>"><div class="cell-2"><span class="badge <?= $statusBadge[$p->getStatus()] ?? 'b-gray' ?>"><?= e($p->getStatusLabel()) ?></span><?php if ($p->isLate()): ?><small style="color:var(--red);font-weight:600">Late</small><?php endif; ?><button type="button" class="ai-btn" data-ai-risk="<?= $p->getId() ?>" title="Calculate this project's risk of delay with our AI model"><svg class="ico"><use href="img/icons.svg#i-chart"/></svg>AI risk</button></div></td>
            <td data-v="<?= e($p->getPlannedEnd() ?? '9999') ?>"><div class="cell-2"><span><?= e($fmtDate($p->getStartDate())) ?></span><small>→ <?= e($fmtDate($p->getPlannedEnd())) ?></small></div></td>
            <td><div class="row-actions">
              <a class="act view" title="Milestones of this project" href="<?= e(url('admin_milestones', ['project' => $p->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-flag"/></svg></a>
              <a class="act view" title="Public page" href="<?= e(url('project', ['id' => $p->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-eye"/></svg></a>
              <button class="act edit" title="Edit" data-crud-edit="project-modal" data-title="Edit project #<?= $p->getId() ?>" data-row="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <form method="POST" action="<?= e(url('admin_project_delete')) ?>" data-confirm="<?= e($msg) ?>" data-confirm-title="Delete this project?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $p->getId() ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$projects): ?>
          <tr class="empty-row"><td colspan="6"><?= $filtered ? 'No project matches your search.' : 'No project yet. Click "Add a project" to create the first one.' ?></td></tr>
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
<div class="modal" id="project-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Add a project" data-title-edit="Edit project #<?= (int) ($old['id'] ?? 0) ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(720px,100%)">
    <div class="modal-head"><h3 data-modal-title>Add a project</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_project_save')) ?>" enctype="multipart/form-data" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editing ? (int) $old['id'] : '' ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) PHOTO_MAX_BYTES ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('title') ?>" style="grid-column:1/-1"><label>Title <span class="req">*</span></label><input name="title" class="input" required data-min="5" data-max="150" maxlength="150" value="<?= $o('title') ?>"><span class="err">5 to 150 characters</span><?= $fm('title') ?></div>
          <div class="field<?= $fe('governorate') ?>"><label>Governorate <span class="req">*</span></label><select name="governorate" class="select" required><option value="">Choose…</option><?php foreach ($governorates as $g): ?><option value="<?= e($g) ?>" <?= ($old['governorate'] ?? '') === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select><span class="err">Choose a governorate</span><?= $fm('governorate') ?></div>
          <div class="field<?= $fe('budget') ?>"><label>Budget (TND) <span class="req">*</span></label><input name="budget" type="number" class="input" required min="1000" max="999999999999" step="0.01" placeholder="e.g. 2500000" value="<?= $o('budget') ?>"><span class="err">Between 1 000 and 999 999 999 999</span><?= $fm('budget') ?></div>
          <div class="field<?= $fe('status') ?>"><label>Status <span class="req">*</span></label><select name="status" class="select" required><option value="">Choose…</option><?php foreach (ProjectModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['status'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><span class="err">Choose a status</span><?= $fm('status') ?></div>
          <div class="field<?= $fe('progress') ?>"><label>Progress (%) <span class="req">*</span></label><input name="progress" type="number" class="input" required min="0" max="100" step="1" data-digits value="<?= $o('progress', '0') ?>" data-default="0"><span class="err">A whole number from 0 to 100</span><small class="muted">Computed automatically once the project has milestones.</small><?= $fm('progress') ?></div>
          <div class="field<?= $fe('start_date') ?>"><label>Start date</label><input name="start_date" type="date" class="input" value="<?= $o('start_date') ?>"><span class="err">Invalid date</span><?= $fm('start_date') ?></div>
          <div class="field<?= $fe('planned_end') ?>"><label>Planned end</label><input name="planned_end" type="date" class="input" data-after="start_date" value="<?= $o('planned_end') ?>"><span class="err">On or after the start date</span><?= $fm('planned_end') ?></div>
          <div class="field<?= $fe('description') ?>" style="grid-column:1/-1"><label>Description</label><textarea name="description" class="textarea" rows="3" data-max="3000" maxlength="3000"><?= $o('description') ?></textarea><span class="err">3000 characters maximum</span><?= $fm('description') ?></div>
          <div class="field<?= $fe('image') ?>" style="grid-column:1/-1"><label>Photo <small class="muted">(JPG, PNG or WEBP · 2 MB max · at least 300 × 150 px)</small></label><input name="image" type="file" class="input" accept="image/jpeg,image/png,image/webp" data-max-mb="2"><span class="err">JPG, PNG or WEBP of 2 MB maximum</span><small class="muted" data-edit-only hidden>Leave empty to keep the current photo.</small><?= $fm('image') ?></div>
          <div class="field" style="grid-column:1/-1" data-edit-only hidden><label class="check"><input type="checkbox" name="remove_image" value="1">Remove the current photo (the default picture will be shown)</label></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/ai-risk.js?v=<?= filemtime(__DIR__ . '/../js/ai-risk.js') ?>"></script>
</body>
</html>
