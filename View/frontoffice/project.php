<?php
/**
 * View/frontoffice/project.php — public page of ONE project: key figures, description,
 * milestones timeline (joined data), open job offers of the project and its PDF sheet.
 * Expects: $project (?ProjectModel), $milestones (MilestoneModel[]), $jobs (array)
 */
$page = 'projects'; $title = $project ? $project->getTitle() : 'Project not found';
$statusBadge = ['PLANNED' => 'b-info', 'ACTIVE' => 'b-warn', 'DONE' => 'b-ok'];
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : 'not set';
$nextDone = false;                      // the first milestone still to do is the "current" one
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="container" style="padding:34px 0 60px">
  <div class="crumbs" style="color:var(--muted);margin-bottom:14px"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('projects')) ?>">Win Projects</a><?php if ($project): ?><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span><bdi data-mt><?= e($project->getTitle()) ?></bdi></span><?php endif; ?></div>

  <?php if (!$project): ?>
    <div class="empty m-projects"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-projects"/></svg></div><h3>Project not found</h3><p>This project does not exist or has been removed.</p><a class="btn btn-module btn-sm m-projects" href="<?= e(url('projects')) ?>">Back to the projects</a></div>
  <?php else: ?>

  <div class="card project-hero m-projects">
    <div class="ph-img"><img src="<?= e(projectImage($project->getImageUrl())) ?>" alt=""></div>
    <div class="ph-info">
      <div class="flex wrap" style="gap:8px"><span class="badge <?= $statusBadge[$project->getStatus()] ?? 'b-gray' ?>"><?= e($project->getStatusLabel()) ?></span><?php if ($project->isLate()): ?><span class="badge b-bad">Late</span><?php endif; ?><span class="badge b-gray"><?= e($project->getGovernorate()) ?></span></div>
      <h1><bdi data-mt><?= e($project->getTitle()) ?></bdi></h1>
      <div class="pb-row"><span>Progress · <?= $project->getMilestonesDone() ?> of <?= $project->getMilestonesTotal() ?> milestones done</span><b><?= $project->getProgress() ?>%</b></div>
      <div class="progress" style="height:10px"><i data-v="<?= $project->getProgress() ?>"></i></div>
      <div class="ph-facts">
        <div><span>Budget</span><b><?= e(number_format($project->getBudget(), 0, '.', ' ')) ?> TND</b></div>
        <div><span>Start</span><b><?= e($fmtDate($project->getStartDate())) ?></b></div>
        <div><span>Planned end</span><b><?= e($fmtDate($project->getPlannedEnd())) ?></b></div>
      </div>
      <a class="btn btn-navy btn-sm" href="<?= e(url('project_pdf', ['id' => $project->getId()])) ?>" style="align-self:flex-start"><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Download the project sheet (PDF)</a>
    </div>
  </div>

  <div class="with-aside" style="margin-top:22px">
    <div class="card card-pad">
      <?php if ($project->getDescription() !== ''): ?>
        <h3 style="font-size:19px">About this project</h3>
        <p style="margin-top:0" data-mt dir="auto"><?= nl2br(e($project->getDescription())) ?></p>
        <div class="divider"></div>
      <?php endif; ?>
      <h3 style="font-size:19px">Milestones</h3>
      <?php if (!$milestones): ?>
        <p class="muted" style="margin:0">No milestone planned yet for this project.</p>
      <?php else: ?>
      <ul class="timeline">
        <?php foreach ($milestones as $m):
          if ($m->isDone()) { $cls = 'done'; $tag = ['b-ok', 'Done']; }
          elseif ($m->isLate()) { $cls = 'late'; $tag = ['b-bad', 'Late']; }
          elseif (!$nextDone) { $cls = 'current'; $tag = ['b-warn', 'Next step']; $nextDone = true; }
          else { $cls = ''; $tag = ['b-gray', 'Planned']; } ?>
          <li class="<?= $cls ?>"><b><bdi data-mt><?= e($m->getTitle()) ?></bdi></b><small><?= e($fmtDate($m->getDueDate())) ?> · <span class="badge <?= $tag[0] ?>" style="font-size:10.5px;padding:2px 8px"><?= $tag[1] ?></span></small></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
    <aside class="aside-sticky">
      <div class="card card-pad m-jobs">
        <h3 style="font-size:17px;margin-top:0">Jobs on this project</h3>
        <?php if (!$jobs): ?>
          <p class="muted" style="margin:0;font-size:14px">No open job offer on this project right now.</p>
        <?php else: foreach ($jobs as $j): ?>
          <a class="list-row m-jobs" href="<?= e(url('jobs')) ?>"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-jobs"/></svg></span><div class="grow"><h4><bdi data-mt><?= e($j['title']) ?></bdi></h4><small><?= e($j['contract_type']) ?> · <?= (int) $j['positions'] ?> position<?= $j['positions'] > 1 ? 's' : '' ?> · until <?= e(date('d M Y', strtotime($j['deadline']))) ?></small></div></a>
        <?php endforeach; endif; ?>
      </div>
    </aside>
  </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
