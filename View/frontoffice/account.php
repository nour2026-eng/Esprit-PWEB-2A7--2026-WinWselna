<?php
/**
 * View/account.php — client space: Read / Update / Delete of one's own account + own activity.
 * Expects: $user (UserModel), $activity (array), $errors (array), $old (array), $openTab (string),
 *          $csrfToken (string), $governorates (array)
 */
$page = 'account'; $title = 'My space';
$errors = $errors ?? []; $old = $old ?? [];
$val = fn(string $f, string $current) => e(array_key_exists($f, $old) ? $old[$f] : $current);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$tab = ['profile_update' => 't-profile', 'password_update' => 't-security', 'account_delete' => 't-delete', 'job_application' => 't-activity'][$openTab] ?? 't-profile';
$badge = ['SENT' => 'b-info', 'ONGOING' => 'b-warn', 'DONE' => 'b-ok', 'VALID' => 'b-ok', 'USED' => 'b-gray', 'CANCELED' => 'b-bad',
          'ACTIVE' => 'b-ok', 'WAITLIST' => 'b-warn', 'OK' => 'b-ok', 'REFUSED' => 'b-bad'];
$fmtDate = fn($d) => $d ? date('d M Y', strtotime((string) $d)) : '—';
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
  <div class="with-aside space-layout">
    <aside class="aside-sticky">
      <div class="card profile-card">
        <?= avatar($user->getId(), $user->getImage(), $user->getInitials()) ?>
        <h3 style="margin:0"><?= e($user->getFullName()) ?></h3>
        <small class="muted"><?= e($user->getEmail()) ?></small>
        <div style="margin-top:10px" class="flex wrap" ><span class="badge b-info" style="margin:auto">Client<?= $user->isVerified() ? ' · verified' : '' ?></span></div>
        <div class="mini-stat">
          <div><b><?= count($activity['reclamations']) ?></b><span>reclamations</span></div>
          <div><b><?= count($activity['tickets']) ?></b><span>tickets</span></div>
          <div><b><?= count($activity['participations']) ?></b><span>events</span></div>
          <div><b><?= count($activity['applications']) ?></b><span>applications</span></div>
        </div>
        <p class="muted" style="font-size:12.5px;margin:14px 0 0">Member since <?= e($fmtDate($user->getCreatedAt())) ?><br><?= e($user->getGovernorate()) ?> · <?= e($user->getPhone()) ?></p>
        <a href="<?= e(url('logout')) ?>" class="btn btn-ghost btn-sm" style="margin-top:12px;width:100%"><img class="ico ico-sm" src="img/ico/logout.svg" alt="">Log out</a>
      </div>
    </aside>

    <div>
      <div class="hi3d"><div><span class="kicker">My space</span>
      <h1>Hello <?= e(explode(' ', $user->getFullName())[0]) ?>, here is where everything is at.</h1></div><div class="hi3d-s" aria-hidden="true"><i class="paint p-blob"></i><canvas class="flag3d"></canvas><span class="am3"><img src="img/am3.webp" alt=""></span></div></div>

      <div class="tabs tabs-wrap" data-tabs style="margin-bottom:18px">
        <?php foreach (['t-activity' => 'My activity', 't-points' => 'Points and badges', 't-profile' => 'Profile', 't-security' => 'Password', 't-delete' => 'Delete account'] as $id => $label): ?>
          <button class="tab <?= $tab === $id ? 'active' : '' ?>" data-tab="<?= $id ?>"><?= $label ?></button>
        <?php endforeach; ?>
      </div>

      <div class="card card-pad">
        <!-- ===== Win Event: points, badges, history (A5.6) ===== -->
        <div class="tab-panel m-event" id="t-points">
          <div class="pt-total"><b><?= $eventPoints['total'] ?></b><span>points</span><a class="link-arrow" style="margin-inline-start:auto;font-size:13.5px" href="<?= e(url('leaderboard')) ?>">See the leaderboard <svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></a></div>
          <h4 style="font-size:15px;margin:6px 0 10px">My badges</h4>
          <div class="pt-badges">
            <?php foreach ($eventPoints['badges'] as $b): ?>
            <div class="pt-badge<?= $b['earned_at'] ? '' : ' is-off' ?>"><i aria-hidden="true"><?= e($b['icon']) ?></i><b><?= e($b['name']) ?></b><span><?= e($b['description']) ?></span><br><small><?= $b['earned_at'] ? e($fmtDate($b['earned_at'])) : $b['progress'] . ' / ' . $b['threshold'] ?></small></div>
            <?php endforeach; ?>
          </div>
          <h4 style="font-size:15px;margin:6px 0 4px">History</h4>
          <?php foreach ($eventPoints['history'] as $h): ?>
          <div class="list-row"><span class="pt-n<?= $h['points'] < 0 ? ' is-minus' : '' ?>"><?= $h['points'] > 0 ? '+' . $h['points'] : ($h['points'] < 0 ? '−' . -$h['points'] : '0') ?></span><div class="grow"><h4><?= e(PointsController::ACTIONS[$h['action']][1]) ?></h4><small><bdi data-mt><?= e($h['label']) ?></bdi></small></div><small><?= e($fmtDate($h['created_at'])) ?></small></div>
          <?php endforeach; ?>
          <?php if (!$eventPoints['history']): ?><p class="muted" style="font-size:13.5px">No points yet: attend an event or propose one. <a href="<?= e(url('events')) ?>" style="color:var(--flag-t);font-weight:600">See the events</a></p><?php endif; ?>
        </div>

        <!-- ===== My activity (read from the database) ===== -->
        <div class="tab-panel <?= $tab === 't-activity' ? 'active' : '' ?>" id="t-activity">
          <?php
          $sections = [
            ['Reclamations', 'safe', 'm-safe', $activity['reclamations'], fn($r) => [ucfirst(strtolower($r['type'])) . ' · ' . $r['location'], '#' . $r['id'] . ' · ' . $fmtDate($r['created_at']), $r['status']], 'reclamations'],
            ['Tickets', 'ticket', 'm-transport', $activity['tickets'], fn($r) => [$r['line'] . ' · ' . $r['departure'] . ' → ' . $r['arrival'], $fmtDate($r['travel_date']) . ' · ' . $r['quantity'] . ' × · ' . $r['total_price'] . ' TND', $r['status']], 'transport'],
            ['Event registrations', 'event', 'm-event', $activity['participations'], fn($r) => [$r['title'], $fmtDate($r['event_date']) . ' · ' . $r['place'], $r['status']], 'events'],
          ];
          foreach ($sections as [$label, $icon, $mod, $rows, $map, $route]): ?>
            <h4 style="font-size:15px;margin:6px 0 4px"><?= $label ?></h4>
            <?php if (!$rows): ?>
              <p class="muted" style="font-size:13.5px;margin:0 0 14px">Nothing yet. <a href="<?= e(url($route)) ?>" style="color:var(--flag-t);font-weight:600">Open the module →</a></p>
            <?php else: foreach ($rows as $r): [$h, $s, $st] = $map($r); ?>
              <div class="list-row <?= $mod ?>"><span class="m-ico"><?= ico($icon, 'ico') ?></span><div class="grow"><h4><?= e($h) ?></h4><small><?= e($s) ?></small></div><span class="badge <?= $badge[$st] ?? 'b-gray' ?>"><?= e(ucfirst(strtolower($st))) ?></span></div>
            <?php endforeach; endif; ?>
          <?php endforeach; ?>

          <!-- Win Jobs: my applications (CV link; edit / cancel while "Sent") -->
          <h4 style="font-size:15px;margin:6px 0 4px">Job applications</h4>
          <?php if (!$myApplications): ?>
            <p class="muted" style="font-size:13.5px;margin:0 0 14px">Nothing yet. <a href="<?= e(url('jobs')) ?>" style="color:var(--flag-t);font-weight:600">Open the module →</a></p>
          <?php else: foreach ($myApplications as $app): ?>
            <div class="list-row m-jobs"><span class="m-ico"><img class="ico" src="img/ico/jobs.svg" alt=""></span>
              <div class="grow"><h4><a href="<?= e(url('job', ['id' => $app->getJobOfferId()])) ?>"><bdi data-mt><?= e($app->getOfferTitle()) ?></bdi></a> · <bdi data-mt><?= e($app->getProjectTitle()) ?></bdi></h4>
                <small>Applied <?= e($fmtDate($app->getAppliedAt())) ?> · <a href="<?= e(url('job_cv', ['id' => $app->getId()])) ?>" target="_blank" rel="noopener" style="color:var(--flag-t);font-weight:600">View my CV</a></small></div>
              <span class="badge <?= $app->getStatusBadge() ?>"><?= e($app->getStatusLabel()) ?></span>
              <?php if ($app->isEditable()): ?>
                <button class="btn btn-ghost btn-sm" type="button" data-open="app-modal-<?= $app->getId() ?>"><img class="ico ico-sm" src="img/ico/edit.svg" alt="">Edit</button>
                <form method="POST" action="<?= e(url('job_application_cancel')) ?>" data-confirm="Your application to &quot;<?= e($app->getOfferTitle()) ?>&quot; and your CV will be deleted." data-confirm-title="Cancel this application?" data-confirm-ok="Yes, cancel it">
                  <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                  <input type="hidden" name="id" value="<?= $app->getId() ?>">
                  <button class="btn btn-ghost btn-sm" type="submit"><img class="ico ico-sm" src="img/ico/trash.svg" alt="">Cancel</button>
                </form>
              <?php endif; ?>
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
            <button class="btn btn-primary" type="submit"><img class="ico ico-sm" src="img/ico/check.svg" alt="">Save changes</button>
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
          <h3 style="font-size:19px;color:var(--red-t)">Delete my account</h3>
          <p class="muted">This permanently deletes your account and everything linked to it (reclamations, tickets, registrations, applications). It cannot be undone.</p>
          <form method="POST" action="<?= e(url('account_delete')) ?>" data-validate data-server data-confirm="Your account and everything linked to it will be permanently deleted. This cannot be undone." data-confirm-title="Delete your account?" data-confirm-ok="Yes, delete it" novalidate style="max-width:460px">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="field<?= $fe('delete_password') ?>"><label>Confirm with your password <span class="req">*</span></label><input name="delete_password" type="password" class="input" required autocomplete="current-password"><span class="err">Required</span><?= $fm('delete_password') ?></div>
            <button class="btn btn-primary" type="submit"><img class="ico ico-sm" src="img/ico/trash.svg" alt="">Delete my account</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>

