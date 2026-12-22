<?php
/**
 * View/frontoffice/reclamations.php — Win Safe on the website.
 *  - everyone: public figures of the module (no personal data)
 *  - CLIENT: submit a reclamation (Create), follow his own reclamations with live search / filters / sort (Read),
 *            read the agents' responses, edit (Update) or cancel (Delete) while it is still Sent
 *  - agents / admins: pointed to their own space (they answer, they do not submit)
 * Expects: $safeStats, $filters, $myReclamations (ReclamationModel[]), $threads (id => ResponseModel[]),
 *          $projectOptions, $errors, $old, $csrfToken, $sosIds (reclamation id => SOS alert id: not editable, followed on the SOS page)
 */
$page = 'reclamations'; $title = 'Win Safe · Reclamations';
$errors = $errors ?? []; $old = $old ?? [];
$role = AuthController::currentRole();
$isClient = $role === 'CLIENT';
$editingId = (int) ($old['id'] ?? 0);
$createOld = $editingId === 0 && !isset($old['delete']) ? $old : [];        // refill the submit form after an error
$editOld = $editingId > 0 ? $old : [];                                     // refill the edit modal after an error
$o = fn(array $src, string $f, string $d = '') => e($src[$f] ?? $d);
$fe = fn(string $f, bool $on) => $on && isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f, bool $on) => $on && isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$onCreate = $errors && $editingId === 0 && !isset($old['delete']);
$onEdit = $errors && $editingId > 0;
$filtered = $filters['q'] !== '' || $filters['type'] !== '' || $filters['status'] !== '' || $filters['project'] !== '';
$fmtDate = fn(?string $d) => $d ? date('d M Y · H:i', strtotime($d)) : '—';
$s = $safeStats;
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
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <!-- Win Safe SOS: emergency help from the GPS position (nearest hospital and police, numbers, alert to the agents) -->
  <a class="sos-cta m-safe" href="<?= e(url('sos')) ?>">
    <span class="sos-cta-ico" aria-hidden="true"><span class="sos-pulse"></span><svg class="ico"><use href="img/icons.svg#i-sos"/></svg></span>
    <span class="grow">
      <b>Emergency? Open SOS</b>
      <small>We find where you are, the closest hospital and police station, and the number to call. <?= $isClient ? 'One tap alerts the municipal agents with your exact position.' : 'Citizens can also alert the municipal agents with their exact position.' ?></small>
    </span>
    <span class="sos-cta-go">SOS<svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></span>
  </a>

  <!-- public figures of Win Safe (aggregates only) -->
  <div class="grid-3" style="grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px">
    <div class="card card-pad m-safe" style="padding:16px 18px"><small class="muted" style="font-weight:600">Reclamations received</small><div style="font-family:var(--f-head);font-size:26px;font-weight:800;color:var(--ink)"><?= (int) $s['total'] ?></div></div>
    <div class="card card-pad m-safe" style="padding:16px 18px"><small class="muted" style="font-weight:600">Being processed</small><div style="font-family:var(--f-head);font-size:26px;font-weight:800;color:var(--ink)"><?= (int) $s['byStatus']['ONGOING'] ?></div></div>
    <div class="card card-pad m-safe" style="padding:16px 18px"><small class="muted" style="font-weight:600">Resolved</small><div style="font-family:var(--f-head);font-size:26px;font-weight:800;color:var(--teal-d)"><?= (int) $s['resolvedPct'] ?>%</div></div>
    <div class="card card-pad m-safe" style="padding:16px 18px"><small class="muted" style="font-weight:600">Average first response</small><div style="font-family:var(--f-head);font-size:26px;font-weight:800;color:var(--ink)"><?= e(ReclamationController::formatDelay($s['avgMinutes'])) ?></div></div>
  </div>

  <div class="with-aside" style="grid-template-columns:minmax(0,1fr) minmax(0,1.25fr);align-items:start">
    <!-- ===== Submit (Create) ===== -->
    <div class="card card-pad">
      <h2 style="font-size:21px">Submit a reclamation</h2>
      <?php if (!AuthController::isAuthenticated()): ?>
        <div class="empty m-safe"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-user"/></svg></div><h3>Log in to submit a reclamation</h3><p>Your reclamations are linked to your account so you can follow their status and read the agents' responses.</p><div class="flex wrap" style="gap:8px;justify-content:center"><a class="btn btn-primary btn-sm" href="<?= e(url('login')) ?>">Log in</a><a class="btn btn-ghost btn-sm" href="<?= e(url('register')) ?>">Create an account</a></div></div>
      <?php elseif (!$isClient): ?>
        <div class="empty m-safe"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-reply"/></svg></div><h3>Reclamations are sent by citizens</h3><p>You are logged in as <?= $role === 'AGENT' ? 'a municipal agent: answer them from your agent space' : 'an administrator: manage them from the back office' ?>.</p><a class="btn btn-primary btn-sm" href="<?= e(url($role === 'AGENT' ? 'agent' : 'admin_reclamations')) ?><?= $role === 'AGENT' ? '#t-reclamations' : '' ?>"><?= $role === 'AGENT' ? 'Open my agent space' : 'Open the back office' ?></a></div>
      <?php else: ?>
      <p class="muted" style="font-size:14px">Fields marked <span style="color:var(--red)">*</span> are required. You can change or cancel it as long as no agent has answered.</p>
      <form method="POST" action="<?= e(url('reclamation_save')) ?>" enctype="multipart/form-data" data-validate data-server novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="id" value="">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) PHOTO_MAX_BYTES ?>">
        <?php if ($onCreate && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="field<?= $fe('type', $onCreate) ?>"><label for="r-type">Type <span class="req">*</span></label><select id="r-type" name="type" class="select" required><option value="">Choose…</option><?php foreach (ReclamationModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($createOld['type'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><span class="err">Choose a type</span><?= $fm('type', $onCreate) ?></div>
        <div class="field<?= $fe('location', $onCreate) ?>"><label for="r-loc">Location <span class="req">*</span></label><div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-pin"/></svg><input id="r-loc" name="location" class="input" required data-min="5" data-max="200" maxlength="200" placeholder="Street, neighbourhood, city" value="<?= $o($createOld, 'location') ?>"></div><span class="err">5 to 200 characters</span><?= $fm('location', $onCreate) ?></div>
        <div class="field<?= $fe('description', $onCreate) ?>"><label for="r-desc">Description <span class="req">*</span></label><textarea id="r-desc" name="description" class="textarea" required data-min="<?= ReclamationController::DESC_MIN ?>" data-max="<?= ReclamationController::DESC_MAX ?>" maxlength="<?= ReclamationController::DESC_MAX ?>" placeholder="What happened? Since when?" ><?= $o($createOld, 'description') ?></textarea><span class="err">Between <?= ReclamationController::DESC_MIN ?> and <?= ReclamationController::DESC_MAX ?> characters</span><?= $fm('description', $onCreate) ?></div>
        <div class="field<?= $fe('project_id', $onCreate) ?>"><label for="r-proj">Is it about a public project? <small class="muted">(optional)</small></label><select id="r-proj" name="project_id" class="select"><option value="">No / I don't know</option><?php foreach ($projectOptions as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (string) ($createOld['project_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?> · <?= e($p['governorate']) ?></option><?php endforeach; ?></select><span class="err">Choose a project from the list</span><?= $fm('project_id', $onCreate) ?></div>
        <div class="field<?= $fe('photo', $onCreate) ?>"><label>Photo <small class="muted">(optional)</small></label><div class="dropzone"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-max-mb="2"><svg class="ico ico-lg"><use href="img/icons.svg#i-upload"/></svg><div><b>Click or drop a photo</b> · JPG, PNG or WEBP, 2 MB max</div><div class="dz-name" style="color:var(--teal-d);font-weight:600"></div></div><span class="err">JPG, PNG or WEBP of 2 MB maximum</span><?= $fm('photo', $onCreate) ?></div>
        <button class="btn btn-primary btn-lg" type="submit" style="width:100%"><svg class="ico"><use href="img/icons.svg#i-send"/></svg>Send the reclamation</button>
      </form>
      <?php endif; ?>
    </div>

    <!-- ===== My reclamations (Read + Update + Delete) ===== -->
    <div id="my-reclamations">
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

<?php if ($isClient): ?>
<!-- Edit my reclamation (Update) — only while Sent and without response (checked again by PHP) -->
<div class="modal" id="reclam-edit-modal" aria-hidden="true" data-reopen="<?= $onEdit ? '1' : '' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(640px,100%)">
    <div class="modal-head"><h3>Edit reclamation <span data-safe-ref>#<?= $editingId ?: '' ?></span></h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('reclamation_save')) ?>" enctype="multipart/form-data" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editingId ?: '' ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) PHOTO_MAX_BYTES ?>">
      <div class="modal-body">
        <?php if ($onEdit && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('type', $onEdit) ?>"><label>Type <span class="req">*</span></label><select name="type" class="select" required><option value="">Choose…</option><?php foreach (ReclamationModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($editOld['type'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><span class="err">Choose a type</span><?= $fm('type', $onEdit) ?></div>
          <div class="field<?= $fe('project_id', $onEdit) ?>"><label>Project</label><select name="project_id" class="select"><option value="">None</option><?php foreach ($projectOptions as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (string) ($editOld['project_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select><span class="err">Choose a project from the list</span><?= $fm('project_id', $onEdit) ?></div>
          <div class="field<?= $fe('location', $onEdit) ?>" style="grid-column:1/-1"><label>Location <span class="req">*</span></label><input name="location" class="input" required data-min="5" data-max="200" maxlength="200" value="<?= $o($editOld, 'location') ?>"><span class="err">5 to 200 characters</span><?= $fm('location', $onEdit) ?></div>
          <div class="field<?= $fe('description', $onEdit) ?>" style="grid-column:1/-1"><label>Description <span class="req">*</span></label><textarea name="description" class="textarea" rows="4" required data-min="<?= ReclamationController::DESC_MIN ?>" data-max="<?= ReclamationController::DESC_MAX ?>" maxlength="<?= ReclamationController::DESC_MAX ?>"><?= $o($editOld, 'description') ?></textarea><span class="err"><?= ReclamationController::DESC_MIN ?> to <?= ReclamationController::DESC_MAX ?> characters</span><?= $fm('description', $onEdit) ?></div>
          <div class="field<?= $fe('photo', $onEdit) ?>" style="grid-column:1/-1"><label>New photo <small class="muted">(JPG, PNG or WEBP · 2 MB max · leave empty to keep the current one)</small></label><input name="photo" type="file" class="input" accept="image/jpeg,image/png,image/webp" data-max-mb="2"><span class="err">JPG, PNG or WEBP of 2 MB maximum</span><?= $fm('photo', $onEdit) ?></div>
          <div class="field" style="grid-column:1/-1" data-safe-has-photo hidden><label class="check"><input type="checkbox" name="remove_photo" value="1">Remove the current photo</label></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Close</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save changes</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/safe.js?v=<?= filemtime(__DIR__ . '/../js/safe.js') ?>"></script>
</body>
</html>
