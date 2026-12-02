<?php
/**
 * View/article.php — Article. No hard-coded data: the module owner will pass the rows
 * from its controller (index.php) and loop over them here. Until then, an empty state is shown.
 */
$currentPage = 'article'; $title = 'Article';
ob_start();
?>

<section class="container" style="padding:34px 0 60px">
  <div class="crumbs" style="color:var(--muted);margin-bottom:14px"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('news')) ?>">Win News</a></div>
  <div class="empty m-news"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></div><h3>Article not found</h3><p>This article does not exist or has not been published yet.</p><a class="btn btn-module btn-sm m-news" href="<?= e(url('news')) ?>">Back to the news</a></div>
</section>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