<!-- Win Jobs: edit one of my applications (motivation + optional new CV), only while "Sent" -->
<?php foreach ($myApplications as $app): if (!$app->isEditable()) continue; $reopenApp = ($openApp ?? 0) === $app->getId(); ?>
<div class="modal" id="app-modal-<?= $app->getId() ?>" aria-hidden="true" data-reopen="<?= $reopenApp ? '1' : '' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(560px,100%)">
    <div class="modal-head"><h3>Edit my application · <bdi data-mt><?= e($app->getOfferTitle()) ?></bdi></h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" enctype="multipart/form-data" action="<?= e(url('job_application_update', ['id' => $app->getId()])) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $app->getId() ?>">
      <div class="modal-body">
        <?php if ($reopenApp && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="field<?= $reopenApp ? $fe('cv') : '' ?>"><label>New CV (PDF, 2 MB max)</label>
          <div class="dropzone"><input type="file" name="cv" accept="application/pdf,.pdf" data-pdf><img class="ico" src="img/ico/upload.svg" alt=""><div><b>Choose a new CV</b> or drop it here</div><div class="dz-name" style="color:var(--flag-t);font-weight:600"></div></div>
          <small class="muted">Leave empty to keep your current CV.</small>
          <span class="err">Your CV must be a PDF of 2 MB maximum.</span><?= $reopenApp ? $fm('cv') : '' ?></div>
        <div class="field<?= $reopenApp ? $fe('motivation') : '' ?>"><label>Motivation <span class="req">*</span></label><textarea name="motivation" class="textarea" required data-min="20" data-max="2000" maxlength="2000" data-counter><?= e($reopenApp && isset($old['motivation']) ? $old['motivation'] : $app->getMotivation()) ?></textarea><span class="err">Motivation: 20 to 2000 characters.</span><?= $reopenApp ? $fm('motivation') : '' ?></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Close</button><button class="btn btn-primary" type="submit"><img class="ico ico-sm" src="img/ico/check.svg" alt="">Save</button></div>
    </form>
  </div>
</div>
<?php endforeach; ?>

<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/jobs.js?v=<?= filemtime(__DIR__ . '/../js/jobs.js') ?>"></script>
</body>
</html>
