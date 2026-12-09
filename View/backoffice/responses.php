<?php
/**
 * View/backoffice/responses.php — Win Safe, entity 2: responses to the reclamations (ADMIN).
 * Create (answer an open reclamation + new status) / Read / Update (message) / Delete, live search + filters + sort,
 * PDF export. With ?reclamation=ID the page shows that reclamation (description, photo) above its thread.
 * Expects: $user, $responses (ResponseModel[]), $filters, $authorOptions, $openReclamations, $focus (?ReclamationModel),
 *          $errors, $old, $csrfToken
 */
$page = 'responses'; $title = 'Responses';
$errors = $errors ?? []; $old = $old ?? [];
$filtered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['author'] !== '' || $filters['reclamation'] !== '';
$pdfParams = array_filter($filters, fn($v) => $v !== '');
$reopen = $errors && !isset($old['delete']);
$editing = (int) ($old['id'] ?? 0) > 0;
$o = fn(string $f, string $default = '') => e($old[$f] ?? $default);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$fmtDate = fn(?string $d) => $d ? date('d M Y · H:i', strtotime($d)) : '—';
$canAnswerFocus = $focus && $focus->getStatus() !== 'DONE';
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
<main class="content m-safe">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Safe</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('admin_reclamations')) ?>">Reclamations</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Responses</span></div>
      <h1><span class="m-dot"></span>Responses<?= $focus ? ' · reclamation #' . $focus->getId() : '' ?></h1>
      <p>Entity 2 of Win Safe · each response belongs to one reclamation (reclamation_id) and is written by an agent or an administrator (agent_id).</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_responses_pdf', $pdfParams)) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <?php if (!$focus || $canAnswerFocus): ?>
      <button class="btn btn-primary" data-crud-add="response-modal" data-title="Answer a reclamation"><svg class="ico ico-sm"><use href="img/icons.svg#i-reply"/></svg>Answer a reclamation</button>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($filters['reclamation'] !== '' && !$focus): ?>
    <div class="alert alert-error" style="margin-bottom:16px"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span>Reclamation #<?= e($filters['reclamation']) ?> does not exist (or was deleted).</span></div>
  <?php elseif ($focus): ?>
  <!-- the reclamation being answered (master of the join) -->
  <div class="panel" style="margin-bottom:16px">
    <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-safe"/></svg>#<?= $focus->getId() ?> · <?= e($focus->getLocation()) ?></h3>
      <div class="flex wrap" style="gap:6px"><span class="badge <?= ReclamationModel::TYPE_BADGES[$focus->getType()] ?? 'b-gray' ?>"><?= e($focus->getTypeLabel()) ?></span><span class="badge <?= ReclamationModel::STATUS_BADGES[$focus->getStatus()] ?? 'b-gray' ?>"><?= e($focus->getStatusLabel()) ?></span></div></div>
    <div class="panel-body" style="display:grid;grid-template-columns:<?= $focus->hasPhoto() ? '220px 1fr' : '1fr' ?>;gap:18px">
      <?php if ($focus->hasPhoto()): ?><a href="<?= e(url('reclamation_photo', ['id' => $focus->getId()])) ?>" target="_blank" rel="noopener"><img src="<?= e(url('reclamation_photo', ['id' => $focus->getId()])) ?>" alt="Photo of the reclamation" style="width:100%;border-radius:12px;display:block;object-fit:cover;max-height:170px"></a><?php endif; ?>
      <div>
        <dl class="dl" style="margin-bottom:10px">
          <dt>Citizen</dt><dd><?= e($focus->getClientName()) ?> · <?= e($focus->getClientEmail()) ?></dd>
          <dt>Sent</dt><dd><?= e($fmtDate($focus->getCreatedAt())) ?></dd>
          <dt>Project</dt><dd><?= $focus->getProjectTitle() !== '' ? e($focus->getProjectTitle()) : '—' ?></dd>
        </dl>
        <p style="margin:0;white-space:pre-line"><?= e($focus->getDescription()) ?></p>
        <?php if (!$canAnswerFocus): ?><p class="muted" style="font-size:13px;margin:10px 0 0">This reclamation is Done: reopen it (status In progress) in <a href="<?= e(url('admin_reclamations', ['q' => '#' . $focus->getId()])) ?>">Reclamations</a> to answer again.</p><?php endif; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="panel" data-table>
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_responses">
      <?php if ($filters['reclamation'] !== ''): ?><input type="hidden" name="reclamation" value="<?= e($filters['reclamation']) ?>"><?php endif; ?>
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Message, author, citizen, location…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="status" aria-label="Filter by reclamation status"><option value="">Any reclamation status</option><?php foreach (ReclamationModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <select class="select" name="author" aria-label="Filter by author"><option value="">All authors</option><?php foreach ($authorOptions as $a): ?><option value="<?= (int) $a['id'] ?>" <?= $filters['author'] === (string) $a['id'] ? 'selected' : '' ?>><?= e($a['full_name']) ?> (<?= e(strtolower($a['role'])) ?>)</option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (ResponseController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_responses', $filters['reclamation'] !== '' ? ['reclamation' => $filters['reclamation']] : [])) ?>" data-reset<?= ($filters['q'] !== '' || $filters['status'] !== '' || $filters['author'] !== '' || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        <?php if ($focus): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin_responses')) ?>">All responses</a><?php endif; ?>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($responses) ?> response<?= count($responses) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Response</th><th>Reclamation</th><th>Author</th><th>Date</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($responses as $s):
          $row = ['id' => $s->getId(), 'reclamation_id' => $s->getReclamationId(), 'message' => $s->getMessage()];
          $msg = 'This response to reclamation #' . $s->getReclamationId() . ' will be permanently deleted. If it is the last one, the reclamation goes back to Sent.';
        ?>
          <tr>
            <td data-v="<?= $s->getId() ?>"><div class="who-txt" style="max-width:420px"><b style="font-weight:500;color:var(--ink);white-space:pre-line"><?= e(mb_strimwidth($s->getMessage(), 0, 220, '…')) ?></b><small>#<?= $s->getId() ?></small></div></td>
            <td data-v="<?= $s->getReclamationId() ?>"><div class="cell-2"><a href="<?= e(url('admin_responses', ['reclamation' => $s->getReclamationId()])) ?>" style="font-weight:600">#<?= $s->getReclamationId() ?> · <?= e(mb_strimwidth($s->getReclamationLocation(), 0, 40, '…')) ?></a><small><?= e($s->getClientName()) ?> · <span class="badge <?= ReclamationModel::STATUS_BADGES[$s->getReclamationStatus()] ?? 'b-gray' ?>"><?= e(ReclamationModel::STATUSES[$s->getReclamationStatus()] ?? '') ?></span></small></div></td>
            <td data-v="<?= e(mb_strtolower($s->getAgentName())) ?>"><div class="cell-2"><b style="font-weight:600;color:var(--ink)"><?= e($s->getAgentName()) ?></b><small><?= e($s->getAgentRole() !== '' ? ucfirst(strtolower($s->getAgentRole())) : 'account deleted') ?></small></div></td>
            <td data-v="<?= e($s->getCreatedAt()) ?>"><?= e($fmtDate($s->getCreatedAt())) ?></td>
            <td><div class="row-actions">
              <?php if ($s->isEditable()): ?>
              <button class="act edit" title="Edit the message" data-crud-edit="response-modal" data-title="Edit response #<?= $s->getId() ?>" data-row="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <?php endif; ?>
              <form method="POST" action="<?= e(url('admin_response_delete')) ?>" data-confirm="<?= e($msg) ?>" data-confirm-title="Delete this response?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $s->getId() ?>">
                <input type="hidden" name="back_reclamation" value="<?= e($filters['reclamation']) ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$responses): ?>
          <tr class="empty-row"><td colspan="5"><?= $filtered ? 'No response matches your search.' : 'No response yet. Agents answer the reclamations from their agent space.' ?></td></tr>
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

