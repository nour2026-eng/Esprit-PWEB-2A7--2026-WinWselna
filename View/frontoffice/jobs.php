<?php
/**
 * View/frontoffice/jobs.php — Win Jobs: job offers created by public projects (read from the database).
 * Expects: $offers (JobOfferModel[]), $filters (array from JobOfferController::readFrontFilters: q, contract, gov, sort),
 *          $governorates (array)
 */
$page = 'jobs'; $title = 'Win Jobs';
$filtered = $filters['q'] !== '' || $filters['contract'] !== '' || $filters['gov'] !== '';
$fmtDate = fn($d) => $d ? date('d M Y', strtotime((string) $d)) : '—';
$contractBadge = ['CDD' => 'b-ok', 'CDI' => 'b-info'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-jobs">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Jobs</span></div>
        <h1>Is there work near me?</h1>
        <p>Every public project publishes the jobs it creates. Apply with your CV and follow your application until the answer.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-jobs"/></svg></span>
    </div>
  </div>
</section>

<section class="container" style="padding-bottom:60px">
  <?php require __DIR__ . '/includes/flash.php'; ?>
  <!-- server-side search / filters / sort (GET); jobs.js submits when a select changes -->
  <form class="toolbar" method="GET" action="<?= e(BASE_URL) ?>index.php" data-jobs-filter>
    <input type="hidden" name="action" value="jobs">
    <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Job title, project…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
    <div class="chips">
      <select class="select" name="contract" aria-label="Filter by contract" style="width:auto"><option value="">All contracts</option><?php foreach (JobOfferModel::CONTRACTS as $c): ?><option value="<?= $c ?>" <?= $filters['contract'] === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select>
      <select class="select" name="gov" aria-label="Filter by governorate" style="width:auto"><option value="">All governorates</option><?php foreach ($governorates as $g): ?><option value="<?= e($g) ?>" <?= $filters['gov'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" style="width:auto"><?php foreach (JobOfferController::FRONT_SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Search</button>
      <?php if ($filtered || $filters['sort'] !== 'newest'): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('jobs')) ?>">Reset</a><?php endif; ?>
    </div>
  </form>

  <?php if (!$offers): ?>
    <div class="empty m-jobs"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-jobs"/></svg></div>
      <?php if ($filtered): ?>
        <h3>No job offer matches your search</h3><p>Try another word, contract or governorate.</p><a class="btn btn-primary btn-sm" href="<?= e(url('jobs')) ?>">See every offer</a>
      <?php else: ?>
        <h3>No job offer yet</h3><p>Job offers created by public projects will be listed here.</p><?php if (!AuthController::isAuthenticated()): ?><a class="btn btn-primary btn-sm" href="<?= e(url('login')) ?>">Log in to continue</a><?php endif; ?>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <p class="muted" style="margin:-8px 0 16px;font-size:13.5px"><?= count($offers) ?> offer<?= count($offers) === 1 ? '' : 's' ?></p>
    <div class="grid-3">
      <?php foreach ($offers as $o): $days = $o->getDaysLeft(); ?>
        <a class="card job lift" href="<?= e(url('job', ['id' => $o->getId()])) ?>">
          <div class="job-top">
            <span class="job-logo"><svg class="ico"><use href="img/icons.svg#i-jobs"/></svg></span>
            <div class="grow"><h3><bdi data-mt><?= e($o->getTitle()) ?></bdi></h3><small class="muted"><bdi data-mt><?= e($o->getProjectTitle()) ?></bdi></small></div>
          </div>
          <div class="tags">
            <span class="badge <?= $contractBadge[$o->getContractType()] ?? 'b-gray' ?>"><?= e($o->getContractType()) ?></span>
            <span class="badge b-gray"><?= $o->getPositions() ?> position<?= $o->getPositions() > 1 ? 's' : '' ?></span>
            <?php if (!$o->isOpen()): ?><span class="badge b-bad">Closed</span><?php else: ?><span class="badge b-warn"><?= $days === 0 ? 'Last day' : $days . ' day' . ($days > 1 ? 's' : '') . ' left' ?></span><?php endif; ?>
          </div>
          <div class="meta">
            <span><svg class="ico"><use href="img/icons.svg#i-pin"/></svg><?= e($o->getProjectGovernorate()) ?></span>
            <span><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg>Deadline <?= e($fmtDate($o->getDeadline())) ?></span>
            <?php if ($o->getSalary() !== null): ?><span><svg class="ico"><use href="img/icons.svg#i-money"/></svg><?= e(number_format($o->getSalary(), 0, '.', ' ')) ?> TND / month</span><?php endif; ?>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/jobs.js?v=<?= filemtime(__DIR__ . '/../js/jobs.js') ?>"></script>
</body>
</html>
