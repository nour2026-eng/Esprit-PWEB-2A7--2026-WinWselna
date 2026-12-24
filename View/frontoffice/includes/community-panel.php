<?php
/**
 * View/frontoffice/includes/community-panel.php — posts and comments waiting for a decision (agent space + back office).
 * Expects: $communityQueue (CommunityController::getQueue), $csrfToken
 */
$cmAction = url('community_moderate');
$cmHidden = fn(int $id, string $d) => '<input type="hidden" name="csrf_token" value="' . e($csrfToken) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="decision" value="' . $d . '">';
?>
<div class="cmq">
  <?php if (!$communityQueue['posts'] && !$communityQueue['comments']): ?>
    <div class="sos-calm"><svg class="ico"><use href="img/icons.svg#i-check"/></svg><span>Nothing to review: every community post has its answer.</span></div>
  <?php endif; ?>
  <?php foreach ($communityQueue['posts'] as $p): ?>
  <article class="cmq-item t-<?= strtolower($p->getTopic()) ?>" id="post-<?= $p->getId() ?>" data-mt-scope>
    <header><b translate="no"><?= e($p->getAuthorFullName()) ?></b><span class="cm-topic-tag"><?= e($p->getTopicLabel()) ?></span><span><?= e(NewsFeedController::ago($p->getCreatedAt())) ?></span><?php if ($p->getFlag() === 'unchecked'): ?><span class="badge b-warn">Bad-word check not done: read carefully</span><?php endif; ?></header>
    <?php foreach (preg_split('/\n+/', $p->getContent()) as $line): ?><p data-mt="<?= e($p->getLang()) ?>" dir="auto"><?= e($line) ?></p><?php endforeach; ?>
    <?php if ($p->getImage()): ?><a href="<?= e(url('community_photo', ['id' => $p->getId()])) ?>" target="_blank" rel="noopener"><img src="<?= e(url('community_photo', ['id' => $p->getId()])) ?>" alt="Photo of the post"></a><?php endif; ?>
    <div class="mt-note" data-mt-note hidden></div>
    <div class="cmq-actions">
      <form method="POST" action="<?= e($cmAction) ?>"><?= $cmHidden($p->getId(), 'approve') ?><button class="btn btn-teal btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Approve and publish</button></form>
      <details>
        <summary class="btn btn-ghost btn-sm"><svg class="ico ico-sm"><use href="img/icons.svg#i-close"/></svg>Refuse</summary>
        <form method="POST" action="<?= e($cmAction) ?>" data-validate data-server novalidate><?= $cmHidden($p->getId(), 'reject') ?>
          <div class="field"><label for="reason-<?= $p->getId() ?>">Reason, sent to the author</label><textarea id="reason-<?= $p->getId() ?>" name="reason" class="textarea" required data-min="5" data-max="300" maxlength="300" dir="auto"></textarea><span class="err">5 to 300 characters</span></div>
          <button class="btn btn-primary btn-sm" type="submit">Refuse the post</button>
        </form>
      </details>
    </div>
  </article>
  <?php endforeach; ?>
  <?php foreach ($communityQueue['comments'] as $c): ?>
  <article class="cmq-item" data-mt-scope>
    <header><b translate="no"><?= e($c['full_name']) ?></b><span class="badge b-warn">Comment not checked automatically</span><span><?= e(NewsFeedController::ago($c['created_at'])) ?></span></header>
    <p data-mt="<?= e($c['lang']) ?>" dir="auto"><?= e($c['content']) ?></p>
    <div class="mt-note" data-mt-note hidden></div>
    <div class="cmq-actions">
      <form method="POST" action="<?= e($cmAction) ?>"><?= $cmHidden((int) $c['id'], 'comment_approve') ?><button class="btn btn-teal btn-sm" type="submit">Publish the comment</button></form>
      <form method="POST" action="<?= e($cmAction) ?>"><?= $cmHidden((int) $c['id'], 'comment_delete') ?><button class="btn btn-ghost btn-sm" type="submit">Delete</button></form>
    </div>
  </article>
  <?php endforeach; ?>
</div>
