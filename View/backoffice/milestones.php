<?php
/**
 * View/backoffice/milestones.php — Win Projects, entity 2: milestones joined with their project (ADMIN).
 * Create / Read / Update / Delete + done toggle, live search + filters + sort, PDF export.
 * Expects: $user, $milestones (MilestoneModel[]), $projectOptions (id, title, governorate, start_date, planned_end),
 *          $filters, $errors, $old, $csrfToken
 */
$page = 'milestones'; $title = 'Milestones';
$errors = $errors ?? []; $old = $old ?? [];
$filtered = $filters['q'] !== '' || $filters['project'] !== '' || $filters['state'] !== '';
$pdfParams = array_filter($filters, fn($v) => $v !== '');
$reopen = $errors && !isset($old['delete']);
$editing = (int) ($old['id'] ?? 0) > 0;
$o = fn(string $f, string $default = '') => e($old[$f] ?? $default);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '—';
$hasProjects = (bool) $projectOptions;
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
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Projects</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('admin_projects')) ?>">Projects</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Milestones</span></div>
      <h1><span class="m-dot"></span>Milestones</h1>
      <p>Entity 2 of Win Projects · each milestone belongs to one project (project_id). Every change recalculates the project progress; agents mark milestones as done from their agent space.</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_milestones_pdf', $pdfParams)) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <button class="btn btn-primary" data-crud-add="milestone-modal" data-title="Add a milestone"<?= $hasProjects ? '' : ' disabled title="Create a project first"' ?>><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Add a milestone</button>
    </div>
  </div>
  <?php if (!$hasProjects): ?>
    <div class="alert alert-error" role="status"><svg class="ico"><use href="img/icons.svg#i-flag"/></svg><span>A milestone belongs to a project: <a href="<?= e(url('admin_projects')) ?>" style="font-weight:700;text-decoration:underline">create a project first</a>.</span></div>
  <?php endif; ?>

  <div class="panel" data-table>
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_milestones">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Milestone or project title…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="project" aria-label="Filter by project"><option value="">All projects</option><?php foreach ($projectOptions as $po): ?><option value="<?= (int) $po['id'] ?>" <?= $filters['project'] === (string) $po['id'] ? 'selected' : '' ?>><?= e($po['title']) ?></option><?php endforeach; ?></select>
      <select class="select" name="state" aria-label="Filter by state"><option value="">All states</option><?php foreach (MilestoneController::STATES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['state'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="due"><?php foreach (MilestoneController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_milestones')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'due') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($milestones) ?> milestone<?= count($milestones) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Milestone</th><th>Project</th><th>Due date</th><th>State</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($milestones as $m):
          [$badge, $state] = $m->isDone() ? ['b-ok', 'Done'] : ($m->isLate() ? ['b-bad', 'Late'] : ['b-warn', 'To do']);
          $row = ['id' => $m->getId(), 'title' => $m->getTitle(), 'project_id' => $m->getProjectId(), 'due_date' => $m->getDueDate(), 'is_done' => $m->isDone()];
        ?>
          <tr>
            <td data-v="<?= e(mb_strtolower($m->getTitle())) ?>"><div class="who-txt"><b><?= e($m->getTitle()) ?></b><small>#<?= $m->getId() ?></small></div></td>
            <td data-v="<?= e(mb_strtolower($m->getProjectTitle())) ?>"><div class="cell-2"><a href="<?= e(url('admin_milestones', ['project' => $m->getProjectId()])) ?>" style="font-weight:600;color:var(--ink)"><?= e($m->getProjectTitle()) ?></a><small><?= e($m->getProjectGovernorate()) ?></small></div></td>
            <td data-v="<?= e($m->getDueDate()) ?>"><?= e($fmtDate($m->getDueDate())) ?></td>
            <td data-v="<?= $m->isDone() ? 2 : ($m->isLate() ? 0 : 1) ?>"><span class="badge <?= $badge ?>"><?= $state ?></span></td>
            <td><div class="row-actions">
              <form method="POST" action="<?= e(url('admin_milestone_toggle')) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $m->getId() ?>">
                <input type="hidden" name="done" value="<?= $m->isDone() ? 0 : 1 ?>">
                <button class="act <?= $m->isDone() ? 'ban' : 'unban' ?>" type="submit" title="<?= $m->isDone() ? 'Set back to "to do"' : 'Mark as done' ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-<?= $m->isDone() ? 'close' : 'check' ?>"/></svg></button>
              </form>
              <button class="act edit" title="Edit" data-crud-edit="milestone-modal" data-title="Edit milestone #<?= $m->getId() ?>" data-row="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <form method="POST" action="<?= e(url('admin_milestone_delete')) ?>" data-confirm="The milestone &quot;<?= e($m->getTitle()) ?>&quot; will be permanently deleted and the progress of its project recalculated." data-confirm-title="Delete this milestone?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $m->getId() ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$milestones): ?>
          <tr class="empty-row"><td colspan="5"><?= $filtered ? 'No milestone matches your search.' : 'No milestone yet.' ?></td></tr>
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

<!-- Create / Update form -->
<div class="modal" id="milestone-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Add a milestone" data-title-edit="Edit milestone #<?= (int) ($old['id'] ?? 0) ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(600px,100%)">
    <div class="modal-head"><h3 data-modal-title>Add a milestone</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_milestone_save')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editing ? (int) $old['id'] : '' ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('title') ?>" style="grid-column:1/-1"><label>Title <span class="req">*</span></label><input name="title" class="input" required data-min="5" data-max="150" maxlength="150" placeholder="e.g. Foundations poured" value="<?= $o('title') ?>"><span class="err">5 to 150 characters</span><?= $fm('title') ?></div>
          <div class="field<?= $fe('project_id') ?>" style="grid-column:1/-1"><label>Project <span class="req">*</span></label><select name="project_id" class="select" required><option value="">Choose…</option><?php foreach ($projectOptions as $po): ?><option value="<?= (int) $po['id'] ?>" <?= (string) ($old['project_id'] ?? '') === (string) $po['id'] ? 'selected' : '' ?>><?= e($po['title']) ?> · <?= e($po['governorate']) ?><?= $po['start_date'] || $po['planned_end'] ? ' (' . e($fmtDate($po['start_date'])) . ' → ' . e($fmtDate($po['planned_end'])) . ')' : '' ?></option><?php endforeach; ?></select><span class="err">Choose a project</span><?= $fm('project_id') ?></div>
          <div class="field<?= $fe('due_date') ?>"><label>Due date <span class="req">*</span></label><input name="due_date" type="date" class="input" required value="<?= $o('due_date') ?>"><span class="err">Choose a date</span><small class="muted">Between the project start and planned end.</small><?= $fm('due_date') ?></div>
          <div class="field" style="align-self:center"><label class="check"><input type="checkbox" name="is_done" value="1" <?= !empty($old['is_done']) ? 'checked' : '' ?>>Milestone done</label></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
