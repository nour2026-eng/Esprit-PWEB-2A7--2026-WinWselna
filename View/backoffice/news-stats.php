<?php
/**
 * View/backoffice/news-stats.php — Win News statistics (ADMIN). Every figure comes from the database
 * (ArticleController::getStats()): states of the articles, publications per month, articles per category,
 * projects covered by the news, scheduled and latest publications.
 * Expects: $user, $stats (kpis / monthly / byCategory / byProject / upcoming / latest)
 */
$page = 'news-stats'; $title = 'News statistics';
$k = $stats['kpis'];
$mo = $stats['monthly'];
$colors = ['written' => '#1F57B8', 'published' => '#13A89E', 'scheduled' => '#D99A00', 'draft' => '#8A97A8'];
$total = max(1, $k['total']);
$pct = fn(int $n) => (int) round($n * 100 / $total);
$maxCat = max(1, ...array_map(fn($c) => (int) $c['total'], $stats['byCategory'] ?: [['total' => 0]]));
$fmt = fn(?string $d) => $d ? date('d M Y · H:i', strtotime($d)) : '—';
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
<main class="content m-news">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win News</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Statistics</span></div>
      <h1><span class="m-dot"></span>News statistics</h1>
      <p>Live figures from the database · <?= e(date('l d F Y')) ?></p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_articles_pdf')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Articles PDF</a>
      <a class="btn btn-primary" href="<?= e(url('admin_articles')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-news"/></svg>Manage articles</a>
    </div>
  </div>

  <!-- ===== KPIs ===== -->
  <div class="kpis">
    <div class="kpi" style="--m:<?= $colors['written'] ?>"><svg class="ico"><use href="img/icons.svg#i-news"/></svg><span class="trend"><?= (int) $k['categories'] ?> categories</span><b data-count="<?= (int) $k['total'] ?>">0</b><span>Articles written</span></div>
    <div class="kpi" style="--m:<?= $colors['published'] ?>"><svg class="ico"><use href="img/icons.svg#i-globe"/></svg><span class="trend"><?= (int) $k['last30'] ?> in the last 30 days</span><b data-count="<?= (int) $k['publishRate'] ?>" data-suffix="%">0</b><span>Published on the site (<?= (int) $k['published'] ?>)</span></div>
    <div class="kpi" style="--m:<?= $colors['scheduled'] ?>"><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><span class="trend"><?= (int) $k['drafts'] ?> drafts</span><b data-count="<?= (int) $k['scheduled'] ?>">0</b><span>Scheduled publications</span></div>
    <div class="kpi" style="--m:var(--c-news)"><svg class="ico"><use href="img/icons.svg#i-eye"/></svg><span class="trend"><?= (int) $k['withProject'] ?> about a project</span><b data-count="<?= (int) $k['avgReading'] ?>" data-suffix=" min">0</b><span>Average reading time</span></div>
  </div>

  <div class="dash-grid">
    <!-- ===== Per month ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-chart"/></svg>Per month · last 6 months</h3>
        <div class="legend-row"><span><i style="background:<?= $colors['written'] ?>"></i>Written</span><span><i style="background:<?= $colors['published'] ?>"></i>Published</span></div>
      </div>
      <div class="panel-body">
        <svg class="chart" data-line="<?= e(json_encode([$mo['written'], $mo['published']])) ?>"
             data-colors="<?= e(json_encode([$colors['written'], $colors['published']])) ?>"
             data-labels="<?= e(json_encode($mo['labels'])) ?>" role="img" aria-label="Articles written and published per month (table below)"></svg>
        <div class="tbl-wrap" style="margin-top:10px"><table class="tbl tbl-compact">
          <thead><tr><th>Articles</th><?php foreach ($mo['labels'] as $l): ?><th style="text-align:right"><?= e($l) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
            <?php foreach ([['Written', 'written'], ['Published', 'published']] as [$label, $key]): ?>
            <tr><td><i class="dot-key" style="background:<?= $colors[$key] ?>"></i><?= $label ?></td><?php foreach ($mo[$key] as $v): ?><td style="text-align:right"><?= (int) $v ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    </div>

    <!-- ===== States ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-layers"/></svg>Articles by state</h3></div>
      <div class="panel-body">
        <svg class="donut" data-donut="<?= e(json_encode([$k['published'], $k['scheduled'], $k['drafts']])) ?>" data-colors="<?= e(json_encode([$colors['published'], $colors['scheduled'], $colors['draft']])) ?>" data-label="articles" role="img" aria-label="Articles: <?= (int) $k['published'] ?> published, <?= (int) $k['scheduled'] ?> scheduled, <?= (int) $k['drafts'] ?> drafts"></svg>
        <div class="mod-bars" style="margin-top:12px">
          <div class="mod-bar" style="--m:<?= $colors['published'] ?>"><div class="lbl"><span>Published (visible)</span><b><?= (int) $k['published'] ?> · <?= $pct($k['published']) ?>%</b></div><div class="progress"><i data-v="<?= $pct($k['published']) ?>"></i></div></div>
          <div class="mod-bar" style="--m:<?= $colors['scheduled'] ?>"><div class="lbl"><span>Scheduled</span><b><?= (int) $k['scheduled'] ?> · <?= $pct($k['scheduled']) ?>%</b></div><div class="progress"><i data-v="<?= $pct($k['scheduled']) ?>"></i></div></div>
          <div class="mod-bar" style="--m:<?= $colors['draft'] ?>"><div class="lbl"><span>Drafts</span><b><?= (int) $k['drafts'] ?> · <?= $pct($k['drafts']) ?>%</b></div><div class="progress"><i data-v="<?= $pct($k['drafts']) ?>"></i></div></div>
        </div>
      </div>
    </div>
  </div>

  <div class="dash-grid">
    <!-- ===== Per category ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-layers"/></svg>Articles per category</h3><a href="<?= e(url('admin_categories')) ?>" class="link-arrow" style="font-size:13px">All categories <svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></a></div>
      <div class="panel-body mod-bars">
        <?php foreach ($stats['byCategory'] as $c): $w = (int) round($c['total'] * 100 / $maxCat); ?>
          <div class="mod-bar" style="--m:var(--c-news)">
            <div class="lbl"><span><a href="<?= e(url('admin_articles', ['category' => $c['id']])) ?>"><?= e($c['name']) ?></a> <small class="muted">· <?= (int) $c['published'] ?> published</small></span><b><?= (int) $c['total'] ?></b></div>
            <div class="progress"><i data-v="<?= $w ?>"></i></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$stats['byCategory']): ?><p class="muted" style="margin:0">No category yet.</p><?php endif; ?>
        <?php if ($k['emptyCats'] > 0): ?><p class="muted" style="font-size:12.5px;margin:0"><?= (int) $k['emptyCats'] ?> categor<?= $k['emptyCats'] === 1 ? 'y has' : 'ies have' ?> no article yet.</p><?php endif; ?>
      </div>
    </div>

    <!-- ===== Projects in the news ===== -->
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-projects"/></svg>Projects most covered</h3></div>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Project</th><th style="text-align:right">Articles</th></tr></thead>
        <tbody>
        <?php foreach ($stats['byProject'] as $p): ?>
          <tr><td><a href="<?= e(url('admin_articles', ['project' => $p['id']])) ?>"><b><?= e($p['title']) ?></b></a><br><small class="muted"><?= e($p['governorate']) ?></small></td><td style="text-align:right"><?= (int) $p['n'] ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$stats['byProject']): ?><tr class="empty-row"><td colspan="2">No article is linked to a project yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <div class="dash-grid">
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-globe"/></svg>Latest publications</h3></div>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Article</th><th>Category</th><th style="text-align:right">Published</th></tr></thead>
        <tbody>
        <?php foreach ($stats['latest'] as $a): ?>
          <tr><td><a href="<?= e(url('article', ['id' => $a->getId()])) ?>"><b><?= e(mb_strimwidth($a->getTitle(), 0, 60, '…')) ?></b></a></td><td><?= e($a->getCategoryName()) ?></td><td style="text-align:right"><?= e($fmt($a->getPublishedAt())) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$stats['latest']): ?><tr class="empty-row"><td colspan="3">Nothing published yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
    <div class="panel">
      <div class="panel-head"><h3><svg class="ico"><use href="img/icons.svg#i-clock"/></svg>Coming up (scheduled)</h3></div>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Article</th><th style="text-align:right">Goes online</th></tr></thead>
        <tbody>
        <?php foreach ($stats['upcoming'] as $a): ?>
          <tr><td><b><?= e(mb_strimwidth($a->getTitle(), 0, 60, '…')) ?></b><br><small class="muted"><?= e($a->getCategoryName()) ?></small></td><td style="text-align:right"><?= e($fmt($a->getPublishedAt())) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$stats['upcoming']): ?><tr class="empty-row"><td colspan="2">No scheduled publication.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
