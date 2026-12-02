<?php
/**
 * View/backoffice/job-offers.php — Win Jobs, entity 1: job offers (ADMIN only): Create / Read / Update / Delete.
 * Expects: $user (UserModel, the logged-in admin), $offers (JobOfferModel[]), $counts (array),
 *          $filters (array from JobOfferController::readFilters: q, contract, project, state, sort),
 *          $projects (array id/title/governorate, read from Win Projects), $errors, $old, $csrfToken
 */
$page = 'job-offers'; $title = 'Job offers';
$errors = $errors ?? []; $old = $old ?? [];
$filtered = $filters['q'] !== '' || $filters['contract'] !== '' || $filters['project'] !== '' || $filters['state'] !== '';
$reopen = $errors && !isset($old['delete']);           // a failed create/update re-opens the form with its values
$editing = (int) ($old['id'] ?? 0) > 0;
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$contractBadge = ['CDD' => 'b-ok', 'CDI' => 'b-info'];
$fmtDate = fn($d) => $d ? date('d M Y', strtotime((string) $d)) : '—';
$noProject = !$projects;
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
<main class="content m-jobs">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Jobs</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Job offers</span></div>
      <h1><span class="m-dot"></span>Job offers</h1>
      <p>Entity 1 of Win Jobs · each offer is created by a public project (project_id). An offer is open until its deadline, while positions are left.</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_job_offers_pdf', array_filter($filters, fn($v) => $v !== ''))) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <button class="btn btn-primary" data-offer-add<?= $noProject ? ' disabled title="Create a project in Win Projects first"' : '' ?>><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Add job offer</button>
    </div>
  </div>

  <?php if ($noProject): ?>
    <div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span>Create a project in Win Projects first: every job offer belongs to a project.</span></div>
  <?php endif; ?>

  <div class="sum-chips">
    <div class="sum-chip" style="--c:var(--c-jobs)"><i></i><b><?= $counts['total'] ?></b>offers</div>
    <div class="sum-chip" style="--c:var(--teal)"><i></i><b><?= $counts['open'] ?></b>open</div>
    <div class="sum-chip" style="--c:#6B7A8F"><i></i><b><?= $counts['closed'] ?></b>closed</div>
    <div class="sum-chip" style="--c:var(--navy)"><i></i><b><?= $counts['positions'] ?></b>positions</div>
    <div class="sum-chip" style="--c:var(--c-news)"><i></i><b><?= $counts['applications'] ?></b>applications</div>
  </div>

  <div class="panel" data-table>
    <!-- server-side search & filter (GET), refreshed live by common.js (form[data-live]) -->
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_job_offers">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Title or project…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="contract" aria-label="Filter by contract"><option value="">All contracts</option><?php foreach (JobOfferModel::CONTRACTS as $c): ?><option value="<?= $c ?>" <?= $filters['contract'] === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select>
      <select class="select" name="project" aria-label="Filter by project"><option value="">All projects</option><?php foreach ($projects as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $filters['project'] === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select>
      <select class="select" name="state" aria-label="Filter by state"><option value="">Open or closed</option><option value="open" <?= $filters['state'] === 'open' ? 'selected' : '' ?>>Open</option><option value="closed" <?= $filters['state'] === 'closed' ? 'selected' : '' ?>>Closed</option></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (JobOfferController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_job_offers')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($offers) ?> result<?= count($offers) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>ID</th><th>Title</th><th>Project</th><th>Contract</th><th>Positions</th><th>Salary</th><th>Deadline</th><th>Applications</th><th>State</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($offers as $o): $open = $o->isOpen(); $n = $o->getApplicationsCount(); ?>
          <tr>
            <td data-v="<?= $o->getId() ?>">#<?= $o->getId() ?></td>
            <td data-v="<?= e(mb_strtolower($o->getTitle())) ?>"><b><?= e($o->getTitle()) ?></b></td>
            <td data-v="<?= e(mb_strtolower($o->getProjectTitle())) ?>"><div class="cell-2"><span><?= e($o->getProjectTitle()) ?></span><small><?= e($o->getProjectGovernorate()) ?></small></div></td>
            <td data-v="<?= e($o->getContractType()) ?>"><span class="badge <?= $contractBadge[$o->getContractType()] ?? 'b-gray' ?>"><?= e($o->getContractType()) ?></span></td>
            <td data-v="<?= $o->getPositions() ?>"><div class="cell-2"><span><?= $o->getPositions() ?></span><small><?= $o->getAcceptedCount() ?> filled</small></div></td>
            <td data-v="<?= e((string) ($o->getSalary() ?? 0)) ?>"><?= $o->getSalary() !== null ? e(number_format($o->getSalary(), 0, '.', ' ')) . ' TND' : '—' ?></td>
            <td data-v="<?= e($o->getDeadline()) ?>"><?= e($fmtDate($o->getDeadline())) ?></td>
            <td data-v="<?= $n ?>"><a href="<?= e(url('admin_applications', ['offer_id' => $o->getId()])) ?>" style="color:var(--teal-d);font-weight:600"><?= $n ?> application<?= $n === 1 ? '' : 's' ?></a></td>
            <td data-v="<?= $open ? 0 : 1 ?>"><?= $open ? '<span class="badge b-ok">Open</span>' : '<span class="badge b-gray">Closed</span>' ?></td>
            <td class="no-dl"><div class="row-actions">
              <button class="act edit" type="button" title="Edit" data-offer="<?= e(json_encode(['id' => $o->getId(), 'title' => $o->getTitle(), 'project_id' => $o->getProjectId(), 'contract_type' => $o->getContractType(), 'positions' => $o->getPositions(), 'salary' => $o->getSalary(), 'deadline' => $o->getDeadline(), 'description' => $o->getDescription(), 'accepted' => $o->getAcceptedCount()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <form method="POST" action="<?= e(url('admin_job_offer_delete')) ?>" data-confirm="The offer and its <?= $n ?> application<?= $n === 1 ? '' : 's' ?> will be permanently deleted." data-confirm-title="Delete this job offer?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $o->getId() ?>">
                <input type="hidden" name="delete" value="1">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$offers): ?>
          <tr class="empty-row"><td colspan="10"><?= $filtered ? 'No job offer matches your search.' : 'No job offers in the database yet.' ?></td></tr>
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
<div class="modal" id="offer-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(640px,100%)">
    <div class="modal-head"><h3 id="offer-modal-title"><?= $editing ? 'Edit job offer #' . (int) $old['id'] : 'Add job offer' ?></h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_job_offer_save')) ?>" data-validate data-server novalidate id="offer-form">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= (int) ($old['id'] ?? 0) ?: '' ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <?php if ($noProject): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span>Create a project in Win Projects first.</span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('title') ?>" style="grid-column:1/-1"><label>Title <span class="req">*</span></label><input name="title" type="text" class="input" required data-min="3" data-max="150" maxlength="150" value="<?= e($old['title'] ?? '') ?>"><span class="err">Title: 3 to 150 characters.</span><?= $fm('title') ?></div>
          <div class="field<?= $fe('project_id') ?>"><label>Project <span class="req">*</span></label><select name="project_id" class="select" required><option value="">Choose…</option><?php foreach ($projects as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (string) ($old['project_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?> · <?= e($p['governorate']) ?></option><?php endforeach; ?></select><span class="err">Choose an existing project.</span><?= $fm('project_id') ?></div>
          <div class="field<?= $fe('contract_type') ?>"><label>Contract <span class="req">*</span></label><select name="contract_type" class="select" required><option value="">Choose…</option><?php foreach (JobOfferModel::CONTRACTS as $c): ?><option value="<?= $c ?>" <?= ($old['contract_type'] ?? '') === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select><span class="err">Choose CDD or CDI.</span><?= $fm('contract_type') ?></div>
          <div class="field<?= $fe('positions') ?>"><label>Positions <span class="req">*</span></label><input name="positions" type="number" class="input" required min="1" max="500" step="1" data-digits value="<?= e($old['positions'] ?? '') ?>"><span class="err">Positions: a whole number between 1 and 500.</span><?= $fm('positions') ?></div>
          <div class="field<?= $fe('salary') ?>"><label>Monthly salary (TND) <span class="req">*</span></label><input name="salary" type="number" class="input" required min="460" max="99999.99" step="0.01" value="<?= e($old['salary'] ?? '') ?>"><span class="err">Salary: between 460 and 99 999 TND.</span><?= $fm('salary') ?></div>
          <div class="field<?= $fe('deadline') ?>" style="grid-column:1/-1"><label>Deadline <span class="req">*</span></label><input name="deadline" type="date" class="input" required data-future value="<?= e($old['deadline'] ?? '') ?>"><span class="err">The deadline must be today or later.</span><?= $fm('deadline') ?></div>
          <div class="field<?= $fe('description') ?>" style="grid-column:1/-1"><label>Description</label><textarea name="description" class="textarea" data-max="2000" maxlength="2000" data-counter><?= e($old['description'] ?? '') ?></textarea><span class="err">Description: 2000 characters maximum.</span><?= $fm('description') ?></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"<?= $noProject ? ' disabled' : '' ?>><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/jobs.js?v=<?= filemtime(__DIR__ . '/../js/jobs.js') ?>"></script>
</body>
</html>
