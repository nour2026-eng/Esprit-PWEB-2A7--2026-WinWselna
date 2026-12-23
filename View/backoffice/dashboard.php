<?php
/**
 * View/backoffice/dashboard.php — dashboard (ADMIN only). All figures come from the database ($stats, StatsController).
 * Expects: $user (UserModel), $stats (array)
 */
$page = 'dashboard'; $title = 'Dashboard';
$u = $stats['users']; $m = $stats['modules'];
$monthLabels = array_map(fn($k) => date('M', strtotime($k . '-01')), array_keys($u['perMonth']));
$roleBadge = ['ADMIN' => 'b-info', 'AGENT' => 'b-ok', 'CLIENT' => 'b-gray'];
$pct = fn($a, $b) => $b > 0 ? round($a / $b * 100) : 0;
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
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
<main class="content">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title hi3d">
    <div>
      <div class="bc"><span>Dashboard</span></div>
      <h1><?= $greet ?>, <?= e(explode(' ', $user->getFullName())[0]) ?></h1>
      <p>Live statistics from the database · <?= e(date('l d F Y')) ?></p>
    </div>
    <a class="btn btn-primary" href="<?= e(url('admin_users')) ?>"><img class="ico ico-sm" src="img/ico/users.svg" alt="">Manage users</a>
    <div class="hi3d-s" aria-hidden="true"><i class="paint p-blob"></i><canvas class="flag3d"></canvas><span class="am3"><img src="img/am3.webp" alt=""></span></div>
  </div>

  <!-- ===== Accounts ===== -->
  <div class="kpis">
    <div class="kpi" style="--m:var(--flag-d)"><img class="ico" src="img/ico/users.svg" alt=""><span class="trend">+<?= (int) $u['last30'] ?> in 30 days</span><b data-count="<?= (int) $u['total'] ?>">0</b><span>Accounts</span></div>
    <div class="kpi kpi-light" style="--m:var(--flag)"><img class="ico" src="img/ico/user.svg" alt=""><span class="trend"><?= $pct($u['byRole']['CLIENT'], $u['total']) ?>%</span><b data-count="<?= (int) $u['byRole']['CLIENT'] ?>">0</b><span>Clients</span></div>
    <div class="kpi kpi-light" style="--m:var(--flag)"><img class="ico" src="img/ico/shield.svg" alt=""><span class="trend"><?= $pct($u['byRole']['AGENT'], $u['total']) ?>%</span><b data-count="<?= (int) $u['byRole']['AGENT'] ?>">0</b><span>Agents</span></div>
    <div class="kpi kpi-light" style="--m:var(--flag)"><img class="ico" src="img/ico/settings.svg" alt=""><span class="trend"><?= (int) $u['last7'] ?> new this week</span><b data-count="<?= (int) $u['byRole']['ADMIN'] ?>">0</b><span>Administrators</span></div>
  </div>

  <div class="dash-grid">
    <div class="panel">
      <div class="panel-head"><h3><img class="ico" src="img/ico/chart.svg" alt="">New accounts per month</h3><div class="legend-row"><span><i style="background:#D50B21"></i>Sign-ups · last 6 months</span></div></div>
      <div class="panel-body"><svg class="chart" data-line="<?= e(json_encode([array_values($u['perMonth'])])) ?>" data-colors='["#D50B21"]' data-labels="<?= e(json_encode($monthLabels)) ?>" role="img" aria-label="Sign-ups per month"></svg></div>
    </div>
    <div class="panel">
      <div class="panel-head"><h3><img class="ico" src="img/ico/users.svg" alt="">Accounts by role</h3></div>
      <div class="panel-body">
        <svg class="donut" data-donut="<?= e(json_encode([$u['byRole']['CLIENT'], $u['byRole']['AGENT'], $u['byRole']['ADMIN']])) ?>" data-colors='["#D50B21","#F29AA3","#8F6D73"]' data-label="accounts" role="img" aria-label="Accounts by role"></svg>
        <div class="legend-row" style="justify-content:center"><span><i style="background:#D50B21"></i>Clients</span><span><i style="background:#F29AA3"></i>Agents</span><span><i style="background:#8F6D73"></i>Admins</span></div>
        <div class="divider"></div>
        <div class="mod-bar m-user" style="--m:var(--flag)"><div class="lbl"><span>Verified accounts</span><b><?= (int) $u['verified'] ?> / <?= (int) $u['total'] ?></b></div><div class="progress"><i data-v="<?= $pct($u['verified'], $u['total']) ?>"></i></div></div>
      </div>
    </div>
  </div>

  <div class="dash-grid">
    <!-- latest accounts -->
    <div class="panel">
      <div class="panel-head"><h3><img class="ico" src="img/ico/user.svg" alt="">Latest accounts</h3><a href="<?= e(url('admin_users')) ?>" class="link-arrow" style="font-size:13px">Open all <svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></a></div>
      <?php if (!$u['latest']): ?>
        <div class="panel-body"><p class="muted" style="margin:0">No account yet.</p></div>
      <?php else: ?>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th class="no-sort">Name</th><th class="no-sort">Email</th><th class="no-sort">Governorate</th><th class="no-sort">Role</th><th class="no-sort">Created</th></tr></thead>
        <tbody>
        <?php foreach ($u['latest'] as $r): ?>
          <tr><td><div class="who"><span class="avatar"><?= e(mb_strtoupper(mb_substr($r['full_name'], 0, 1))) ?></span><b><?= e($r['full_name']) ?></b></div></td><td><?= e($r['email']) ?></td><td><?= e($r['governorate']) ?></td><td><span class="badge <?= $roleBadge[$r['role']] ?? 'b-gray' ?>"><?= e(ucfirst(strtolower($r['role']))) ?></span></td><td><?= e(date('d M Y', strtotime($r['created_at']))) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>
    <!-- accounts per governorate -->
    <div class="panel">
      <div class="panel-head"><h3><img class="ico" src="img/ico/pin.svg" alt="">Accounts per governorate</h3></div>
      <div class="panel-body mod-bars">
        <?php if (!$u['perGov']): ?><p class="muted" style="margin:0">No data yet.</p><?php endif; ?>
        <?php foreach ($u['perGov'] as $g): ?>
          <div class="mod-bar" style="--m:var(--flag)"><div class="lbl"><span><?= e($g['label']) ?></span><b><?= (int) $g['n'] ?></b></div><div class="progress"><i data-v="<?= $pct($g['n'], $u['total']) ?>"></i></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- ===== Modules (totals from each table) ===== -->
  <h2 style="font-size:18px;margin:8px 0 12px">Modules</h2>
  <div class="kpis">
    <div class="kpi kpi-light m-news"><img class="ico" src="img/ico/news.svg" alt=""><span class="trend"><?= (int) $m['news']['categories'] ?> categories</span><b><?= (int) $m['news']['articles'] ?></b><span>Articles</span></div>
    <div class="kpi kpi-light m-projects"><img class="ico" src="img/ico/projects.svg" alt=""><span class="trend"><?= (int) $m['projects']['milestones'] ?> milestones</span><b><?= (int) $m['projects']['projects'] ?></b><span>Projects</span></div>
    <div class="kpi kpi-light m-safe"><img class="ico" src="img/ico/safe.svg" alt=""><span class="trend"><?= (int) $m['safe']['byStatus']['SENT'] ?> to process</span><b><?= (int) $m['safe']['reclamations'] ?></b><span>Reclamations</span></div>
    <div class="kpi kpi-light m-transport"><img class="ico" src="img/ico/transport.svg" alt=""><span class="trend"><?= (int) $m['transport']['tickets'] ?> tickets</span><b><?= (int) $m['transport']['lines'] ?></b><span>Transport lines</span></div>
    <div class="kpi kpi-light m-event"><img class="ico" src="img/ico/event.svg" alt=""><span class="trend"><?= (int) $m['event']['participations'] ?> registrations</span><b><?= (int) $m['event']['events'] ?></b><span>Events</span></div>
    <div class="kpi kpi-light m-jobs"><img class="ico" src="img/ico/jobs.svg" alt=""><span class="trend"><?= (int) $m['jobs']['applications'] ?> applications</span><b><?= (int) $m['jobs']['offers'] ?></b><span>Job offers</span></div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</div>
</div>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
