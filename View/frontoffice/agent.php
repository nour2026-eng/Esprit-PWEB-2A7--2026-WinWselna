<?php
/**
 * View/frontoffice/agent.php — agent space (AGENT only), on the website.
 * The agent's work: answer reclamations (Win Safe), check tickets on board (Win Transport),
 * follow project milestones (Win Projects) + Read / Update / Delete of his own account.
 * Expects: $user (UserModel), $work (array, StatsController::agentSpace), $errors, $old, $openTab,
 *          $csrfToken, $governorates, $sosAlerts + $sosSig (Win Safe SOS: live alerts, includes/sos-panel.php)
 * Lists are read from the database. Actions of modules not connected yet say so honestly (data-pending).
 */
$page = 'agent'; $title = 'Agent space';
$errors = $errors ?? []; $old = $old ?? [];
$val = fn(string $f, string $current) => e(array_key_exists($f, $old) ? $old[$f] : $current);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$tab = ['profile_update' => 't-profile', 'password_update' => 't-security', 'account_delete' => 't-delete', 'agent_news' => 't-news', 'agent_ticket_check' => 't-tickets', 'sos_take' => 't-reclamations'][$openTab] ?? 't-overview';
// Win Safe SOS: an alert nobody handles yet opens the Reclamations tab directly
$sosAlerts = $sosAlerts ?? []; $sosViewer = 'AGENT';
$sosWaiting = count(array_filter($sosAlerts, fn($a) => !$a['handled_by'] && !$a['safe_at']));
if ($tab === 't-overview' && $openTab === '' && $sosWaiting) { $tab = 't-reclamations'; }
// Win News drafts: a failed save re-opens the form with its values and the server errors
$newsDrafts = $newsDrafts ?? []; $newsCategories = $newsCategories ?? []; $newsProjects = $newsProjects ?? [];
$newsReopen = $openTab === 'agent_news' && $errors && !isset($old['delete']);
$no = fn(string $f) => e($newsReopen ? ($old[$f] ?? '') : '');
$badge = ['SENT' => 'b-info', 'ONGOING' => 'b-warn', 'DONE' => 'b-ok', 'VALID' => 'b-ok', 'USED' => 'b-gray', 'CANCELED' => 'b-bad'];
$label = ['SENT' => 'Sent', 'ONGOING' => 'In progress', 'DONE' => 'Done', 'VALID' => 'Valid', 'USED' => 'Used', 'CANCELED' => 'Canceled'];
$fmtDate = fn($d) => $d ? date('d M Y', strtotime((string) $d)) : '—';
$rs = $work['safe']['byStatus']; $ts = $work['transport']['byStatus']; $ms = $work['projects'];
$toProcess = $rs['SENT'] + $rs['ONGOING'];
$tabs = ['t-overview' => 'Overview', 't-reclamations' => 'Reclamations', 't-tickets' => 'Tickets', 't-milestones' => 'Milestones',
         't-news' => 'News & community', 't-profile' => 'Profile', 't-security' => 'Password', 't-delete' => 'Delete account'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
<link rel="stylesheet" href="css/news.css?v=<?= filemtime(__DIR__ . '/../css/news.css') ?>">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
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

      <div class="tabs tabs-wrap" data-tabs style="margin-bottom:18px">
        <?php foreach ($tabs as $id => $text): ?>
          <button class="tab <?= $tab === $id ? 'active' : '' ?>" data-tab="<?= $id ?>"><?= e($text) ?></button>
        <?php endforeach; ?>
      </div>

      <div class="card card-pad">
        <!-- ===== Overview (figures from the database) ===== -->
        <div class="tab-panel <?= $tab === 't-overview' ? 'active' : '' ?>" id="t-overview">
          <h3 style="font-size:19px">My work at a glance</h3>
          <div class="list-row m-safe"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-safe"/></svg></span><div class="grow"><h4>Win Safe · reclamations</h4><small><?= (int) $rs['SENT'] ?> sent · <?= (int) $rs['ONGOING'] ?> in progress · <?= (int) $rs['DONE'] ?> done</small></div><button class="btn btn-ghost btn-sm" data-goto="t-reclamations">Open</button></div>
          <div class="list-row m-transport"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-ticket"/></svg></span><div class="grow"><h4>Win Transport · tickets</h4><small><?= (int) $ts['VALID'] ?> valid · <?= (int) $ts['USED'] ?> used · <?= (int) $ts['CANCELED'] ?> canceled</small></div><button class="btn btn-ghost btn-sm" data-goto="t-tickets">Open</button></div>
          <div class="list-row m-projects"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-flag"/></svg></span><div class="grow"><h4>Win Projects · milestones</h4><small><?= (int) $ms['done'] ?> / <?= (int) $ms['total'] ?> done · <?= (int) $ms['late'] ?> late</small></div><button class="btn btn-ghost btn-sm" data-goto="t-milestones">Open</button></div>
          <div class="list-row m-news"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></span><div class="grow"><h4>Win News · community and drafts</h4><small><?= count($newsDrafts) ?> draft<?= count($newsDrafts) === 1 ? '' : 's' ?> waiting for publication by an administrator · <?= count($communityQueue['posts']) + count($communityQueue['comments']) ?> to review in the community</small></div><button class="btn btn-ghost btn-sm" data-goto="t-news">Open</button></div>
          <p class="muted" style="font-size:13px;margin:14px 0 0">Live figures from the database. Users, events and jobs are managed by the administrators; you propose news drafts, they publish them.</p>
        </div>

        <!-- ===== Reclamations to process (Win Safe) ===== -->
        <div class="tab-panel <?= $tab === 't-reclamations' ? 'active' : '' ?>" id="t-reclamations">
          <!-- Win Safe SOS: live alerts (position, numbers to call, nearest help) -->
          <?php require __DIR__ . '/includes/sos-panel.php'; ?>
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
            <div class="list-row m-safe" style="align-items:flex-start;flex-wrap:wrap<?= $r->isUrgent() ? ';border-inline-start:3px solid var(--red)' : '' ?>"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-<?= $r->getType() === 'SOS' ? 'sos' : 'safe' ?>"/></svg></span>
              <div class="grow" style="min-width:0">
                <h4 style="overflow-wrap:anywhere">#<?= $r->getId() ?> · <?= e($r->getTypeLabel()) ?> · <?= e($r->getLocation()) ?></h4>
                <small><?= e($r->getClientName()) ?> · <?= e($fmtDate($r->getCreatedAt())) ?><?= $r->getProjectTitle() !== '' ? ' · ' . e($r->getProjectTitle()) : '' ?> · <?= $r->getResponsesCount() ?> response(s)</small>
                <p style="margin:8px 0 0;font-size:13.5px;white-space:pre-line;overflow-wrap:anywhere"><?= e($r->getDescription()) ?></p>
                <?php if ($r->hasPhoto()): ?><a href="<?= e(url('reclamation_photo', ['id' => $r->getId()])) ?>" target="_blank" rel="noopener" style="display:inline-block;margin-top:8px"><img src="<?= e(url('reclamation_photo', ['id' => $r->getId()])) ?>" alt="Photo of the reclamation" style="width:120px;height:80px;object-fit:cover;border-radius:10px;display:block"></a><?php endif; ?>
                <?php foreach ($thread as $resp): $mine = $resp->getAgentId() === $user->getId(); ?>
                  <div style="background:<?= $mine ? '#E9F7F6' : 'var(--sand)' ?>;border-inline-start:3px solid <?= $mine ? 'var(--teal)' : 'var(--line)' ?>;border-radius:12px;padding:9px 12px;font-size:13px;margin-top:8px">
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
        <div class="tab-panel m-transport <?= $tab === 't-tickets' ? 'active' : '' ?>" id="t-tickets" data-scan-scope>
          <h3 style="font-size:19px">Check a ticket on board</h3>
          <!-- Win Transport: scan the QR code of the client's ticket with the camera (shared scanner, common.js):
               the code is written in the form below and sent → same server check as typing it -->
          <!-- the camera stays off (box hidden) until the agent presses the button -->
          <button class="btn btn-module scan-cta" type="button" data-scan-start><svg class="ico"><use href="img/icons.svg#i-qr"/></svg>Scan a ticket with the camera</button>
          <div class="qr-scanner" data-qr-scanner hidden>
            <video playsinline muted aria-label="Camera"></video>
            <div class="qr-frame" aria-hidden="true"></div>
            <div class="qr-idle"><svg class="ico"><use href="img/icons.svg#i-qr"/></svg><span>Starting the camera…</span></div>
          </div>
          <div class="flex wrap" style="justify-content:space-between;align-items:center;gap:10px;margin:10px 0 14px">
            <small class="muted" data-scan-status>Hold the code 15–20 cm from the camera, screen brightness up. Or type the code printed under it.</small>
            <span class="flex wrap" style="gap:8px">
              <!-- a photo / screenshot of the QR code: read without the camera -->
              <label class="btn btn-ghost btn-sm"><input type="file" accept="image/*" data-scan-file hidden><svg class="ico ico-sm"><use href="img/icons.svg#i-qr"/></svg>Read a photo of the code</label>
              <button class="btn btn-ghost btn-sm" type="button" data-scan-stop hidden><svg class="ico ico-sm"><use href="img/icons.svg#i-close"/></svg>Stop the camera</button>
            </span>
          </div>
          <!-- Win Transport: real check (TicketController::checkQr) — exists, valid, for today, line not suspended → USED -->
          <form method="POST" action="<?= e(url('agent_ticket_check')) ?>" data-validate data-server novalidate data-scan-form data-scan-field="qr_code" data-scan-param="ticket" class="flex wrap" style="align-items:flex-start;gap:10px;margin-bottom:8px">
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
              <form method="POST" action="<?= e(url('agent_milestone_done')) ?>" data-confirm="&quot;<?= e($m['title']) ?>&quot; will be marked as done and the progress of <?= e($m['project']) ?> will be updated." data-confirm-title="Mark this milestone as done?" data-confirm-ok="Yes, it's done" data-confirm-safe style="margin:0"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Mark as done</button></form>
            </div>
          <?php endforeach; endif; ?>
        </div>

        <!-- ===== News drafts (Win News): agents write drafts, administrators publish them ===== -->
        <div class="tab-panel <?= $tab === 't-news' ? 'active' : '' ?>" id="t-news">
          <!-- community posts of the citizens: approve / refuse (includes/community-panel.php) -->
          <h3 style="font-size:19px">Community posts to review</h3>
          <?php require __DIR__ . '/includes/community-panel.php'; ?>
          <div class="flex between wrap" style="margin-bottom:10px;gap:10px">
            <h3 style="font-size:19px;margin:0">News drafts</h3>
            <button class="btn btn-module btn-sm m-news" type="button" data-draft-add<?= $newsCategories ? '' : ' disabled title="No category yet: ask an administrator to create one"' ?>><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Write a draft</button>
          </div>
          <p class="muted" style="font-size:13.5px;margin:0 0 12px">Report what is happening on the ground. Your article is saved as a <b>draft</b>: an administrator reviews it and publishes it on Win News. Once published, it can no longer be changed here.</p>
          <?php if (!$newsDrafts): ?>
            <div class="empty m-news"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></div><h3>No draft waiting</h3><p>Click "Write a draft" to propose a news article to the administrators.</p></div>
          <?php else: foreach ($newsDrafts as $d):
            $row = ['id' => $d->getId(), 'title' => $d->getTitle(), 'content' => $d->getContent(), 'category_id' => $d->getCategoryId(), 'project_id' => $d->getProjectId() ?? '']; ?>
            <div class="list-row m-news"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></span>
              <div class="grow"><h4><?= e($d->getTitle()) ?></h4><small><?= e($d->getCategoryName()) ?><?= $d->getProjectTitle() !== null ? ' · ' . e($d->getProjectTitle()) : '' ?> · written <?= e($fmtDate($d->getCreatedAt())) ?> · <?= $d->getReadingMinutes() ?> min read</small></div>
              <span class="badge b-gray">Draft</span>
              <button class="btn btn-ghost btn-sm" type="button" data-draft-edit="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg>Edit</button>
              <form method="POST" action="<?= e(url('agent_article_delete')) ?>" data-confirm="The draft &quot;<?= e($d->getTitle()) ?>&quot; and its image will be permanently deleted." data-confirm-title="Delete this draft?" data-confirm-ok="Yes, delete" style="margin:0"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $d->getId() ?>"><button class="btn btn-ghost btn-sm" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button></form>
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

<!-- Write / edit a news draft (Win News, entity 2) — always saved as a DRAFT by the server -->
<div class="modal" id="draft-modal" aria-hidden="true" data-reopen="<?= $newsReopen ? '1' : '' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(680px,100%)">
    <div class="modal-head"><h3 data-draft-title><?= $newsReopen && (int) ($old['id'] ?? 0) > 0 ? 'Edit draft #' . (int) $old['id'] : 'Write a draft' ?></h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('agent_article_save')) ?>" enctype="multipart/form-data" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $newsReopen && (int) ($old['id'] ?? 0) > 0 ? (int) $old['id'] : '' ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) PHOTO_MAX_BYTES ?>">
      <div class="modal-body">
        <?php if ($newsReopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="field<?= $newsReopen ? $fe('title') : '' ?>"><label>Title <span class="req">*</span></label><input name="title" class="input" required data-min="5" data-max="180" maxlength="180" placeholder="e.g. Water cut planned on Avenue Habib Bourguiba" value="<?= $no('title') ?>"><span class="err">5 to 180 characters</span><?= $newsReopen ? $fm('title') : '' ?></div>
        <div class="grid-2">
          <div class="field<?= $newsReopen ? $fe('category_id') : '' ?>"><label>Category <span class="req">*</span></label><select name="category_id" class="select" required><option value="">Choose…</option><?php foreach ($newsCategories as $co): ?><option value="<?= (int) $co['id'] ?>" <?= $newsReopen && (string) ($old['category_id'] ?? '') === (string) $co['id'] ? 'selected' : '' ?>><?= e($co['name']) ?></option><?php endforeach; ?></select><span class="err">Choose a category</span><?= $newsReopen ? $fm('category_id') : '' ?></div>
          <div class="field<?= $newsReopen ? $fe('project_id') : '' ?>"><label>Linked project</label><select name="project_id" class="select"><option value="">None</option><?php foreach ($newsProjects as $po): ?><option value="<?= (int) $po['id'] ?>" <?= $newsReopen && (string) ($old['project_id'] ?? '') === (string) $po['id'] ? 'selected' : '' ?>><?= e($po['title']) ?></option><?php endforeach; ?></select><span class="err">Choose a project from the list</span><?= $newsReopen ? $fm('project_id') : '' ?></div>
        </div>
        <div class="field<?= $newsReopen ? $fe('content') : '' ?>"><label>Content <span class="req">*</span></label><textarea name="content" class="textarea" rows="7" required data-min="50" data-max="20000" maxlength="20000" placeholder="What happened, where, when, what changes for citizens…"><?= $no('content') ?></textarea><span class="err">50 to 20 000 characters</span><?= $newsReopen ? $fm('content') : '' ?></div>
        <div class="field<?= $newsReopen ? $fe('image') : '' ?>"><label>Image <small class="muted">(optional · JPG, PNG or WEBP · 2 MB max · at least 300 × 150 px)</small></label><input name="image" type="file" class="input" accept="image/jpeg,image/png,image/webp" data-max-mb="2"><span class="err">JPG, PNG or WEBP of 2 MB maximum</span><small class="muted" data-draft-edit-only hidden>Leave empty to keep the current image.</small><?= $newsReopen ? $fm('image') : '' ?></div>
        <div class="field" data-draft-edit-only hidden><label class="check"><input type="checkbox" name="remove_image" value="1">Remove the current image</label></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save the draft</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
<!-- map of the SOS alerts: Leaflet 1.9.4 (before js/sos-staff.js, loaded by scripts.php) -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/news.js?v=<?= filemtime(__DIR__ . '/../js/news.js') ?>"></script>
<script src="js/safe.js?v=<?= filemtime(__DIR__ . '/../js/safe.js') ?>"></script>
<script src="js/transport.js?v=<?= filemtime(__DIR__ . '/../js/transport.js') ?>"></script>
<!-- QR decoder for the camera scanner of the Tickets tab (browsers without BarcodeDetector), Apache-2.0 -->
<script src="lib/jsQR.js?v=<?= filemtime(__DIR__ . '/../lib/jsQR.js') ?>"></script>
</body>
</html>
