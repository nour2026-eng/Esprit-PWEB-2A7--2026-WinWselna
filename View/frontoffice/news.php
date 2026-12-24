<?php
/**
 * View/frontoffice/news.php — Win News: public list of the PUBLISHED articles (everyone can read it),
 * with live search, category filter and sort (form[data-live] in common.js). Data: ArticleController::getPublished().
 * Above them: the live headlines of the press, in two sections (Tunisia / world — includes/headlines.php,
 * NewsFeedController) and the last posts of the community (community.php).
 * Expects: $articles (ArticleModel[]), $filters, $categoryOptions (id, name, n = visible articles),
 *          $feed, $feedStale, $feedUpdated (live headlines), $communityPosts (CommunityPostModel[])
 */
$page = 'news'; $title = 'Win News'; $newsTab = 'news';
$filtered = $filters['q'] !== '' || $filters['category'] !== '';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '';
$featured = (!$filtered && $filters['sort'] === 'latest' && $articles) ? $articles[0] : null;   // latest article in big
$grid = $featured ? array_slice($articles, 1) : $articles;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
<link rel="stylesheet" href="css/news.css?v=<?= filemtime(__DIR__ . '/../css/news.css') ?>">
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-news nw-head">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win News</span></div>
        <h1>What's happening today?</h1>
        <p>Live headlines from Tunisia and the world, the official articles of your municipality, and the voice of your neighbours.</p>
        <div class="nw-stamp"><span><svg class="ico ico-sm"><use href="img/icons.svg#i-calendar"/></svg><?= e(date('D, d M Y')) ?></span><?php if ($feedUpdated): ?><span data-feed-state data-stale="<?= $feedStale ? 1 : 0 ?>" data-url="<?= e(url('news_refresh')) ?>"><i class="hl-live"></i>Updated <?= e(NewsFeedController::ago($feedUpdated)) ?></span><?php endif; ?></div>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></span>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/news-nav.php'; ?>

<!-- ===== 1. Tunisia ===== -->
<section class="hl hl-local" id="tunisia"><div class="container"><?php $scope = 'LOCAL'; require __DIR__ . '/includes/headlines.php'; ?></div></section>

<!-- ===== 2. World ===== -->
<section class="hl hl-world" id="world"><div class="container"><?php $scope = 'GLOBAL'; require __DIR__ . '/includes/headlines.php'; ?></div></section>

<!-- ===== 3. The community ===== -->
<section class="cm-teaser"><div class="container">
  <div class="cm-teaser-text">
    <span class="kicker">Community</span>
    <h2>And you, what's new in your street?</h2>
    <p>Share a photo, an idea or good news. Your neighbours react, comment and answer.</p>
    <a class="btn btn-primary btn-lg" href="<?= e(url('community')) ?>"><svg class="ico"><use href="img/icons.svg#i-chat"/></svg>Join the conversation</a>
  </div>
  <div class="cm-teaser-posts">
    <?php foreach ($communityPosts as $p): ?>
    <a class="cm-bubble t-<?= strtolower($p->getTopic()) ?>" href="<?= e(url('community', ['post' => $p->getId()])) ?>" data-mt-scope>
      <p data-mt="<?= e($p->getLang()) ?>" dir="auto"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', $p->getContent()), 0, 130, '…')) ?></p>
      <span><b translate="no"><?= e($p->getAuthorName()) ?></b><?php if ($p->getReactionsTotal()): ?><i>❤️ <?= $p->getReactionsTotal() ?></i><?php endif; ?><?php if ($p->getCommentsCount()): ?><i>💬 <?= $p->getCommentsCount() ?></i><?php endif; ?></span>
    </a>
    <?php endforeach; ?>
    <?php if (!$communityPosts): ?>
    <a class="cm-bubble t-idea" href="<?= e(url('community')) ?>#write"><p>The first post could be yours.</p><span><b>Write it now</b></span></a>
    <?php endif; ?>
  </div>
</div></section>

<!-- ===== 4. Official articles ===== -->
<section class="container m-news" id="official" style="padding:56px 0 60px">
  <div class="hl-head"><div><span class="kicker" style="color:#8A6200">From your municipality</span><h2>Official articles</h2></div></div>
  <!-- live search / category / sort: the cards below refresh without reloading the page -->
  <form class="toolbar live-toolbar" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live data-live-target="#news-results">
    <input type="hidden" name="action" value="news">
    <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Search an article, a project…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
    <div class="flex wrap" style="gap:8px">
      <select class="select" name="category" data-mt aria-label="Filter by category"><option value="">All categories</option><?php foreach ($categoryOptions as $co): ?><option value="<?= (int) $co['id'] ?>" <?= $filters['category'] === (string) $co['id'] ? 'selected' : '' ?>><?= e($co['name']) ?> (<?= (int) $co['n'] ?>)</option><?php endforeach; ?></select>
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
        <div class="post-img"><img src="<?= e(articleImage($featured->getImageUrl())) ?>" alt=""><span class="badge b-module" data-mt><?= e($featured->getCategoryName()) ?></span></div>
        <div class="post-body">
          <span class="kicker" style="color:var(--c-news)">Latest article</span>
          <h2 data-mt dir="auto"><?= e($featured->getTitle()) ?></h2>
          <p data-mt dir="auto"><?= e($featured->getSummary(240)) ?></p>
          <div class="meta"><span><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg><?= e($fmtDate($featured->getPublishedAt())) ?></span><span><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><?= $featured->getReadingMinutes() ?> min read</span><?php if ($featured->getProjectTitle() !== null): ?><span><svg class="ico"><use href="img/icons.svg#i-projects"/></svg><?= e(mb_strimwidth($featured->getProjectTitle(), 0, 40, '…')) ?></span><?php endif; ?></div>
        </div>
      </a>
      <?php endif; ?>
      <?php if ($grid): ?>
      <div class="grid-3">
        <?php foreach ($grid as $a): ?>
        <a href="<?= e(url('article', ['id' => $a->getId()])) ?>" class="card post lift">
          <div class="post-img"><img src="<?= e(articleImage($a->getImageUrl())) ?>" alt="" loading="lazy"><span class="badge b-module" data-mt><?= e($a->getCategoryName()) ?></span></div>
          <div class="post-body">
            <h3 data-mt dir="auto"><?= e($a->getTitle()) ?></h3>
            <p data-mt dir="auto"><?= e($a->getSummary(120)) ?></p>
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
<script src="js/community.js?v=<?= filemtime(__DIR__ . '/../js/community.js') ?>"></script>
</body>
</html>
