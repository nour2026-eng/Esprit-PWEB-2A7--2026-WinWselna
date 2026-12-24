<?php
/**
 * View/reclamations.php — Win Safe · Reclamations. No hard-coded data: the module owner will pass the rows
 * from its controller (index.php) and loop over them here. Until then, an empty state is shown.
 */
$page = 'reclamations'; $title = 'Win Safe · Reclamations';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-safe">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Safe</span></div>
        <h1>Who fixes this pothole?</h1>
        <p>Report an incident, a damage or an emergency. A municipal agent answers you and you follow the status until it is resolved.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg></span>
    </div>
  </div>
</section>

<section class="container" style="padding-bottom:60px">
  <div class="with-aside" style="grid-template-columns:1fr 1fr">
    <div class="card card-pad">
      <h2 style="font-size:21px">Submit a reclamation</h2>
      <?php if (!AuthController::isAuthenticated()): ?>
        <div class="empty m-safe"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-user"/></svg></div><h3>Log in to submit a reclamation</h3><p>Your reclamations are linked to your account so you can follow their status.</p><a class="btn btn-primary btn-sm" href="<?= e(url('login')) ?>">Log in</a></div>
      <?php else: ?>
      <p class="muted" style="font-size:14px">Fields marked <span style="color:var(--red)">*</span> are required.</p>
      <form data-validate data-pending novalidate>
        <div class="field"><label for="r-type">Type <span class="req">*</span></label><select id="r-type" name="type" class="select" required><option value="">Choose…</option><option value="INCIDENT">Incident</option><option value="DAMAGE">Damage</option><option value="SOS">SOS · emergency</option></select><span class="err">Choose a type</span></div>
        <div class="field"><label for="r-loc">Location <span class="req">*</span></label><div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-pin"/></svg><input id="r-loc" name="location" class="input" required data-min="5" data-max="200" placeholder="Street, neighbourhood, city"></div><span class="err">5 to 200 characters</span></div>
        <div class="field"><label for="r-desc">Description <span class="req">*</span></label><textarea id="r-desc" name="description" class="textarea" required data-min="20" data-max="500" placeholder="What happened? Since when?"></textarea><span class="err">Between 20 and 500 characters</span></div>
        <div class="field"><label>Photo</label><div class="dropzone"><input type="file" name="photo" accept="image/*"><svg class="ico ico-lg"><use href="img/icons.svg#i-upload"/></svg><div><b>Click or drop a photo</b> · JPG or PNG, 5 MB max</div><div class="dz-name" style="color:var(--teal-d);font-weight:600"></div></div></div>
        <button class="btn btn-primary btn-lg" type="submit" style="width:100%"><svg class="ico"><use href="img/icons.svg#i-send"/></svg>Send the reclamation</button>
      </form>
      <?php endif; ?>
    </div>
    <div>
      <h2 style="font-size:21px">My reclamations</h2>
      <?php if (!$isClient): ?>
        <div class="empty m-safe"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg></div><h3>Follow every step</h3><p>Sent → In progress (an agent answered) → Done. Each response of the agents appears under your reclamation.</p></div>
      <?php else: ?>
      <form class="toolbar" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live data-live-target="#reclam-results" style="margin-bottom:14px;gap:8px">
        <input type="hidden" name="action" value="reclamations">
        <div class="input-ico" style="flex:1 1 200px;min-width:0"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Search a place, a word, #id…" value="<?= e($filters['q']) ?>" aria-label="Search my reclamations"></div>
        <div class="flex wrap" style="gap:8px">
          <select class="select" name="status" aria-label="Filter by status" style="width:auto"><option value="">All statuses</option><?php foreach (ReclamationModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
          <select class="select" name="type" aria-label="Filter by type" style="width:auto"><option value="">All types</option><?php foreach (ReclamationModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
          <select class="select" name="sort" aria-label="Sort by" data-default="newest" style="width:auto"><?php foreach (ReclamationController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
          <button class="btn btn-navy btn-sm" type="submit">Search</button>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('reclamations')) ?>#my-reclamations" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        </div>
        <span class="muted" data-live-count aria-live="polite" style="font-size:13px;font-weight:600;width:100%"><?= count($myReclamations) ?> reclamation<?= count($myReclamations) === 1 ? '' : 's' ?></span>
      </form>

      <div id="reclam-results" data-live-results style="display:flex;flex-direction:column;gap:14px">
        <?php if (!$myReclamations): ?>
          <div class="empty m-safe"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg></div><h3><?= $filtered ? 'No reclamation matches your search' : 'No reclamation yet' ?></h3><p><?= $filtered ? 'Try another word, status or type.' : 'Your reclamations and the agents\' responses will appear here.' ?></p></div>
        <?php endif; ?>
        <?php foreach ($myReclamations as $r): $thread = $threads[$r->getId()] ?? [];
          $row = ['id' => $r->getId(), 'type' => $r->getType(), 'location' => $r->getLocation(), 'description' => $r->getDescription(),
                  'project_id' => (string) ($r->getProjectId() ?? ''), 'has_photo' => $r->hasPhoto() ? 1 : 0];
          $steps = ['SENT' => 1, 'ONGOING' => 2, 'DONE' => 3][$r->getStatus()] ?? 1;
        ?>
        <article class="card card-pad m-safe" style="padding:18px">
          <div class="flex between wrap" style="gap:8px;align-items:flex-start">
            <div style="min-width:0">
              <div class="flex wrap" style="gap:6px;margin-bottom:6px"><span class="badge <?= ReclamationModel::TYPE_BADGES[$r->getType()] ?? 'b-gray' ?>"><?= e($r->getTypeLabel()) ?></span><span class="badge <?= ReclamationModel::STATUS_BADGES[$r->getStatus()] ?? 'b-gray' ?>"><?= e($r->getStatusLabel()) ?></span></div>
              <h3 style="font-size:16.5px;margin:0;overflow-wrap:anywhere">#<?= $r->getId() ?> · <?= e($r->getLocation()) ?></h3>
              <small class="muted">Sent <?= e($fmtDate($r->getCreatedAt())) ?><?= $r->getProjectTitle() !== '' ? ' · about ' . e($r->getProjectTitle()) : '' ?></small>
            </div>
            <?php if ($r->hasPhoto()): ?><a href="<?= e(url('reclamation_photo', ['id' => $r->getId()])) ?>" target="_blank" rel="noopener" style="flex:none"><img src="<?= e(url('reclamation_photo', ['id' => $r->getId()])) ?>" alt="Photo" style="width:92px;height:66px;object-fit:cover;border-radius:10px;display:block"></a><?php endif; ?>
          </div>
          <!-- visible path: Sent → In progress → Done -->
          <div class="progress" style="margin:12px 0 4px"><i data-v="<?= (int) round($steps * 100 / 3) ?>"></i></div>
          <div class="flex between" style="font-size:11.5px;font-weight:600;color:var(--muted)"><span>Sent</span><span>In progress</span><span>Done</span></div>
          <p style="margin:12px 0 0;font-size:14px;white-space:pre-line;overflow-wrap:anywhere"><?= e($r->getDescription()) ?></p>

          <?php if ($thread): ?>
          <div style="display:flex;flex-direction:column;gap:8px;margin-top:14px">
            <?php foreach ($thread as $resp): ?>
              <div style="background:#E9F7F6;border-inline-start:3px solid var(--teal);border-radius:12px;padding:10px 12px;font-size:13.5px"><small style="display:block;color:var(--muted);font-weight:600;font-size:11.5px;margin-bottom:2px"><svg class="ico ico-sm" style="vertical-align:-3px"><use href="img/icons.svg#i-reply"/></svg> <?= e($resp->getAgentName()) ?> · <?= e($resp->getAgentRole() === 'ADMIN' ? 'administrator' : 'municipal agent') ?> · <?= e($fmtDate($resp->getCreatedAt())) ?></small><span style="white-space:pre-line;overflow-wrap:anywhere"><?= e($resp->getMessage()) ?></span></div>
            <?php endforeach; ?>
          </div>
          <?php else: ?>
            <p class="muted" style="font-size:13px;margin:12px 0 0">No response yet: an agent will answer you soon.</p>
          <?php endif; ?>

          <?php if (isset($sosIds[$r->getId()])): ?>
          <div class="flex wrap" style="gap:8px;margin-top:14px">
            <a class="btn btn-module btn-sm" href="<?= e(url('sos')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-sos"/></svg>Follow this SOS alert</a>
          </div>
          <?php elseif ($r->isEditable()): ?>
          <div class="flex wrap" style="gap:8px;margin-top:14px">
            <button type="button" class="btn btn-ghost btn-sm" data-safe-edit="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg>Edit</button>
            <form method="POST" action="<?= e(url('reclamation_cancel')) ?>" data-confirm="Reclamation #<?= $r->getId() ?> (<?= e($r->getLocation()) ?>) will be canceled and deleted<?= $r->hasPhoto() ? ' with its photo' : '' ?>. This cannot be undone." data-confirm-title="Cancel this reclamation?" data-confirm-ok="Yes, cancel it" style="margin:0">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <input type="hidden" name="id" value="<?= $r->getId() ?>">
              <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red)"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg>Cancel</button>
            </form>
          </div>
          <?php elseif ($r->getStatus() !== 'DONE'): ?>
            <p class="muted" style="font-size:12.5px;margin:12px 0 0"><svg class="ico ico-sm" style="vertical-align:-3px"><use href="img/icons.svg#i-clock"/></svg> An agent is working on it: it can no longer be changed.</p>
          <?php endif; ?>
        </article>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
