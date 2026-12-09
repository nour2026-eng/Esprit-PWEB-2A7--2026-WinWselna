<?php
/**
 * View/frontoffice/news.php — Win News: public list of the PUBLISHED articles (everyone can read it),
 * with live search, category filter and sort (form[data-live] in common.js). Data: ArticleController::getPublished().
 * Expects: $articles (ArticleModel[]), $filters, $categoryOptions (id, name, n = visible articles)
 */
$page = 'news'; $title = 'Win News';
$filtered = $filters['q'] !== '' || $filters['category'] !== '';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '';
$featured = (!$filtered && $filters['sort'] === 'latest' && $articles) ? $articles[0] : null;   // latest article in big
$grid = $featured ? array_slice($articles, 1) : $articles;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-news">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win News</span></div>
        <h1>What's happening today?</h1>
        <p>Official articles from your municipality and ministries, classified by category, each with a 60-second summary.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></span>
    </div>
  </div>
</section>

<section class="container m-news" style="padding-bottom:60px">
  <!-- live search / category / sort: the cards below refresh without reloading the page -->
  <form class="toolbar live-toolbar" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live data-live-target="#news-results">
    <input type="hidden" name="action" value="news">
    <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Search an article, a project…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
    <div class="flex wrap" style="gap:8px">
      <select class="select" name="category" aria-label="Filter by category"><option value="">All categories</option><?php foreach ($categoryOptions as $co): ?><option value="<?= (int) $co['id'] ?>" <?= $filters['category'] === (string) $co['id'] ? 'selected' : '' ?>><?= e($co['name']) ?> (<?= (int) $co['n'] ?>)</option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="latest"><?php foreach (ArticleController::FRONT_SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
      <button class="btn btn-navy btn-sm" type="submit">Search</button>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('news')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'latest') ? '' : ' hidden' ?>>Reset</a>
    </div>
    <span class="muted live-count" data-live-count aria-live="polite"><?= count($articles) ?> article<?= count($articles) === 1 ? '' : 's' ?></span>
  </form>

  <div id="news-results" data-live-results>
    <?php if (!$articles): ?>
      <div class="empty m-news"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></div><h3><?= $filtered ? 'No article matches your search' : 'No article published yet' ?></h3><p><?= $filtered ? 'Try another word or category.' : 'Articles and their categories will appear here as soon as the newsroom publishes them.' ?></p></div>
    <?php else: ?>
      <?php if ($featured): ?>
      <a href="<?= e(url('article', ['id' => $featured->getId()])) ?>" class="card post featured lift">
        <div class="post-img"><img src="<?= e(articleImage($featured->getImageUrl())) ?>" alt=""><span class="badge b-module"><?= e($featured->getCategoryName()) ?></span></div>
        <div class="post-body">
          <span class="kicker" style="color:var(--c-news)">Latest article</span>
          <h2><?= e($featured->getTitle()) ?></h2>
          <p><?= e($featured->getSummary(240)) ?></p>
          <div class="meta"><span><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg><?= e($fmtDate($featured->getPublishedAt())) ?></span><span><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><?= $featured->getReadingMinutes() ?> min read</span><?php if ($featured->getProjectTitle() !== null): ?><span><svg class="ico"><use href="img/icons.svg#i-projects"/></svg><?= e(mb_strimwidth($featured->getProjectTitle(), 0, 40, '…')) ?></span><?php endif; ?></div>
        </div>
      </a>
      <?php endif; ?>
      <?php if ($grid): ?>
      <div class="grid-3">
        <?php foreach ($grid as $a): ?>
        <a href="<?= e(url('article', ['id' => $a->getId()])) ?>" class="card post lift">
          <div class="post-img"><img src="<?= e(articleImage($a->getImageUrl())) ?>" alt="" loading="lazy"><span class="badge b-module"><?= e($a->getCategoryName()) ?></span></div>
          <div class="post-body">
            <h3><?= e($a->getTitle()) ?></h3>
            <p><?= e($a->getSummary(120)) ?></p>
            <div class="meta"><span><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg><?= e($fmtDate($a->getPublishedAt())) ?></span><span><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><?= $a->getReadingMinutes() ?> min</span><?php if ($a->getProjectTitle() !== null): ?><span><svg class="ico"><use href="img/icons.svg#i-projects"/></svg>Project</span><?php endif; ?></div>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
