<?php
/**
 * View/frontoffice/article.php — public page of ONE published article: category, date, reading time,
 * 60-second summary, full text, linked project (join) and other articles of the same category.
 * Drafts and scheduled articles are never served (ArticleController::getPublicArticle → "not found").
 * Expects: $article (?ArticleModel), $related (ArticleModel[])
 */
$page = 'news'; $title = $article ? $article->getTitle() : 'Article not found';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="container m-news" style="padding:34px 0 60px">
  <div class="crumbs" style="color:var(--muted);margin-bottom:14px"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('news')) ?>">Win News</a><?php if ($article): ?><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('news', ['category' => $article->getCategoryId()])) ?>"><bdi data-mt><?= e($article->getCategoryName()) ?></bdi></a><?php endif; ?></div>

  <?php if (!$article): ?>
    <div class="empty m-news"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></div><h3>Article not found</h3><p>This article does not exist or has not been published yet.</p><a class="btn btn-module btn-sm m-news" href="<?= e(url('news')) ?>">Back to the news</a></div>
  <?php else: ?>

  <div class="with-aside">
    <article class="card card-pad">
      <div class="flex wrap" style="gap:8px;margin-bottom:10px">
        <a class="badge b-module" href="<?= e(url('news', ['category' => $article->getCategoryId()])) ?>"><bdi data-mt><?= e($article->getCategoryName()) ?></bdi></a>
        <?php if ($article->getProjectTitle() !== null): ?><a class="badge b-gray" href="<?= e(url('project', ['id' => $article->getProjectId()])) ?>"><bdi data-mt><?= e(mb_strimwidth($article->getProjectTitle(), 0, 50, '…')) ?></bdi></a><?php endif; ?>
      </div>
      <h1 style="font-size:clamp(26px,3.4vw,38px);margin:0 0 10px"><bdi data-mt><?= e($article->getTitle()) ?></bdi></h1>
      <div class="meta" style="margin:0 0 20px;padding:0"><span><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg>Published on <?= e($fmtDate($article->getPublishedAt())) ?></span><span><svg class="ico"><use href="img/icons.svg#i-clock"/></svg><?= $article->getReadingMinutes() ?> min read</span></div>
      <div class="article-cover"><img src="<?= e(articleImage($article->getImageUrl())) ?>" alt=""></div>
      <div class="ai-box"><img src="img/mascot.webp" alt=""><div><b>The 60-second summary</b><p style="margin:4px 0 0"><bdi data-mt><?= e($article->getSummary(260)) ?></bdi></p></div></div>
      <div class="article-body">
        <?php foreach ($article->getParagraphs() as $para): ?><p data-mt dir="auto"><?= e($para) ?></p><?php endforeach; ?>
      </div>
      <div class="divider"></div>
      <a class="link-arrow" href="<?= e(url('news')) ?>"><svg class="ico ico-sm" style="transform:rotate(180deg)"><use href="img/icons.svg#i-arrow"/></svg> Back to all the news</a>
    </article>

    <aside class="aside-sticky">
      <?php if ($article->getProjectTitle() !== null): ?>
      <div class="card card-pad m-projects">
        <h3 style="font-size:17px;margin-top:0">About this project</h3>
        <a class="list-row m-projects" href="<?= e(url('project', ['id' => $article->getProjectId()])) ?>"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-projects"/></svg></span><div class="grow"><h4><bdi data-mt><?= e($article->getProjectTitle()) ?></bdi></h4><small>See its progress and milestones</small></div></a>
      </div>
      <?php endif; ?>
      <div class="card card-pad m-news">
        <h3 style="font-size:17px;margin-top:0">More in <bdi data-mt><?= e($article->getCategoryName()) ?></bdi></h3>
        <?php if (!$related): ?>
          <p class="muted" style="margin:0;font-size:14px">No other article in this category yet.</p>
        <?php else: foreach ($related as $r): ?>
          <a class="list-row m-news" href="<?= e(url('article', ['id' => $r->getId()])) ?>"><span class="m-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></span><div class="grow"><h4><bdi data-mt><?= e($r->getTitle()) ?></bdi></h4><small><?= e($fmtDate($r->getPublishedAt())) ?> · <?= $r->getReadingMinutes() ?> min</small></div></a>
        <?php endforeach; endif; ?>
      </div>
    </aside>
  </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
