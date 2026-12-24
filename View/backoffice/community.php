<?php
/**
 * View/backoffice/community.php — Win News, community (ADMIN): posts to approve or refuse + the last decisions.
 * The agents have the same list in their agent space (includes/community-panel.php).
 * Expects: $user, $communityQueue, $communityStats, $reviewed (CommunityPostModel[]), $csrfToken
 */
$page = 'community'; $title = 'Community';
$fmtDate = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '—';
$waiting = count($communityQueue['posts']) + count($communityQueue['comments']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
<link rel="stylesheet" href="css/news.css?v=<?= filemtime(__DIR__ . '/../css/news.css') ?>">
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
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win News</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Community</span></div>
      <h1><span class="m-dot"></span>Community</h1>
      <p><?= (int) $communityStats['approved'] ?> published posts · <?= (int) $communityStats['comments'] ?> comments · <?= (int) $communityStats['reactions'] ?> reactions · <?= (int) $communityStats['rejected'] ?> refused</p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url('community')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-eye"/></svg>See the community</a>
  </div>

  <h2 style="font-size:18px">To review <?php if ($waiting): ?><span class="badge b-warn"><?= $waiting ?></span><?php endif; ?></h2>
  <?php require __DIR__ . '/../frontoffice/includes/community-panel.php'; ?>

  <h2 style="font-size:18px;margin-top:28px">Last decisions</h2>
  <div class="panel" data-table>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Post</th><th>Author</th><th>State</th><th>Reviewed</th><th class="no-sort" style="text-align:end">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($reviewed as $p): [$badge, $label] = CommunityPostModel::STATUSES[$p->getStatus()]; ?>
          <tr>
            <td data-v="<?= $p->getId() ?>"><div class="cell-2"><span translate="no" dir="auto"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', $p->getContent()), 0, 80, '…')) ?></span><small><?= e($p->getTopicLabel()) ?></small></div></td>
            <td data-v="<?= e(mb_strtolower($p->getAuthorFullName())) ?>" translate="no"><?= e($p->getAuthorFullName()) ?></td>
            <td data-v="<?= $p->getStatus() ?>"><span class="badge <?= $badge ?>"><?= $label ?></span></td>
            <td data-v="<?= e($p->getDate()) ?>"><div class="cell-2"><span><?= e($fmtDate($p->getDate())) ?></span><small translate="no"><?= e($p->getReviewer()) ?></small></div></td>
            <td><div class="row-actions">
              <?php if ($p->getStatus() === 'APPROVED'): ?><a class="act view" title="Public page" href="<?= e(url('community', ['post' => $p->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-eye"/></svg></a>
              <?php else: ?><form method="POST" action="<?= e(url('community_moderate')) ?>"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $p->getId() ?>"><input type="hidden" name="decision" value="approve"><button class="act unban" type="submit" title="Publish it after all"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg></button></form><?php endif; ?>
              <form method="POST" action="<?= e(url('admin_community_delete')) ?>" data-confirm="The post, its photo and its comments will be deleted for everyone." data-confirm-title="Delete this post?" data-confirm-ok="Yes, delete"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $p->getId() ?>"><button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$reviewed): ?><tr class="empty-row"><td colspan="5">No decision yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="t-info"></span><div class="pager"></div></div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</div>
</div>
<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
