<?php
/**
 * View/frontoffice/project.php — public page of ONE project: key figures, description,
 * milestones timeline (joined data), open job offers of the project and its PDF sheet.
 * Expects: $project (?ProjectModel), $milestones (MilestoneModel[]), $jobs (array),
 *          AI: $aiTexts (ProjectAiTextModel[] "KIND-lang"), $csrfToken  (the delay risk is calculated on demand: js/ai-risk.js)
 */
$aiTexts = $aiTexts ?? [];
$firstText = $aiTexts['SUMMARY-en'] ?? (reset($aiTexts) ?: null);       // a text already written is shown at once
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
  <?php require __DIR__ . '/includes/flash.php'; ?>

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

  <!-- ===== AI insights: our delay-prediction model (Python) + AI summaries / reports (Groq) ===== -->
  <section class="card ai-panel m-projects" aria-label="AI insights">
    <!-- delay prediction ON DEMAND: button → POST project_predict → animated result (js/ai-risk.js) -->
    <div class="ai-col ai-predict" data-ai-predict="<?= $project->getId() ?>" data-url="<?= e(url('project_predict')) ?>" data-csrf="<?= e($csrfToken) ?>" data-milestones="<?= $project->getMilestonesTotal() ?>">
      <span class="kicker ai-kicker"><svg class="ico ico-sm"><use href="img/icons.svg#i-chart"/></svg>AI · Delay prediction</span>

      <!-- 1. idle -->
      <div class="aip-idle" data-step="idle">
        <div class="aip-orb"><svg class="ico"><use href="img/icons.svg#i-chart"/></svg></div>
        <p>Will this project finish on time? Our machine-learning model compares its progress, its milestones and the time already used with thousands of past projects.</p>
        <button type="button" class="btn btn-primary aip-go" data-ai-go><svg class="ico ico-sm"><use href="img/icons.svg#i-chart"/></svg>Calculate the delay risk</button>
      </div>

      <!-- 2. analysing -->
      <div class="aip-scan" data-step="scan" hidden>
        <div class="aip-radar"><i></i><i></i><i></i></div>
        <ul class="aip-steps">
          <li>Reading <b data-ms>0</b> milestones and the project dates</li>
          <li>Comparing time used and work done</li>
          <li>Running the Random Forest (200 decision trees)</li>
        </ul>
        <div class="aip-bar"><i></i></div>
      </div>

      <!-- 3. result -->
      <div class="aip-result" data-step="result" hidden>
        <div class="aip-top">
          <div class="aip-ring">
            <svg viewBox="0 0 140 140" aria-hidden="true"><circle class="bg" cx="70" cy="70" r="58"/><circle class="fg" cx="70" cy="70" r="58" data-ring/></svg>
            <div class="aip-num"><b data-num>0</b><span>%</span></div>
          </div>
          <div class="aip-verdict">
            <b data-label></b>
            <p data-end></p>
          </div>
        </div>
        <h4 class="ai-sub" data-why-title hidden>Why?</h4>
        <ul class="ai-factors" data-factors></ul>
        <p class="muted ai-note" data-model></p>
        <button type="button" class="btn btn-ghost btn-sm" data-ai-go><svg class="ico ico-sm"><use href="img/icons.svg#i-chart"/></svg>Calculate again</button>
      </div>

      <!-- message (finished project, missing dates, service off) -->
      <div class="aip-msg" data-step="msg" hidden>
        <p data-msg></p>
        <button type="button" class="btn btn-ghost btn-sm" data-ai-go>Try again</button>
      </div>
    </div>

    <div class="ai-col" data-ai data-id="<?= $project->getId() ?>" data-url="<?= e(url('project_ai')) ?>" data-csrf="<?= e($csrfToken) ?>">
      <span class="kicker ai-kicker"><svg class="ico ico-sm"><use href="img/icons.svg#i-news"/></svg>AI · Summary &amp; report</span>
      <?php if (!ProjectAiController::groqConfigured() && !$firstText): ?>
        <p class="muted ai-note">The AI texts are not configured on this server yet (Groq API key missing).</p>
      <?php else: ?>
      <?php if (!ProjectAiController::groqConfigured()): ?>
        <p class="muted ai-note">New AI texts cannot be written right now (Groq API key missing): the last saved text is shown.</p>
      <?php else: ?>
      <div class="ai-tools">
        <select class="select" data-ai-lang aria-label="Language of the AI text">
          <?php foreach (ProjectAiController::LANGS as $code => [$label]): ?><option value="<?= $code ?>" <?= $firstText && $firstText->getLang() === $code ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-teal btn-sm" data-ai-kind="summary"><svg class="ico ico-sm"><use href="img/icons.svg#i-chat"/></svg>Summary</button>
        <button type="button" class="btn btn-navy btn-sm" data-ai-kind="report"><svg class="ico ico-sm"><use href="img/icons.svg#i-file"/></svg>Full report</button>
        <?php if (AuthController::currentRole() === 'ADMIN'): ?>
          <label class="check ai-force" title="Ask the AI for a new version even if the data did not change"><input type="checkbox" data-ai-force>New version</label>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <div class="ai-out" data-ai-out aria-live="polite"<?= $firstText ? ' lang="' . e($firstText->getLang()) . '" dir="' . ProjectAiController::LANGS[$firstText->getLang()][2] . '"' : '' ?>>
        <?php if ($firstText): ?>
          <?= ProjectAiController::toHtml($firstText->getContent()) ?>
        <?php else: ?>
          <p class="muted">Choose a language, then ask the AI for a short <b>summary</b> for citizens or a <b>full report</b> (situation, milestones, budget, risks, recommendations). It only uses this page's data.</p>
        <?php endif; ?>
      </div>
      <div class="ai-meta">
        <small class="muted" data-ai-meta><?= $firstText ? e('Written by ' . $firstText->getModel() . ' on ' . date('d M Y \a\t H:i', strtotime($firstText->getCreatedAt()))) : '' ?></small>
        <a class="btn btn-ghost btn-sm" data-ai-pdf href="<?= $firstText && $firstText->getKind() === 'REPORT' && in_array($firstText->getLang(), ProjectAiController::PDF_LANGS, true) ? e(url('project_ai_pdf', ['id' => $project->getId(), 'lang' => $firstText->getLang()])) : '#' ?>"<?= $firstText && $firstText->getKind() === 'REPORT' && in_array($firstText->getLang(), ProjectAiController::PDF_LANGS, true) ? '' : ' hidden' ?>><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Report (PDF)</a>
      </div>
      <?php endif; ?>
    </div>
  </section>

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
<?php if ($project): ?><script src="js/project-ai.js?v=<?= filemtime(__DIR__ . '/../js/project-ai.js') ?>"></script>
<script src="js/ai-risk.js?v=<?= filemtime(__DIR__ . '/../js/ai-risk.js') ?>"></script><?php endif; ?>
</body>
</html>
