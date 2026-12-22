<?php
/**
 * View/frontoffice/job.php — Win Jobs: one job offer + the apply form (CV PDF + motivation) or the status of my application.
 * Expects: $offer (JobOfferModel), $myApplication (?ApplicationModel, the logged-in client's application to this offer),
 *          $errors (array), $old (array), $csrfToken
 */
$page = 'jobs'; $title = $offer->getTitle();
$errors = $errors ?? []; $old = $old ?? [];
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$fmtDate = fn($d) => $d ? date('d M Y', strtotime((string) $d)) : '—';
$role = AuthController::currentRole();
$open = $offer->isOpen();
$days = $offer->getDaysLeft();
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
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('jobs')) ?>">Win Jobs</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Offer #<?= $offer->getId() ?></span></div>
        <h1><bdi data-mt><?= e($offer->getTitle()) ?></bdi></h1>
        <p><bdi data-mt><?= e($offer->getProjectTitle()) ?></bdi> · <?= e($offer->getProjectGovernorate()) ?></p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-jobs"/></svg></span>
    </div>
  </div>
</section>

<section class="container" style="padding-bottom:60px">
  <?php require __DIR__ . '/includes/flash.php'; ?>
  <div class="with-aside">
    <div class="card card-pad">
      <div class="tags flex wrap" style="gap:6px;margin-bottom:14px">
        <span class="badge <?= $offer->getContractType() === 'CDI' ? 'b-info' : 'b-ok' ?>"><?= e($offer->getContractType()) ?></span>
        <?php if ($open): ?><span class="badge b-ok">Open</span><?php else: ?><span class="badge b-bad">Closed</span><?php endif; ?>
      </div>
      <h2 style="font-size:20px">About this job</h2>
      <?php if ($offer->getDescription() !== ''): ?>
        <div class="article-body" style="font-size:15px"><bdi data-mt><?= nl2br(e($offer->getDescription())) ?></bdi></div>
      <?php else: ?>
        <p class="muted">No description was given for this offer.</p>
      <?php endif; ?>
      <div class="divider"></div>
      <h3 style="font-size:16px">The project behind this job</h3>
      <div class="list-row m-projects"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-projects"/></svg></span><div class="grow"><h4><bdi data-mt><?= e($offer->getProjectTitle()) ?></bdi></h4><small><?= e($offer->getProjectGovernorate()) ?></small></div></div>
    </div>

    <aside class="aside-sticky">
      <div class="card card-pad">
        <h3 style="font-size:17px;margin-top:0">Key facts</h3>
        <div class="list-row"><div class="grow"><small>Contract</small><h4><?= e($offer->getContractType()) ?></h4></div></div>
        <div class="list-row"><div class="grow"><small>Monthly salary</small><h4><?= $offer->getSalary() !== null ? e(number_format($offer->getSalary(), 0, '.', ' ')) . ' TND' : '—' ?></h4></div></div>
        <div class="list-row"><div class="grow"><small>Positions left</small><h4><?= $offer->getPositionsLeft() ?> / <?= $offer->getPositions() ?></h4></div></div>
        <div class="list-row"><div class="grow"><small>Deadline</small><h4><?= e($fmtDate($offer->getDeadline())) ?><?= $days >= 0 ? ' · ' . ($days === 0 ? 'last day' : $days . ' day' . ($days > 1 ? 's' : '') . ' left') : '' ?></h4></div></div>
      </div>

      <div class="card card-pad" id="apply">
        <?php if (!AuthController::isAuthenticated()): ?>
          <h3 style="font-size:17px;margin-top:0">Apply</h3>
          <?php if ($open): ?>
            <p class="muted" style="font-size:14px">Log in with your citizen account to send your CV.</p>
            <a class="btn btn-primary" style="width:100%" href="<?= e(url('login')) ?>">Log in to apply</a>
          <?php else: ?>
            <p class="muted" style="font-size:14px;margin:0">Applications are closed for this offer.</p>
          <?php endif; ?>

        <?php elseif ($role !== 'CLIENT'): ?>
          <h3 style="font-size:17px;margin-top:0">Apply</h3>
          <p class="muted" style="font-size:14px;margin:0">Only citizen accounts can apply.</p>

        <?php elseif ($myApplication): ?>
          <h3 style="font-size:17px;margin-top:0">Your application</h3>
          <div class="list-row m-jobs"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-file"/></svg></span><div class="grow"><h4>Sent on <?= e($fmtDate($myApplication->getAppliedAt())) ?></h4><small><a href="<?= e(url('job_cv', ['id' => $myApplication->getId()])) ?>" target="_blank" rel="noopener" style="color:var(--teal-d);font-weight:600">View my CV</a></small></div><span class="badge <?= $myApplication->getStatusBadge() ?>"><?= e($myApplication->getStatusLabel()) ?></span></div>
          <a class="btn btn-ghost btn-sm" style="width:100%;margin-top:10px" href="<?= e(url('account')) ?>#t-activity"><?= $myApplication->isEditable() ? 'Edit or cancel it in My space' : 'See it in My space' ?></a>

        <?php elseif (!$open): ?>
          <h3 style="font-size:17px;margin-top:0">Apply</h3>
          <p class="muted" style="font-size:14px;margin:0">Applications are closed for this offer.</p>

        <?php else: ?>
          <h3 style="font-size:17px;margin-top:0">Apply to this offer</h3>
          <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
          <form method="POST" enctype="multipart/form-data" action="<?= e(url('job_apply', ['id' => $offer->getId()])) ?>" data-validate data-server novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="field<?= $fe('cv') ?>"><label>CV (PDF, 2 MB max) <span class="req">*</span></label>
              <div class="dropzone"><input type="file" name="cv" accept="application/pdf,.pdf" required data-pdf><svg class="ico"><use href="img/icons.svg#i-upload"/></svg><div><b>Choose your CV</b> or drop it here</div><div class="dz-name" style="color:var(--teal-d);font-weight:600"></div></div>
              <span class="err">Your CV must be a PDF of 2 MB maximum.</span><?= $fm('cv') ?></div>
            <div class="field<?= $fe('motivation') ?>"><label>Motivation <span class="req">*</span></label><textarea name="motivation" class="textarea" required data-min="20" data-max="2000" maxlength="2000" data-counter placeholder="Why are you the right person for this job?"><?= e($old['motivation'] ?? '') ?></textarea><span class="err">Motivation: 20 to 2000 characters.</span><?= $fm('motivation') ?></div>
            <button class="btn btn-primary" style="width:100%" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg>Send my application</button>
          </form>
        <?php endif; ?>
      </div>
    </aside>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/jobs.js?v=<?= filemtime(__DIR__ . '/../js/jobs.js') ?>"></script>
</body>
</html>
