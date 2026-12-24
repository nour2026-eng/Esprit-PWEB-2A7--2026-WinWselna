<?php
/**
 * View/backoffice/statistics.php — Win Event statistics dashboard (A13), ADMIN only.
 * Every figure is counted in PLACES (a citizen + his guests), from the database (EventController::getDashboard).
 * Colours (validated for colour-blind readers): registrations #7B5CFF · present #13A89E · cancellations #E4572E · waiting #D99A00.
 * Also: events per governorate (A1.6), best citizens (A5.6), use of the 3am Win assistant (A6.9).
 * Expects: $topCitizens, $chatStats, $dash (array kpis / monthly / top / split / byType / reminders), $csrfToken
 */
$k = $dash['kpis'];
$mo = $dash['monthly'];
$colors = ['reg' => '#7B5CFF', 'present' => '#13A89E', 'cancel' => '#E4572E', 'wait' => '#D99A00'];
[$sTaken, $sWait, $sCanceled] = $dash['split'];
$splitTotal = max(1, $sTaken + $sWait + $sCanceled);
$pct = fn($a) => (int) round($a / $splitTotal * 100);
$page = 'event-stats'; $title = 'Event statistics';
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
<main class="content m-event">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Event</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Statistics</span></div>
      <h1><span class="m-dot"></span>Event statistics</h1>
      <p>Live figures from the database, counted in places (a citizen and his guests) · <?= e(date('l d F Y')) ?></p>
    </div>
    <form method="POST" action="<?= e(url('admin_reminders_send')) ?>">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <button class="btn btn-primary" type="submit" title="Reminders are also sent automatically 24 hours before each event"><svg class="ico ico-sm"><use href="img/icons.svg#i-bell"/></svg>Send due reminders now</button>
    </form>
  </div>

  <!-- ===== KPIs ===== -->
  <div class="kpis">
    <div class="kpi" style="--m:<?= $colors['reg'] ?>"><svg class="ico"><use href="img/icons.svg#i-event"/></svg><span class="trend"><?= (int) $k['upcoming'] ?> upcoming events</span><b data-count="<?= (int) $k['fillRate'] ?>" data-suffix="%">0</b><span>Fill rate (upcoming)</span></div>
    <div class="kpi" style="--m:<?= $colors['present'] ?>"><svg class="ico"><use href="img/icons.svg#i-check"/></svg><span class="trend"><?= (int) $k['checkins'] ?> places checked in</span><b data-count="<?= (int) $k['attendanceRate'] ?>" data-suffix="%">0</b><span>Attendance rate (present / registered)</span></div>
    <div class="kpi" style="--m:<?= $colors['cancel'] ?>"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span class="trend"><?= (int) $k['canceledRegistrations'] ?> of <?= (int) $k['allRegistrations'] ?> registrations</span><b data-count="<?= (int) $k['cancellationRate'] ?>" data-suffix="%">0</b><span>Cancellation rate</span></div>
    <div class="kpi" style="--m:<?= $colors['wait'] ?>"><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><span class="trend"><?= (int) $dash['reminders'] ?> reminders sent</span><b data-count="<?= (int) $k['waitlist'] ?>">0</b><span>Places on waiting lists</span></div>
  </div>

  <div class="dash-grid">
    <!-- ===== Per month (one axis: places) ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-chart"/></svg>Per month · last 6 months</h3>
        <div class="legend-row"><span><i style="background:<?= $colors['reg'] ?>"></i>Registered</span><span><i style="background:<?= $colors['present'] ?>"></i>Present</span><span><i style="background:<?= $colors['cancel'] ?>"></i>Canceled</span></div>
      </div>
      <div class="panel-body">
        <svg class="chart" data-line="<?= e(json_encode([$mo['registrations'], $mo['attendees'], $mo['cancellations']])) ?>"
             data-colors="<?= e(json_encode([$colors['reg'], $colors['present'], $colors['cancel']])) ?>"
             data-labels="<?= e(json_encode($mo['labels'])) ?>" role="img" aria-label="Places registered, present and canceled per month (table below)"></svg>
        <!-- table view of the same figures (readable without the colours) -->
        <div class="tbl-wrap" style="margin-top:10px"><table class="tbl tbl-compact">
          <thead><tr><th>Places</th><?php foreach ($mo['labels'] as $l): ?><th style="text-align:right"><?= e($l) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
            <?php foreach ([['Registered', 'registrations', 'reg'], ['Present', 'attendees', 'present'], ['Canceled', 'cancellations', 'cancel']] as [$label, $key, $c]): ?>
            <tr><td><i class="dot-key" style="background:<?= $colors[$c] ?>"></i><?= $label ?></td><?php foreach ($mo[$key] as $v): ?><td style="text-align:right"><?= (int) $v ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    </div>

    <!-- ===== Registrations by status ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-users"/></svg>Registrations by status</h3></div>
      <div class="panel-body">
        <svg class="donut" data-donut="<?= e(json_encode([$sTaken, $sWait, $sCanceled])) ?>" data-colors="<?= e(json_encode([$colors['reg'], $colors['wait'], $colors['cancel']])) ?>" data-label="places" role="img" aria-label="Places: <?= $sTaken ?> registered, <?= $sWait ?> waiting, <?= $sCanceled ?> canceled"></svg>
        <div class="mod-bars" style="margin-top:12px">
          <div class="mod-bar" style="--m:<?= $colors['reg'] ?>"><div class="lbl"><span>Registered (a place)</span><b><?= $sTaken ?> · <?= $pct($sTaken) ?>%</b></div><div class="progress"><i data-v="<?= $pct($sTaken) ?>"></i></div></div>
          <div class="mod-bar" style="--m:<?= $colors['wait'] ?>"><div class="lbl"><span>Waiting list</span><b><?= $sWait ?> · <?= $pct($sWait) ?>%</b></div><div class="progress"><i data-v="<?= $pct($sWait) ?>"></i></div></div>
          <div class="mod-bar" style="--m:<?= $colors['cancel'] ?>"><div class="lbl"><span>Canceled</span><b><?= $sCanceled ?> · <?= $pct($sCanceled) ?>%</b></div><div class="progress"><i data-v="<?= $pct($sCanceled) ?>"></i></div></div>
        </div>
      </div>
    </div>
  </div>

  <div class="dash-grid">
    <!-- ===== Most popular events ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-flag"/></svg>Most popular events</h3><a href="<?= e(url('admin_events')) ?>" class="link-arrow" style="font-size:13px">All events <svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></a></div>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>#</th><th>Event</th><th style="width:28%">Places taken</th><th style="text-align:right">Waiting</th><th style="text-align:right">Attendance</th></tr></thead>
        <tbody>
        <?php foreach ($dash['top'] as $i => $t): ?>
          <tr>
            <td class="strong"><?= $i + 1 ?></td>
            <td><a href="<?= e(url('admin_participations', ['event' => $t['id']])) ?>"><b><?= e($t['title']) ?></b></a><br><small class="muted"><?= e(date('d M Y · H:i', strtotime($t['event_date']))) ?><?= $t['past'] ? ' · took place' : '' ?></small></td>
            <td><div class="mod-bar" style="--m:<?= $colors['reg'] ?>"><div class="lbl"><span><?= (int) $t['taken'] ?> / <?= (int) $t['capacity'] ?></span><b><?= $t['fillRate'] ?>%</b></div><div class="progress"><i data-v="<?= $t['fillRate'] ?>"></i></div></div></td>
            <td style="text-align:right"><?= (int) $t['waiting'] ?: '<span class="muted">—</span>' ?></td>
            <td style="text-align:right"><?= $t['attendanceRate'] === null ? '<span class="muted">not yet</span>' : $t['attendanceRate'] . '%' ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$dash['top']): ?><tr class="empty-row"><td colspan="5">No event yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>

    <!-- ===== Per type of event ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-layers"/></svg>Attendance by type</h3></div>
      <div class="panel-body mod-bars">
        <?php foreach (EventModel::TYPES as $type => $label): $t = $dash['byType'][$type] ?? null; ?>
          <div class="mod-bar" style="--m:<?= $colors['present'] ?>">
            <div class="lbl"><span><?= e($label) ?> <small class="muted">· <?= (int) ($t['events'] ?? 0) ?> event(s), <?= (int) ($t['registered'] ?? 0) ?> places</small></span><b><?= ($t && $t['attendanceRate'] !== null) ? $t['attendanceRate'] . '%' : '—' ?></b></div>
            <div class="progress"><i data-v="<?= (int) ($t['attendanceRate'] ?? 0) ?>"></i></div>
          </div>
        <?php endforeach; ?>
        <p class="muted" style="font-size:12.5px;margin:0">Attendance = places checked in (QR scan or « Present ») / places registered, for the events that already took place.</p>
      </div>
    </div>
  </div>

  <div class="dash-grid">
    <!-- ===== Per governorate ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-map"/></svg>Events by governorate</h3></div>
      <div class="tbl-wrap"><table class="tbl tbl-compact">
        <thead><tr><th>Governorate</th><th style="text-align:end">Events</th><th style="width:40%">Attendance rate</th></tr></thead>
        <tbody>
        <?php foreach ($dash['byGovernorate'] as $g): ?>
          <tr><td translate="no"><?= e($g['governorate']) ?></td><td style="text-align:end"><?= (int) $g['events'] ?></td>
            <td><?php if ($g['rate'] === null): ?><span class="muted">not yet</span><?php else: ?><div class="mod-bar" style="--m:<?= $colors['present'] ?>"><div class="lbl"><span><?= (int) $g['present'] ?> / <?= (int) $g['expected'] ?></span><b><?= $g['rate'] ?>%</b></div><div class="progress"><i data-v="<?= $g['rate'] ?>"></i></div></div><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$dash['byGovernorate']): ?><tr class="empty-row"><td colspan="3">No event yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
    <!-- ===== Most active citizens ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-users"/></svg>Most active citizens</h3><a href="<?= e(url('leaderboard')) ?>" class="link-arrow" style="font-size:13px">Leaderboard <svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></a></div>
      <div class="panel-body">
        <?php foreach ($topCitizens as $i => $c): ?>
        <div class="list-row"><b><?= $i + 1 ?></b><div class="grow"><b translate="no"><?= e($c['full_name']) ?></b><br><small class="muted"><i translate="no" style="font-style:normal"><?= e($c['governorate']) ?></i> · <span><?= (int) $c['attended'] ?> event(s) attended</span></small></div><span class="badge b-violet"><?= (int) $c['points'] ?> points</span></div>
        <?php endforeach; ?>
        <?php if (!$topCitizens): ?><p class="muted" style="margin:0">Nobody has points yet.</p><?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ===== 3am Win ===== -->
  <?php $c = $chatStats; $rated = $c['up'] + $c['down']; $maxIntent = max(1, ...array_map('intval', array_column($c['intents'], 'n')) ?: [1]); ?>
  <h2 id="chat" style="font-size:20px;margin:28px 0 14px">3am Win · last 30 days</h2>
  <div class="sum-chips">
    <div class="sum-chip" style="--c:var(--c-event)"><i></i><b><?= $c['conversations'] ?></b>conversations</div>
    <div class="sum-chip" style="--c:var(--teal)"><i></i><b><?= $c['questions'] ?></b>questions</div>
    <div class="sum-chip" style="--c:var(--red)"><i></i><b><?= $c['unanswered'] ?></b>without an answer</div>
    <div class="sum-chip" style="--c:var(--gold)"><i></i><b><?= $c['automatic'] ?></b>automatic answers (AI not available)</div>
    <div class="sum-chip" style="--c:var(--c-news)"><i></i><b><?= $rated ? round($c['up'] / $rated * 100) . '%' : '—' ?></b>useful (<?= $c['up'] ?> 👍 · <?= $c['down'] ?> 👎)</div>
  </div>
  <div class="dash-grid">
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-chat"/></svg>Questions to improve</h3></div>
      <div class="panel-body">
        <p class="muted" style="font-size:13px">Not found in the data of the website, or marked as not useful.</p>
        <?php foreach ($c['missed'] as $q): ?><div class="list-row"><div class="grow" translate="no" dir="auto"><?= e($q['content']) ?></div><?php if ((int) $q['feedback'] === -1): ?><span aria-hidden="true">👎</span><?php endif; ?><small class="muted"><?= e(date('d M · H:i', strtotime($q['created_at']))) ?></small></div><?php endforeach; ?>
        <?php if (!$c['missed']): ?><p style="margin:0">Every question got an answer.</p><?php endif; ?>
      </div>
    </div>
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-layers"/></svg>What citizens ask</h3></div>
      <div class="panel-body mod-bars">
        <?php foreach ($c['intents'] as $i): ?><div class="mod-bar" style="--m:var(--c-event)"><div class="lbl"><span><?= e(ChatFaq::INTENTS[$i['intent']] ?? $i['intent']) ?></span><b><?= (int) $i['n'] ?></b></div><div class="progress"><i data-v="<?= round($i['n'] / $maxIntent * 100) ?>"></i></div></div><?php endforeach; ?>
        <?php if ($c['frequent']): ?><h4 style="margin:8px 0 0;font-size:14px">Most frequent questions</h4>
        <?php foreach ($c['frequent'] as $q): ?><div class="flex between" style="font-size:13.5px"><span translate="no" dir="auto"><?= e(mb_strimwidth($q['content'], 0, 90, '…')) ?></span><b><?= (int) $q['n'] ?></b></div><?php endforeach; ?>
        <?php else: ?><p class="muted" style="margin:0">No question yet.</p><?php endif; ?>
      </div>
    </div>
  </div>
</main>
</div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
