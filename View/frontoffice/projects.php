<?php
/**
 * View/frontoffice/projects.php — Win Projects: public list of the projects (everyone can read it),
 * with live search, filters and sort (form[data-live] in common.js). Data: ProjectController::getProjects().
 * Expects: $projects (ProjectModel[]), $filters, $governorates
 */
$page = 'projects'; $title = 'Win Projects';
$statusBadge = ['PLANNED' => 'b-info', 'ACTIVE' => 'b-warn', 'DONE' => 'b-ok'];
$filtered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['gov'] !== '';
$fmtDate = fn(?string $d) => $d ? date('M Y', strtotime($d)) : '…';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-projects">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Projects</span></div>
        <h1>Where is this project at?</h1>
        <p>Every public project with its budget, its milestones and its progress, updated by the municipality.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-projects"/></svg></span>
    </div>
  </div>
</section>

<section class="container" style="padding-bottom:60px">
  <!-- live search / filters / sort: the cards below refresh without reloading the page -->
  <form class="toolbar live-toolbar" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live data-live-target="#project-results">
    <input type="hidden" name="action" value="projects">
    <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Search a project, a place…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
    <div class="flex wrap" style="gap:8px">
      <select class="select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (ProjectModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="gov" aria-label="Filter by governorate"><option value="">All governorates</option><?php foreach ($governorates as $g): ?><option value="<?= e($g) ?>" <?= $filters['gov'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (ProjectController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
      <button class="btn btn-navy btn-sm" type="submit">Search</button>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('projects')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
    </div>
    <span class="muted live-count" data-live-count aria-live="polite"><?= count($projects) ?> project<?= count($projects) === 1 ? '' : 's' ?></span>
  </form>

  <div id="project-results" data-live-results>
    <?php if (!$projects): ?>
      <div class="empty m-projects"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-projects"/></svg></div><h3><?= $filtered ? 'No project matches your search' : 'No public project yet' ?></h3><p><?= $filtered ? 'Try another word, status or governorate.' : 'Projects, their milestones and their progress will be listed here.' ?></p></div>
    <?php else: ?>
    <div class="grid-3">
      <?php foreach ($projects as $p): ?>
      <a href="<?= e(url('project', ['id' => $p->getId()])) ?>" class="card project lift">
        <div class="post-img"><img src="<?= e(projectImage($p->getImageUrl())) ?>" alt="" loading="lazy"><span class="badge <?= $statusBadge[$p->getStatus()] ?? 'b-gray' ?>"><?= e($p->getStatusLabel()) ?></span></div>
        <div class="project-body">
          <span class="muted" style="font-size:12.5px;font-weight:600"><?= e($p->getGovernorate()) ?><?= $p->isLate() ? ' · <span style="color:var(--red)">late</span>' : '' ?></span>
          <h3><bdi data-mt><?= e($p->getTitle()) ?></bdi></h3>
          <div class="pb-row"><span>Progress · <?= $p->getMilestonesDone() ?>/<?= $p->getMilestonesTotal() ?> milestones</span><b><?= $p->getProgress() ?>%</b></div>
          <div class="progress"><i data-v="<?= $p->getProgress() ?>"></i></div>
          <div class="pb-row" style="margin-top:10px"><span><?= e(number_format($p->getBudget(), 0, '.', ' ')) ?> TND</span><span><?= e($fmtDate($p->getStartDate())) ?> → <?= e($fmtDate($p->getPlannedEnd())) ?></span></div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
