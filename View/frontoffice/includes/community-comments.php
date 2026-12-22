<?php
/**
 * View/frontoffice/includes/community-comments.php — the comments of ONE post (community.php, and the JSON answers).
 * Expects: $thread (rows of CommunityController::getComments), $viewerId, $postOwner (author of the post)
 */
$staff = AuthController::isStaff();
$one = function (array $c, bool $reply) use ($viewerId, $postOwner, $staff): void {
    $isStaff = $c['role'] !== 'CLIENT';
    $name = $isStaff && !$staff ? explode(' ', $c['full_name'])[0] : CommunityPostModel::publicName($c['full_name']);
    $uid = (int) $c['user_id'];
?>
  <div class="cm-comment<?= $reply ? ' is-reply' : '' ?><?= $isStaff ? ' is-staff' : '' ?>" id="comment-<?= (int) $c['id'] ?>" data-mt-scope>
    <span class="avatar cm-av av-<?= $uid % 6 ?>" translate="no"><?= e(CommunityPostModel::initials($c['full_name'])) ?></span>
    <div class="cm-c-main">
      <div class="cm-c-bubble">
        <div class="cm-c-name"><b translate="no"><?= e($name) ?></b><?php if ($isStaff): ?><span class="cm-tag is-staff"><svg class="ico"><use href="img/icons.svg#i-check"/></svg>Municipality</span><?php elseif ($uid === $postOwner): ?><span class="cm-tag">Author</span><?php endif; ?></div>
        <?php foreach (preg_split('/\n+/', $c['content']) as $line): ?><p data-mt="<?= e($c['lang']) ?>" dir="auto"><?= e($line) ?></p><?php endforeach; ?>
      </div>
      <div class="cm-c-foot">
        <span><?= e(NewsFeedController::ago($c['created_at'])) ?></span>
        <?php if ($c['status'] === 'PENDING'): ?><span class="cm-wait"><svg class="ico"><use href="img/icons.svg#i-clock"/></svg>Being checked, only you see it</span><?php elseif ($viewerId): ?><button type="button" data-cm-reply="<?= (int) $c['id'] ?>" data-name="<?= e($name) ?>">Reply</button><?php endif; ?>
        <?php if ($viewerId && ($staff || $uid === $viewerId || $postOwner === $viewerId)): ?><button type="button" data-cm-del="<?= (int) $c['id'] ?>">Delete</button><?php endif; ?>
        <span class="mt-note" data-mt-note hidden></span>
      </div>
    </div>
  </div>
<?php };
foreach ($thread as $c) {
    $one($c, false);
    foreach ($c['replies'] as $r) {
        $one($r, true);
    }
}
