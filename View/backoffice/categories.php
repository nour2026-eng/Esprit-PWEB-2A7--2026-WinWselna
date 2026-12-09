<?php
/**
 * View/backoffice/categories.php — Win News, entity 1: categories (ADMIN). Create / Read / Update / Delete,
 * live search + filter + sort, PDF export. Data from CategoryController (index.php?action=admin_categories).
 * Expects: $user, $categories (CategoryModel[]), $filters, $errors, $old, $csrfToken
 */
$page = 'categories'; $title = 'Categories';
$errors = $errors ?? []; $old = $old ?? [];
$filtered = $filters['q'] !== '' || $filters['usage'] !== '';
$pdfParams = array_filter($filters, fn($v) => $v !== '');
$reopen = $errors && !isset($old['delete']);                 // a failed create/update re-opens the form with its values
$editing = (int) ($old['id'] ?? 0) > 0;
$o = fn(string $f, string $default = '') => e($old[$f] ?? $default);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '—';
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
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win News</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Categories</span></div>
      <h1><span class="m-dot"></span>Categories</h1>
      <p>Entity 1 of Win News · each article belongs to one category (category_id). A category that still classifies articles cannot be deleted.</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_categories_pdf', $pdfParams)) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <button class="btn btn-primary" data-crud-add="category-modal" data-title="Add a category"><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Add a category</button>
    </div>
  </div>

  <div class="panel" data-table>
    <!-- live search / filter / sort (common.js): no page reload -->
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_categories">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Name or description…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="usage" aria-label="Filter by usage"><option value="">All categories</option><?php foreach (CategoryController::USAGES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['usage'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="name"><?php foreach (CategoryController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_categories')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'name') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($categories) ?> categor<?= count($categories) === 1 ? 'y' : 'ies' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Category</th><th>Description</th><th>Articles</th><th>On the site</th><th>Created</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($categories as $c):
          $row = ['id' => $c->getId(), 'name' => $c->getName(), 'description' => $c->getDescription()];
          $n = $c->getArticlesTotal();
        ?>
          <tr>
            <td data-v="<?= e(mb_strtolower($c->getName())) ?>"><div class="who-txt"><b><?= e($c->getName()) ?></b><small>#<?= $c->getId() ?></small></div></td>
            <td data-v="<?= e(mb_strtolower($c->getDescription())) ?>"><?= $c->getDescription() !== '' ? e(mb_strimwidth($c->getDescription(), 0, 90, '…')) : '<span class="muted">—</span>' ?></td>
            <td data-v="<?= $n ?>"><a href="<?= e(url('admin_articles', ['category' => $c->getId()])) ?>" style="font-weight:600;color:var(--ink)"><?= $n ?> article<?= $n === 1 ? '' : 's' ?></a></td>
            <td data-v="<?= $c->getArticlesPublished() ?>"><span class="badge <?= $c->getArticlesPublished() ? 'b-ok' : 'b-gray' ?>"><?= $c->getArticlesPublished() ?> published</span></td>
            <td data-v="<?= e($c->getCreatedAt()) ?>"><?= e($fmtDate($c->getCreatedAt())) ?></td>
            <td><div class="row-actions">
              <a class="act view" title="Articles of this category" href="<?= e(url('admin_articles', ['category' => $c->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-news"/></svg></a>
              <button class="act edit" title="Edit" data-crud-edit="category-modal" data-title="Edit category #<?= $c->getId() ?>" data-row="<?= e(json_encode($row)) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <?php if ($c->isDeletable()): ?>
              <form method="POST" action="<?= e(url('admin_category_delete')) ?>" data-confirm="The category &quot;<?= e($c->getName()) ?>&quot; will be permanently deleted. This cannot be undone." data-confirm-title="Delete this category?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $c->getId() ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
              <?php else: ?>
              <button class="act del" type="button" disabled style="opacity:.35;cursor:not-allowed" title="Cannot be deleted: it still classifies <?= $n ?> article<?= $n === 1 ? '' : 's' ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$categories): ?>
          <tr class="empty-row"><td colspan="6"><?= $filtered ? 'No category matches your search.' : 'No category yet. Click "Add a category" to create the first one.' ?></td></tr>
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
<div class="modal" id="category-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Add a category" data-title-edit="Edit category #<?= (int) ($old['id'] ?? 0) ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(560px,100%)">
    <div class="modal-head"><h3 data-modal-title>Add a category</h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_category_save')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= $editing ? (int) $old['id'] : '' ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="field<?= $fe('name') ?>"><label>Name <span class="req">*</span></label><input name="name" class="input" required data-min="3" data-max="60" maxlength="60" placeholder="e.g. Road works" value="<?= $o('name') ?>"><span class="err">3 to 60 characters</span><small class="muted">Must be unique (case is ignored).</small><?= $fm('name') ?></div>
        <div class="field<?= $fe('description') ?>"><label>Description</label><textarea name="description" class="textarea" rows="3" data-max="255" maxlength="255" placeholder="What kind of articles go in this category?"><?= $o('description') ?></textarea><span class="err">255 characters maximum</span><?= $fm('description') ?></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
