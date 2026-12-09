<?php
/**
 * View/backoffice/articles.php — Win News, entity 2: articles joined with their category (required) and
 * project (optional) (ADMIN). Create / Read / Update / Delete + publish / unpublish, live search + filters + sort,
 * PDF export. Data from ArticleController (index.php?action=admin_articles).
 * Expects: $user, $articles (ArticleModel[]), $categoryOptions (id, name), $projectOptions (id, title, governorate),
 *          $filters, $errors, $old, $csrfToken
 */
$page = 'articles'; $title = 'Articles';
$errors = $errors ?? []; $old = $old ?? [];
$stateBadge = ['DRAFT' => 'b-gray', 'SCHEDULED' => 'b-warn', 'PUBLISHED' => 'b-ok'];
$filtered = $filters['q'] !== '' || $filters['category'] !== '' || $filters['state'] !== '' || $filters['project'] !== '';
$pdfParams = array_filter($filters, fn($v) => $v !== '');
$reopen = $errors && !isset($old['delete']);
$editing = (int) ($old['id'] ?? 0) > 0;
$o = fn(string $f, string $default = '') => e($old[$f] ?? $default);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '—';
$hasCategories = (bool) $categoryOptions;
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
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win News</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('admin_categories')) ?>">Categories</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Articles</span></div>
      <h1><span class="m-dot"></span>Articles</h1>
      <p>Entity 2 of Win News · linked to a category (category_id) and optionally to a project (project_id). Only published articles whose date is reached are visible on the website.</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_articles_pdf', $pdfParams)) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <button class="btn btn-primary" data-crud-add="article-modal" data-title="Add an article"<?= $hasCategories ? '' : ' disabled title="Create a category first"' ?>><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Add an article</button>
    </div>
  </div>
  <?php if (!$hasCategories): ?>
    <div class="alert alert-error" role="status"><svg class="ico"><use href="img/icons.svg#i-layers"/></svg><span>An article belongs to a category: <a href="<?= e(url('admin_categories')) ?>" style="font-weight:700;text-decoration:underline">create a category first</a>.</span></div>
  <?php endif; ?>

  <div class="panel" data-table>
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_articles">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Title, text, category or project…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="category" aria-label="Filter by category"><option value="">All categories</option><?php foreach ($categoryOptions as $co): ?><option value="<?= (int) $co['id'] ?>" <?= $filters['category'] === (string) $co['id'] ? 'selected' : '' ?>><?= e($co['name']) ?></option><?php endforeach; ?></select>
      <select class="select" name="state" aria-label="Filter by state"><option value="">All states</option><?php foreach (ArticleModel::STATES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['state'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="project" aria-label="Filter by project"><option value="">All projects</option><option value="none" <?= $filters['project'] === 'none' ? 'selected' : '' ?>>No project</option><?php foreach ($projectOptions as $po): ?><option value="<?= (int) $po['id'] ?>" <?= $filters['project'] === (string) $po['id'] ? 'selected' : '' ?>><?= e($po['title']) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (ArticleController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_articles')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($articles) ?> article<?= count($articles) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Article</th><th>Category</th><th>Project</th><th>State</th><th>Publication</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($articles as $a):
          $state = $a->getState();
          $row = ['id' => $a->getId(), 'title' => $a->getTitle(), 'content' => $a->getContent(), 'category_id' => $a->getCategoryId(),
                  'project_id' => $a->getProjectId() ?? '', 'status' => $a->getStatus(), 'published_at' => ''];
          $isPublished = $a->getStatus() === 'PUBLISHED';
        ?>
          <tr>
            <td data-v="<?= e(mb_strtolower($a->getTitle())) ?>"><div class="who"><span class="thumb"><img src="<?= e(articleImage($a->getImageUrl())) ?>" alt=""></span><div class="who-txt"><b><?= e(mb_strimwidth($a->getTitle(), 0, 70, '…')) ?></b><small>#<?= $a->getId() ?> · <?= $a->getReadingMinutes() ?> min read</small></div></div></td>
            <td data-v="<?= e(mb_strtolower($a->getCategoryName())) ?>"><a href="<?= e(url('admin_articles', ['category' => $a->getCategoryId()])) ?>" style="font-weight:600;color:var(--ink)"><?= e($a->getCategoryName()) ?></a></td>
            <td data-v="<?= e(mb_strtolower($a->getProjectTitle() ?? '~')) ?>"><?= $a->getProjectTitle() !== null ? '<a href="' . e(url('project', ['id' => $a->getProjectId()])) . '" style="color:var(--ink)">' . e(mb_strimwidth($a->getProjectTitle(), 0, 40, '…')) . '</a>' : '<span class="muted">—</span>' ?></td>
            <td data-v="<?= $state ?>"><span class="badge <?= $stateBadge[$state] ?>"><?= e($a->getStateLabel()) ?></span></td>
            <td data-v="<?= e($a->getPublishedAt() ?? '0') ?>"><div class="cell-2"><span><?= e($fmtDate($a->getPublishedAt())) ?></span><small><?= $a->getPublishedAt() ? e(date('H:i', strtotime($a->getPublishedAt()))) : 'created ' . e($fmtDate($a->getCreatedAt())) ?></small></div></td>
            <td><div class="row-actions">
              <form method="POST" action="<?= e(url('admin_article_publish')) ?>"<?= $a->isVisible() ? ' data-confirm="The article &quot;' . e($a->getTitle()) . '&quot; will go back to draft and disappear from the website." data-confirm-title="Unpublish this article?" data-confirm-ok="Yes, unpublish" data-confirm-safe' : '' ?>>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $a->getId() ?>">
                <input type="hidden" name="publish" value="<?= $a->isVisible() ? 0 : 1 ?>">
                <button class="act <?= $a->isVisible() ? 'ban' : 'unban' ?>" type="submit" title="<?= $a->isVisible() ? 'Unpublish (back to draft)' : ($a->isScheduled() ? 'Publish now (instead of the scheduled date)' : 'Publish now') ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-<?= $a->isVisible() ? 'close' : 'send' ?>"/></svg></button>
              </form>
              <?php if ($a->isVisible()): ?>
              <a class="act view" title="Public page" href="<?= e(url('article', ['id' => $a->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-eye"/></svg></a>
              <?php endif; ?>
              <button class="act edit" title="Edit" data-crud-edit="article-modal" data-title="Edit article #<?= $a->getId() ?>" data-row="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <form method="POST" action="<?= e(url('admin_article_delete')) ?>" data-confirm="The article &quot;<?= e($a->getTitle()) ?>&quot;<?= $isPublished ? ' (published)' : '' ?> and its cover image will be permanently deleted. This cannot be undone." data-confirm-title="Delete this article?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $a->getId() ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$articles): ?>
          <tr class="empty-row"><td colspan="6"><?= $filtered ? 'No article matches your search.' : 'No article yet.' ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="t-info"></span><div class="pager"></div></div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</div>
</div>

<!-- Create / Update form (same form: an empty id = create) -->
<div class="modal" id="article-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Add an article" data-title-edit="Edit article #<?= (int) ($old['id'] ?? 0) ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(760px,100%)">
    <div class="modal-head"><h3 data-modal-title>Add an article</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_article_save')) ?>" enctype="multipart/form-data" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editing ? (int) $old['id'] : '' ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) PHOTO_MAX_BYTES ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('title') ?>" style="grid-column:1/-1"><label>Title <span class="req">*</span></label><input name="title" class="input" required data-min="5" data-max="180" maxlength="180" placeholder="e.g. The new bus station opens on Monday" value="<?= $o('title') ?>"><span class="err">5 to 180 characters</span><small class="muted">Two articles cannot have the same title.</small><?= $fm('title') ?></div>
          <div class="field<?= $fe('category_id') ?>"><label>Category <span class="req">*</span></label><select name="category_id" class="select" required><option value="">Choose…</option><?php foreach ($categoryOptions as $co): ?><option value="<?= (int) $co['id'] ?>" <?= (string) ($old['category_id'] ?? '') === (string) $co['id'] ? 'selected' : '' ?>><?= e($co['name']) ?></option><?php endforeach; ?></select><span class="err">Choose a category</span><?= $fm('category_id') ?></div>
          <div class="field<?= $fe('project_id') ?>"><label>Linked project</label><select name="project_id" class="select"><option value="">None</option><?php foreach ($projectOptions as $po): ?><option value="<?= (int) $po['id'] ?>" <?= (string) ($old['project_id'] ?? '') === (string) $po['id'] ? 'selected' : '' ?>><?= e($po['title']) ?> · <?= e($po['governorate']) ?></option><?php endforeach; ?></select><span class="err">Choose a project from the list</span><small class="muted">Optional: the article will be shown as news about this project.</small><?= $fm('project_id') ?></div>
          <div class="field<?= $fe('status') ?>"><label>Status <span class="req">*</span></label><select name="status" class="select" required data-default="DRAFT"><?php foreach (ArticleModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['status'] ?? 'DRAFT') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><span class="err">Choose a status</span><small class="muted">Drafts are never shown on the website.</small><?= $fm('status') ?></div>
          <div class="field<?= $fe('published_at') ?>"><label>Publication date</label><input name="published_at" type="date" class="input" data-future value="<?= $o('published_at') ?>"><span class="err">Today or a future date</span><small class="muted">Published only. Empty = now<span data-edit-only hidden> (or keep the current date)</span> · future date = scheduled.</small><?= $fm('published_at') ?></div>
          <div class="field<?= $fe('content') ?>" style="grid-column:1/-1"><label>Content <span class="req">*</span></label><textarea name="content" class="textarea" rows="8" required data-min="50" data-max="20000" maxlength="20000" placeholder="Write the article. Leave an empty line between paragraphs."><?= $o('content') ?></textarea><span class="err">50 to 20 000 characters</span><small class="muted">The first sentences become the "60-second summary" on the website.</small><?= $fm('content') ?></div>
          <div class="field<?= $fe('image') ?>" style="grid-column:1/-1"><label>Cover image <small class="muted">(JPG, PNG or WEBP · 2 MB max · at least 300 × 150 px)</small></label><input name="image" type="file" class="input" accept="image/jpeg,image/png,image/webp" data-max-mb="2"><span class="err">JPG, PNG or WEBP of 2 MB maximum</span><small class="muted" data-edit-only hidden>Leave empty to keep the current image.</small><?= $fm('image') ?></div>
          <div class="field" style="grid-column:1/-1" data-edit-only hidden><label class="check"><input type="checkbox" name="remove_image" value="1">Remove the current image (the default picture will be shown)</label></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
