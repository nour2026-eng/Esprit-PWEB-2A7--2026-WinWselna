<?php
/**
 * View/frontoffice/agent.php — agent space (AGENT only), on the website.
 * The agent's work: answer reclamations (Win Safe), check tickets on board (Win Transport),
 * follow project milestones (Win Projects) + Read / Update / Delete of his own account.
 * Expects: $user (UserModel), $work (array, StatsController::agentSpace), $errors, $old, $openTab,
 *          $csrfToken, $governorates
 * Lists are read from the database. Actions of modules not connected yet say so honestly (data-pending).
 */
$page = 'agent'; $title = 'Agent space';
$errors = $errors ?? []; $old = $old ?? [];
$val = fn(string $f, string $current) => e(array_key_exists($f, $old) ? $old[$f] : $current);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$tab = ['profile_update' => 't-profile', 'password_update' => 't-security', 'account_delete' => 't-delete'][$openTab] ?? 't-overview';
$badge = ['SENT' => 'b-info', 'ONGOING' => 'b-warn', 'DONE' => 'b-ok', 'VALID' => 'b-ok', 'USED' => 'b-gray', 'CANCELED' => 'b-bad'];
$label = ['SENT' => 'Sent', 'ONGOING' => 'In progress', 'DONE' => 'Done', 'VALID' => 'Valid', 'USED' => 'Used', 'CANCELED' => 'Canceled'];
$fmtDate = fn($d) => $d ? date('d M Y', strtotime((string) $d)) : '—';
$rs = $work['safe']['byStatus']; $ts = $work['transport']['byStatus']; $ms = $work['projects'];
$toProcess = $rs['SENT'] + $rs['ONGOING'];
$tabs = ['t-overview' => 'Overview', 't-reclamations' => 'Reclamations', 't-tickets' => 'Tickets', 't-milestones' => 'Milestones',
         't-profile' => 'Profile', 't-security' => 'Password', 't-delete' => 'Delete account'];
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
  <?php require __DIR__ . '/includes/flash.php'; ?>
  <div class="with-aside" style="grid-template-columns:320px 1fr">
    <aside class="aside-sticky">
      <div class="card profile-card">
        <?= avatar($user->getId(), $user->getImage(), $user->getInitials()) ?>
        <h3 style="margin:0"><?= e($user->getFullName()) ?></h3>
        <small class="muted"><?= e($user->getEmail()) ?></small>
        <div style="margin-top:10px" class="flex wrap"><span class="badge b-ok" style="margin:auto">Municipal agent</span></div>
        <div class="mini-stat">
          <div><b><?= (int) $toProcess ?></b><span>reclamations to process</span></div>
          <div><b><?= (int) $work['safe']['answered'] ?></b><span>my responses</span></div>
          <div><b><?= count($work['transport']['today']) ?></b><span>tickets today</span></div>
          <div><b><?= (int) $ms['late'] ?></b><span>late milestones</span></div>
        </div>
        <p class="muted" style="font-size:12.5px;margin:14px 0 0">Agent since <?= e($fmtDate($user->getCreatedAt())) ?><br><?= e($user->getGovernorate()) ?> · <?= e($user->getPhone()) ?></p>
        <a href="<?= e(url('logout')) ?>" class="btn btn-ghost btn-sm" style="margin-top:12px;width:100%"><svg class="ico ico-sm"><use href="img/icons.svg#i-logout"/></svg>Log out</a>
      </div>
    </aside>

    <div style="min-width:0">
      <span class="kicker">Agent space</span>
      <h1 style="font-size:32px;font-weight:800;margin:6px 0 18px">Hello <?= e(explode(' ', $user->getFullName())[0]) ?>, here is your work for today.</h1>

      <div class="tabs" data-tabs style="margin-bottom:18px">
        <?php foreach ($tabs as $id => $text): ?>
          <button class="tab <?= $tab === $id ? 'active' : '' ?>" data-tab="<?= $id ?>"><?= $text ?></button>
        <?php endforeach; ?>
      </div>

      <div class="card card-pad">
        <!-- ===== Overview (figures from the database) ===== -->
        <div class="tab-panel <?= $tab === 't-overview' ? 'active' : '' ?>" id="t-overview">
          <h3 style="font-size:19px">My work at a glance</h3>
          <div class="list-row m-safe"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg></span><div class="grow"><h4>Win Safe · reclamations</h4><small><?= (int) $rs['SENT'] ?> sent · <?= (int) $rs['ONGOING'] ?> in progress · <?= (int) $rs['DONE'] ?> done</small></div><button class="btn btn-ghost btn-sm" data-goto="t-reclamations">Open</button></div>
          <div class="list-row m-transport"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-ticket"/></svg></span><div class="grow"><h4>Win Transport · tickets</h4><small><?= (int) $ts['VALID'] ?> valid · <?= (int) $ts['USED'] ?> used · <?= (int) $ts['CANCELED'] ?> canceled</small></div><button class="btn btn-ghost btn-sm" data-goto="t-tickets">Open</button></div>
          <div class="list-row m-projects"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-flag"/></svg></span><div class="grow"><h4>Win Projects · milestones</h4><small><?= (int) $ms['done'] ?> / <?= (int) $ms['total'] ?> done · <?= (int) $ms['late'] ?> late</small></div><button class="btn btn-ghost btn-sm" data-goto="t-milestones">Open</button></div>
          <p class="muted" style="font-size:13px;margin:14px 0 0">Live figures from the database. Users, news, events and jobs are managed by the administrators.</p>
        </div>

        <!-- ===== Reclamations to process (Win Safe) ===== -->
        <div class="tab-panel <?= $tab === 't-reclamations' ? 'active' : '' ?>" id="t-reclamations">
          <div class="flex between wrap" style="margin-bottom:10px"><h3 style="font-size:19px;margin:0">Reclamations to process</h3><span class="badge b-info"><?= (int) $toProcess ?> open</span></div>
          <!-- live search / filters / sort (common.js): the list below refreshes without reloading -->
          <form class="toolbar" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live data-live-target="#agent-reclam-results" style="margin-bottom:12px;gap:8px">
            <input type="hidden" name="action" value="agent">
            <div class="input-ico" style="flex:1 1 200px;min-width:0"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="#id, place, citizen, word…" value="<?= e($safeFilters['q']) ?>" aria-label="Search reclamations"></div>
            <div class="flex wrap" style="gap:8px">
              <select class="select" name="status" aria-label="Filter by status" style="width:auto"><option value="">Open (to process)</option><?php foreach (ReclamationModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $safeFilters['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
              <select class="select" name="type" aria-label="Filter by type" style="width:auto"><option value="">All types</option><?php foreach (ReclamationModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $safeFilters['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
              <select class="select" name="sort" aria-label="Sort by" data-default="priority" style="width:auto"><?php foreach (ReclamationController::SORTS as $k => [$sl]): ?><option value="<?= $k ?>" <?= $safeFilters['sort'] === $k ? 'selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?></select>
              <button class="btn btn-navy btn-sm" type="submit">Search</button>
              <a class="btn btn-ghost btn-sm" href="<?= e(url('agent')) ?>#t-reclamations" data-reset<?= ($safeFilters['q'] !== '' || $safeFilters['status'] !== '' || $safeFilters['type'] !== '' || $safeFilters['sort'] !== 'priority') ? '' : ' hidden' ?>>Reset</a>
            </div>
            <span class="muted" data-live-count aria-live="polite" style="font-size:13px;font-weight:600;width:100%"><?= count($safeQueue) ?> reclamation<?= count($safeQueue) === 1 ? '' : 's' ?></span>
          </form>
          <div id="agent-reclam-results" data-live-results style="display:flex;flex-direction:column;gap:12px">
          <?php if (!$safeQueue): ?>
            <div class="empty m-safe" style="--m:var(--c-safe)"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg></div><h3>No reclamation to process</h3><p>New reclamations sent by citizens will appear here. Answer one to move it to In progress, or close it as Done.</p></div>
          <?php else: foreach ($safeQueue as $r): $thread = $safeThreads[$r->getId()] ?? []; ?>
            <div class="list-row m-safe" style="align-items:flex-start;flex-wrap:wrap<?= $r->isUrgent() ? ';border-left:3px solid var(--red)' : '' ?>"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-<?= $r->getType() === 'SOS' ? 'sos' : 'safe' ?>"/></svg></span>
              <div class="grow" style="min-width:0">
                <h4 style="overflow-wrap:anywhere">#<?= $r->getId() ?> · <?= e($r->getTypeLabel()) ?> · <?= e($r->getLocation()) ?></h4>
                <small><?= e($r->getClientName()) ?> · <?= e($fmtDate($r->getCreatedAt())) ?><?= $r->getProjectTitle() !== '' ? ' · ' . e($r->getProjectTitle()) : '' ?> · <?= $r->getResponsesCount() ?> response(s)</small>
                <p style="margin:8px 0 0;font-size:13.5px;white-space:pre-line;overflow-wrap:anywhere"><?= e($r->getDescription()) ?></p>
                <?php if ($r->hasPhoto()): ?><a href="<?= e(url('reclamation_photo', ['id' => $r->getId()])) ?>" target="_blank" rel="noopener" style="display:inline-block;margin-top:8px"><img src="<?= e(url('reclamation_photo', ['id' => $r->getId()])) ?>" alt="Photo of the reclamation" style="width:120px;height:80px;object-fit:cover;border-radius:10px;display:block"></a><?php endif; ?>
                <?php foreach ($thread as $resp): $mine = $resp->getAgentId() === $user->getId(); ?>
                  <div style="background:<?= $mine ? '#E9F7F6' : 'var(--sand)' ?>;border-left:3px solid <?= $mine ? 'var(--teal)' : 'var(--line)' ?>;border-radius:12px;padding:9px 12px;font-size:13px;margin-top:8px">
                    <small style="display:block;color:var(--muted);font-weight:600;font-size:11.5px"><?= $mine ? 'You' : e($resp->getAgentName()) ?> · <?= e($fmtDate($resp->getCreatedAt())) ?> <?= date('H:i', strtotime($resp->getCreatedAt())) ?></small>
                    <span style="white-space:pre-line;overflow-wrap:anywhere"><?= e($resp->getMessage()) ?></span>
                    <?php if ($mine && $resp->isEditable()): ?>
                    <div class="flex" style="gap:6px;margin-top:6px">
                      <button type="button" class="btn btn-ghost btn-sm" data-safe-response="<?= e(json_encode(['id' => $resp->getId(), 'message' => $resp->getMessage(), 'reclamation' => $r->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg>Edit</button>
                      <form method="POST" action="<?= e(url('agent_response_delete')) ?>" data-confirm="Your response to reclamation #<?= $r->getId() ?> will be deleted.<?= $r->getResponsesCount() === 1 ? ' It is the only one: the reclamation goes back to Sent.' : '' ?>" data-confirm-title="Delete your response?" data-confirm-ok="Yes, delete" style="margin:0">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $resp->getId() ?>">
                        <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red)"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg>Delete</button>
                      </form>
                    </div>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
              <div class="flex" style="flex-direction:column;align-items:flex-end;gap:8px">
                <span class="badge <?= ReclamationModel::STATUS_BADGES[$r->getStatus()] ?? 'b-gray' ?>"><?= e($r->getStatusLabel()) ?></span>
                <?php if ($r->getStatus() !== 'DONE'): ?><button class="btn btn-module btn-sm" data-open="respond-modal" data-respond="<?= $r->getId() ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-reply"/></svg>Respond</button><?php endif; ?>
              </div>
            </div>
          <?php endforeach; endif; ?>
          </div>
        </div>

        <!-- ===== Tickets (Win Transport) ===== -->
        <div class="tab-panel <?= $tab === 't-tickets' ? 'active' : '' ?>" id="t-tickets">
          <h3 style="font-size:19px">Check a ticket on board</h3>
          <form data-validate data-pending novalidate class="flex wrap" style="align-items:flex-start;gap:10px;margin-bottom:18px">
            <div class="field grow" style="margin:0"><input name="qr_code" class="input" required data-min="6" data-max="64" placeholder="Scan or type the QR code" aria-label="QR code"><span class="err">6 to 64 characters</span></div>
            <button class="btn btn-teal" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Validate</button>
          </form>
          <h4 style="font-size:15px;margin:6px 0 4px">Tickets for today</h4>
          <?php if (!$work['transport']['today']): ?>
            <p class="muted" style="font-size:13.5px;margin:0">No ticket bought for today yet.</p>
          <?php else: foreach ($work['transport']['today'] as $t): ?>
            <div class="list-row m-transport"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-ticket"/></svg></span>
              <div class="grow"><h4><?= e($t['line']) ?> · <?= e($t['departure']) ?> → <?= e($t['arrival']) ?></h4><small><?= e($t['client']) ?> · <?= (int) $t['quantity'] ?> × · <?= e($t['qr_code']) ?></small></div>
              <span class="badge <?= $badge[$t['status']] ?? 'b-gray' ?>"><?= e($label[$t['status']] ?? $t['status']) ?></span>
            </div>
          <?php endforeach; endif; ?>
        </div>

        <!-- ===== Milestones (Win Projects) ===== -->
        <div class="tab-panel <?= $tab === 't-milestones' ? 'active' : '' ?>" id="t-milestones">
          <div class="flex between wrap" style="margin-bottom:10px"><h3 style="font-size:19px;margin:0">Milestones to follow</h3><span class="badge <?= $ms['late'] ? 'b-bad' : 'b-ok' ?>"><?= (int) $ms['late'] ?> late</span></div>
          <?php if (!$ms['upcoming']): ?>
            <div class="empty m-projects" style="--m:var(--c-projects)"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-flag"/></svg></div><h3>No milestone to follow</h3><p>Milestones added to public projects will appear here so you can mark them as done on site.</p></div>
          <?php else: foreach ($ms['upcoming'] as $m): $late = strtotime($m['due_date']) < strtotime('today'); ?>
            <div class="list-row m-projects"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-flag"/></svg></span>
              <div class="grow"><h4><?= e($m['title']) ?></h4><small><?= e($m['project']) ?> · due <?= e($fmtDate($m['due_date'])) ?></small></div>
              <span class="badge <?= $late ? 'b-bad' : 'b-warn' ?>"><?= $late ? 'Late' : 'To do' ?></span>
              <form data-validate data-pending novalidate style="margin:0"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit">Mark as done</button></form>
            </div>
          <?php endforeach; endif; ?>
        </div>

        <!-- ===== Update profile ===== -->
        <div class="tab-panel <?= $tab === 't-profile' ? 'active' : '' ?>" id="t-profile">
          <?php require __DIR__ . '/includes/photo-form.php'; ?>
          <h3 style="font-size:19px">Personal information</h3>
          <form method="POST" action="<?= e(url('profile_update')) ?>" data-validate data-server novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="field<?= $fe('full_name') ?>"><label>Full name <span class="req">*</span></label><input name="full_name" class="input" required data-name data-min="3" data-max="100" value="<?= $val('full_name', $user->getFullName()) ?>"><span class="err">3 to 100 letters</span><?= $fm('full_name') ?></div>
            <div class="grid-2">
              <div class="field<?= $fe('email') ?>"><label>Email <span class="req">*</span></label><input name="email" type="email" class="input" required maxlength="150" value="<?= $val('email', $user->getEmail()) ?>"><span class="err">Valid email required</span><?= $fm('email') ?></div>
              <div class="field<?= $fe('phone') ?>"><label>Phone <span class="req">*</span></label><input name="phone" class="input" required data-type="phone" value="<?= $val('phone', $user->getPhone()) ?>"><span class="err">Valid Tunisian number</span><?= $fm('phone') ?></div>
            </div>
            <div class="field<?= $fe('governorate') ?>"><label>Governorate <span class="req">*</span></label><select name="governorate" class="select" required><?php $gv = $old['governorate'] ?? $user->getGovernorate(); foreach ($governorates as $g): ?><option value="<?= e($g) ?>" <?= $gv === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select><span class="err">Choose your governorate</span><?= $fm('governorate') ?></div>
            <button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save changes</button>
          </form>
        </div>

        <!-- ===== Change password ===== -->
        <div class="tab-panel <?= $tab === 't-security' ? 'active' : '' ?>" id="t-security">
          <h3 style="font-size:19px">Change my password</h3>
          <form method="POST" action="<?= e(url('password_update')) ?>" data-validate data-server novalidate style="max-width:460px">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="field<?= $fe('current_password') ?>"><label>Current password <span class="req">*</span></label><input name="current_password" type="password" class="input" required autocomplete="current-password"><span class="err">Required</span><?= $fm('current_password') ?></div>
            <div class="field<?= $fe('new_password') ?>"><label>New password <span class="req">*</span></label><input name="new_password" type="password" class="input" required data-strong autocomplete="new-password"><span class="err">8+ characters, a letter and a digit</span><?= $fm('new_password') ?></div>
            <div class="field<?= $fe('new_password_confirm') ?>"><label>Confirm the new password <span class="req">*</span></label><input name="new_password_confirm" type="password" class="input" required data-match="new_password" autocomplete="new-password"><span class="err">Passwords don't match</span><?= $fm('new_password_confirm') ?></div>
            <button class="btn btn-teal" type="submit">Update my password</button>
          </form>
        </div>

        <!-- ===== Delete account ===== -->
        <div class="tab-panel <?= $tab === 't-delete' ? 'active' : '' ?>" id="t-delete">
          <h3 style="font-size:19px;color:var(--red)">Delete my account</h3>
          <p class="muted">This permanently deletes your agent account. Your responses stay attached to their reclamations without your name. It cannot be undone.</p>
          <form method="POST" action="<?= e(url('account_delete')) ?>" data-validate data-server data-confirm="Your agent account will be permanently deleted. This cannot be undone." data-confirm-title="Delete your account?" data-confirm-ok="Yes, delete it" novalidate style="max-width:460px">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="field<?= $fe('delete_password') ?>"><label>Confirm with your password <span class="req">*</span></label><input name="delete_password" type="password" class="input" required autocomplete="current-password"><span class="err">Required</span><?= $fm('delete_password') ?></div>
            <button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg>Delete my account</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Respond to a reclamation (Response, entity 2 of Win Safe) -->
<?php
// Win Safe: refill the respond / edit form after a server error ($old['safe_form'] is set by agent_response_save)
$safeOld = !empty($old['safe_form']) ? $old : [];
$safeEdit = (int) ($safeOld['id'] ?? 0) > 0;
$sfe = fn(string $f) => $safeOld && isset($errors[$f]) ? ' has-error' : '';
$sfm = fn(string $f) => $safeOld && isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
?>
<div class="modal" id="respond-modal" aria-hidden="true" data-reopen="<?= $safeOld && !$safeEdit ? '1' : '' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(560px,100%)">
    <div class="modal-head"><h3>Respond to reclamation <span id="respond-ref"><?= $safeOld && !$safeEdit ? '#' . (int) ($safeOld['reclamation_id'] ?? 0) : '' ?></span></h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('agent_response_save')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="reclamation_id" value="<?= $safeOld && !$safeEdit ? (int) ($safeOld['reclamation_id'] ?? 0) : '' ?>">
      <div class="modal-body">
        <?php if ($safeOld && !$safeEdit && !empty($errors['form'] ?? $errors['reclamation_id'] ?? '')): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form'] ?? $errors['reclamation_id']) ?></span></div><?php endif; ?>
        <div class="field<?= $safeEdit ? '' : $sfe('status') ?>"><label>New status <span class="req">*</span></label><select name="status" class="select" required><?php foreach (ResponseController::NEXT_STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= ($safeOld['status'] ?? 'ONGOING') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><span class="err">Choose a status</span><small class="muted">The first response always opens the case (In progress). Choose Done when the problem is solved.</small><?= $safeEdit ? '' : $sfm('status') ?></div>
        <div class="field<?= $safeEdit ? '' : $sfe('message') ?>"><label>Message to the citizen <span class="req">*</span></label><textarea name="message" class="textarea" rows="4" required data-min="<?= ResponseController::MSG_MIN ?>" data-max="<?= ResponseController::MSG_MAX ?>" maxlength="<?= ResponseController::MSG_MAX ?>"><?= $safeOld && !$safeEdit ? e($safeOld['message'] ?? '') : '' ?></textarea><span class="err"><?= ResponseController::MSG_MIN ?> to <?= ResponseController::MSG_MAX ?> characters</span><?= $safeEdit ? '' : $sfm('message') ?></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg>Send the response</button></div>
    </form>
  </div>
</div>

<!-- Edit my response (Update of entity 2) -->
<div class="modal" id="response-edit-modal" aria-hidden="true" data-reopen="<?= $safeEdit ? '1' : '' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(560px,100%)">
    <div class="modal-head"><h3>Edit my response <span data-safe-resp-ref><?= $safeEdit ? '#' . (int) $safeOld['id'] : '' ?></span></h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('agent_response_save')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $safeEdit ? (int) $safeOld['id'] : '' ?>">
      <div class="modal-body">
        <?php if ($safeEdit && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="field<?= $safeEdit ? $sfe('message') : '' ?>"><label>Message to the citizen <span class="req">*</span></label><textarea name="message" class="textarea" rows="5" required data-min="<?= ResponseController::MSG_MIN ?>" data-max="<?= ResponseController::MSG_MAX ?>" maxlength="<?= ResponseController::MSG_MAX ?>"><?= $safeEdit ? e($safeOld['message'] ?? '') : '' ?></textarea><span class="err"><?= ResponseController::MSG_MIN ?> to <?= ResponseController::MSG_MAX ?> characters</span><?= $safeEdit ? $sfm('message') : '' ?></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save my response</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/safe.js?v=<?= filemtime(__DIR__ . '/../js/safe.js') ?>"></script>
</body>
</html>