<!-- Create (answer + new status) / Update (message only) -->
<div class="modal" id="response-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Answer a reclamation" data-title-edit="Edit response #<?= (int) ($old['id'] ?? 0) ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(640px,100%)">
    <div class="modal-head"><h3 data-modal-title>Answer a reclamation</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_response_save')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editing ? (int) $old['id'] : '' ?>">
      <input type="hidden" name="back_reclamation" value="<?= e($filters['reclamation']) ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="field<?= $fe('reclamation_id') ?>" data-create-only><label>Reclamation <span class="req">*</span> <small class="muted">(open ones · SOS first)</small></label><select name="reclamation_id" class="select" <?= $editing ? '' : 'required' ?> data-default="<?= $focus ? $focus->getId() : '' ?>"><option value="">Choose…</option><?php foreach ($openReclamations as $or): ?><option value="<?= (int) $or['id'] ?>" <?= (string) ($old['reclamation_id'] ?? ($focus ? $focus->getId() : '')) === (string) $or['id'] ? 'selected' : '' ?>>#<?= (int) $or['id'] ?> · <?= e(ReclamationModel::TYPES[$or['type']] ?? $or['type']) ?> · <?= e(mb_strimwidth($or['location'], 0, 50, '…')) ?> · <?= e($or['client']) ?> (<?= e(ReclamationModel::STATUSES[$or['status']] ?? '') ?>)</option><?php endforeach; ?></select><span class="err">Choose a reclamation</span><?= $fm('reclamation_id') ?></div>
        <div class="field<?= $fe('status') ?>" data-create-only><label>New status of the reclamation <span class="req">*</span></label><select name="status" class="select" <?= $editing ? '' : 'required' ?> data-default="ONGOING"><?php foreach (ResponseController::NEXT_STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['status'] ?? 'ONGOING') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><span class="err">Choose the new status</span><?= $fm('status') ?></div>
        <div class="field<?= $fe('message') ?>"><label>Message to the citizen <span class="req">*</span></label><textarea name="message" class="textarea" rows="5" required data-min="<?= ResponseController::MSG_MIN ?>" data-max="<?= ResponseController::MSG_MAX ?>" maxlength="<?= ResponseController::MSG_MAX ?>"><?= $o('message') ?></textarea><span class="err"><?= ResponseController::MSG_MIN ?> to <?= ResponseController::MSG_MAX ?> characters</span><?= $fm('message') ?></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg>Save</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/safe.js?v=<?= filemtime(__DIR__ . '/../js/safe.js') ?>"></script>
</body>
</html>
