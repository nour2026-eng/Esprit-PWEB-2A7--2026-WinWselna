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

    <div>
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
          <?php if (!$work['safe']['queue']): ?>
            <div class="empty m-safe" style="--m:var(--c-safe)"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg></div><h3>No reclamation to process</h3><p>New reclamations sent by citizens will appear here. Open one to answer it and update its status.</p></div>
          <?php else: foreach ($work['safe']['queue'] as $r): ?>
            <div class="list-row m-safe"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg></span>
              <div class="grow"><h4>#<?= (int) $r['id'] ?> · <?= e(ucfirst(strtolower($r['type']))) ?> · <?= e($r['location']) ?></h4><small><?= e($r['client']) ?> · <?= e($fmtDate($r['created_at'])) ?> · <?= (int) $r['responses'] ?> response(s)</small></div>
              <span class="badge <?= $badge[$r['status']] ?? 'b-gray' ?>"><?= e($label[$r['status']] ?? $r['status']) ?></span>
              <button class="btn btn-module btn-sm" data-open="respond-modal" data-respond="<?= (int) $r['id'] ?>">Respond</button>
            </div>
          <?php endforeach; endif; ?>
        </div>

        <!-- ===== Tickets (Win Transport) ===== -->
        <div class="tab-panel <?= $tab === 't-tickets' ? 'active' : '' ?>" id="t-tickets">
          <h3 style="font-size:19px">Check a ticket on board</h3>
          <!-- Win Transport: real check (TicketController::checkQr) — exists, valid, for today, line not suspended → USED -->
          <form method="POST" action="<?= e(url('agent_ticket_check')) ?>" data-validate data-server novalidate class="flex wrap" style="align-items:flex-start;gap:10px;margin-bottom:8px">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="field grow<?= $fe('qr_code') ?>" style="margin:0"><input name="qr_code" class="input" required data-qr maxlength="20" autocomplete="off" placeholder="Scan or type the QR code, e.g. WW-3F9A1C7B20" aria-label="QR code" value="<?= e($old['qr_code'] ?? '') ?>"><span class="err">Format: WW- followed by 10 characters (0-9, A-F)</span><?= $fm('qr_code') ?></div>
            <button class="btn btn-teal" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Validate</button>
          </form>
          <p class="muted" style="font-size:12.5px;margin:0 0 18px">The ticket must be valid, for today, on a line that is not suspended. It then becomes "used" and can never be used again.</p>
          <h4 style="font-size:15px;margin:6px 0 4px">Tickets for today</h4>
          <?php if (!$work['transport']['today']): ?>
            <p class="muted" style="font-size:13.5px;margin:0">No ticket bought for today yet.</p>
          <?php else: foreach ($work['transport']['today'] as $t): ?>
            <div class="list-row m-transport"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-ticket"/></svg></span>
              <div class="grow"><h4><?= e($t['line']) ?> · <?= e($t['departure']) ?> → <?= e($t['arrival']) ?></h4><small><?= e($t['client']) ?> · <?= (int) $t['quantity'] ?> × · <?= e($t['qr_code']) ?></small></div>
              <span class="badge <?= $badge[$t['status']] ?? 'b-gray' ?>"><?= e($label[$t['status']] ?? $t['status']) ?></span>
              <?php if ($t['status'] === 'VALID'): ?>
              <form method="POST" action="<?= e(url('agent_ticket_check')) ?>" style="margin:0" data-confirm="Mark ticket <?= e($t['qr_code']) ?> (<?= (int) $t['quantity'] ?> passenger(s), <?= e($t['line']) ?>) as used?" data-confirm-title="Check this ticket?" data-confirm-ok="Yes, validate" data-confirm-safe>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="qr_code" value="<?= e($t['qr_code']) ?>">
                <button class="btn btn-module btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Validate</button>
              </form>
              <?php endif; ?>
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
<div class="modal" id="respond-modal" aria-hidden="true">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(560px,100%)">
    <div class="modal-head"><h3>Respond to reclamation <span id="respond-ref"></span></h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form data-validate data-pending novalidate>
      <input type="hidden" name="reclamation_id" value="">
      <div class="modal-body">
        <div class="field"><label>New status <span class="req">*</span></label><select name="status" class="select" required><option value="">Choose…</option><option value="ONGOING">In progress</option><option value="DONE">Done</option></select><span class="err">Choose a status</span></div>
        <div class="field"><label>Message to the citizen <span class="req">*</span></label><textarea name="message" class="textarea" rows="4" required data-min="10" data-max="1000"></textarea><span class="err">10 to 1000 characters</span></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Send the response</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/transport.js?v=<?= filemtime(__DIR__ . '/../js/transport.js') ?>"></script>
</body>
</html>
