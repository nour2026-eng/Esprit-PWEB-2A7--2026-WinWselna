<?php
/**
 * View/frontoffice/community.php — Win News, the community: citizens write, everybody reacts and comments.
 * A post is visible here only after an agent or an administrator approved it (CommunityController).
 * Expects: $user (?UserModel), $viewerId, $posts (CommunityPostModel[]), $hasMore, $comments, $onlyPost (?), $filters,
 *          $topicCounts, $myPosts, $errors, $old, $csrfToken
 */
$page = 'news'; $title = 'Community'; $newsTab = 'community';
$isCitizen = $user && $user->getRole() === 'CLIENT';
$total = array_sum($topicCounts);
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$topicIcon = ['NEIGHBOURHOOD' => '🏡', 'IDEA' => '💡', 'QUESTION' => '❓', 'GOOD_NEWS' => '🎉', 'MUTUAL_AID' => '🤝'];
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

<section class="page-head cm-head">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('news')) ?>">Win News</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Community</span></div>
        <h1>Your street has a voice.</h1>
        <p>Ideas, questions, good news and helping hands, from citizens to citizens. Write in Arabic, French, English or Darija: everyone reads it in their own language.</p>
      </div>
      <div class="cm-cloud" aria-hidden="true" translate="no"><span>💡</span><span>👏</span><span>🏡</span><span>🤝</span><span>❤️</span></div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/news-nav.php'; ?>

<section class="container cm-page" data-community data-csrf="<?= e($csrfToken) ?>" data-react-url="<?= e(url('community_react')) ?>" data-comment-url="<?= e(url('community_comment')) ?>" data-delete-url="<?= e(url('community_comment_delete')) ?>" data-comments-url="<?= e(url('community_comments')) ?>" data-login="<?= $user ? '' : e(url('login')) ?>">
  <?php require __DIR__ . '/includes/flash.php'; ?>
  <div class="with-aside">
    <div class="cm-main">

      <!-- ===== Write ===== -->
      <?php if ($onlyPost): ?>
        <a class="link-arrow cm-back" href="<?= e(url('community')) ?>"><svg class="ico ico-sm cm-flip"><use href="img/icons.svg#i-arrow"/></svg>All the posts</a>
      <?php elseif ($isCitizen): ?>
      <form class="card cm-write" id="write" method="POST" action="<?= e(url('community_save')) ?>" enctype="multipart/form-data" data-validate data-server novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) PHOTO_MAX_BYTES ?>">
        <div class="cm-write-top">
          <?= avatar($user->getId(), $user->getImage(), $user->getInitials(), 'width:46px;height:46px;background:linear-gradient(135deg,var(--navy),var(--teal))') ?>
          <div class="field<?= $fe('content') ?>">
            <label class="sr-only" for="cm-content">Your post</label>
            <textarea id="cm-content" name="content" class="textarea" dir="auto" required data-min="<?= CommunityController::POST_MIN ?>" data-max="<?= CommunityController::POST_MAX ?>" maxlength="<?= CommunityController::POST_MAX ?>" placeholder="What is happening around you?" data-cm-count="cm-left"><?= e($old['content'] ?? '') ?></textarea>
            <span class="err">Write between <?= CommunityController::POST_MIN ?> and <?= CommunityController::POST_MAX ?> characters.</span><?= $fm('content') ?>
          </div>
        </div>
        <div class="field cm-topics-field<?= $fe('topic') ?>">
          <fieldset class="cm-topics"><legend class="sr-only">Topic</legend>
            <?php foreach (CommunityPostModel::TOPICS as $k => $l): ?>
            <label class="cm-topic t-<?= strtolower($k) ?>"><input type="radio" name="topic" value="<?= $k ?>" <?= ($old['topic'] ?? 'NEIGHBOURHOOD') === $k ? 'checked' : '' ?>><span><i translate="no"><?= $topicIcon[$k] ?></i><?= e($l) ?></span></label>
            <?php endforeach; ?>
          </fieldset><?= $fm('topic') ?>
        </div>
        <div class="cm-preview" data-cm-preview hidden><img alt="Your photo"><button type="button" class="btn btn-light btn-icon" data-cm-nophoto title="Remove the photo"><svg class="ico ico-sm"><use href="img/icons.svg#i-close"/></svg></button></div>
        <?= $fm('photo') ?>
        <div class="cm-write-foot">
          <label class="btn btn-ghost btn-sm"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="sr-only" data-cm-photo><svg class="ico ico-sm"><use href="img/icons.svg#i-upload"/></svg>Add a photo</label>
          <small class="muted" id="cm-left" translate="no"></small>
          <button class="btn btn-primary" type="submit">Send for approval<svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg></button>
        </div>
      </form>
      <?php elseif (!$user): ?>
      <div class="card cm-write cm-invite" id="write"><span class="cm-invite-ico" translate="no">✍️</span><div class="grow"><b>Something to say?</b><p>Log in to write a post, react and comment. Reading is open to everyone.</p></div><a class="btn btn-primary" href="<?= e(url('login')) ?>">Log in</a></div>
      <?php else: ?>
      <div class="card cm-write cm-invite"><span class="cm-invite-ico" translate="no">🏛️</span><div class="grow"><b>You are here as the municipality</b><p>Your comments carry a badge. Posts waiting for approval are in your own space.</p></div><a class="btn btn-navy" href="<?= e($user->getRole() === 'ADMIN' ? url('admin_community') : url('agent') . '#t-news') ?>">Review the posts</a></div>
      <?php endif; ?>

      <!-- ===== Feed ===== -->
      <?php if (!$onlyPost && $total): ?>
      <div class="cm-sort">
        <h2><?= $filters['topic'] !== '' ? e(CommunityPostModel::TOPICS[$filters['topic']]) : 'Latest from the community' ?></h2>
        <div class="hl-switch" role="group" aria-label="Sort by">
          <?php foreach (['latest' => 'Latest', 'popular' => 'Most popular'] as $k => $l): ?><a href="<?= e(url('community', array_filter(['topic' => $filters['topic'], 'sort' => $k === 'popular' ? $k : '']))) ?>" class="<?= $filters['sort'] === $k ? 'active' : '' ?>"><?= $l ?></a><?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <?php if (!$posts): ?>
        <div class="empty"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-chat"/></svg></div><h3>No post here yet</h3><p>Be the first to write: a photo of your street, a question, a thank-you to a neighbour.</p></div>
      <?php endif; ?>
      <div class="cm-feed" data-cm-feed>
      <?php foreach ($posts as $p): $postOwner = $p->getUserId(); $postId = $p->getId(); $thread = $comments[$postId] ?? []; $n = $p->getCommentsCount();
            $shown = 0; foreach ($thread as $c) { $shown += 1 + count($c['replies']); } ?>
        <article class="card cm-post t-<?= strtolower($p->getTopic()) ?>" id="post-<?= $postId ?>" data-cm-post="<?= $postId ?>">
          <header class="cm-post-head">
            <span class="avatar cm-av av-<?= $postOwner % 6 ?>" translate="no"><?= e(CommunityPostModel::initials($p->getAuthorFullName())) ?></span>
            <div class="grow"><b translate="no"><?= e($p->getAuthorName()) ?></b><small><?= $p->getAuthorGovernorate() !== '' ? e($p->getAuthorGovernorate()) . ' · ' : '' ?><?= e(NewsFeedController::ago($p->getDate())) ?></small></div>
            <a class="cm-topic-tag" href="<?= e(url('community', ['topic' => $p->getTopic()])) ?>"><i translate="no"><?= $topicIcon[$p->getTopic()] ?></i><?= e($p->getTopicLabel()) ?></a>
          </header>
          <div class="cm-post-text<?= mb_strlen($p->getContent()) < 110 && !$p->getImage() ? ' is-short' : '' ?>" data-mt-scope>
            <?php foreach (preg_split('/\n+/', $p->getContent()) as $line): ?><p data-mt="<?= e($p->getLang()) ?>" dir="auto"><?= e($line) ?></p><?php endforeach; ?>
            <div class="mt-note" data-mt-note hidden></div>
          </div>
          <?php if ($p->getImage()): ?><a class="cm-post-img" href="<?= e(url('community_photo', ['id' => $postId])) ?>" target="_blank" rel="noopener"><img src="<?= e(url('community_photo', ['id' => $postId])) ?>" alt="Photo of the post" loading="lazy"></a><?php endif; ?>
          <div class="cm-bar">
            <div class="cm-reacts" role="group" aria-label="React to this post">
              <?php foreach (CommunityPostModel::REACTIONS as $k => [$emoji, $l]): $mine = $p->getMyReaction() === $k; ?>
              <button type="button" class="cm-react" data-cm-react="<?= $k ?>" aria-pressed="<?= $mine ? 'true' : 'false' ?>" title="<?= $l ?>" aria-label="<?= $l ?>"><span translate="no"><?= $emoji ?></span></button>
              <?php endforeach; ?>
              <span class="cm-total" data-cm-total translate="no"<?= $p->getReactionsTotal() ? '' : ' hidden' ?>><?= $p->getReactionsTotal() ?></span>
            </div>
            <button type="button" class="cm-act" data-cm-focus><svg class="ico ico-sm"><use href="img/icons.svg#i-chat"/></svg><span>Comments</span> <b data-cm-n translate="no"><?= $n ?></b></button>
            <button type="button" class="cm-act" data-cm-share="<?= e(absoluteUrl('community', ['post' => $postId])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg><span>Share</span></button>
            <?php if ($viewerId === $postOwner || AuthController::isStaff()): ?>
            <form method="POST" action="<?= e(url('community_delete')) ?>" data-confirm="The post, its photo and its comments will be deleted for everyone." data-confirm-title="Delete this post?" data-confirm-ok="Yes, delete"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $postId ?>"><button class="cm-act is-del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button></form>
            <?php endif; ?>
          </div>
          <div class="cm-comments">
            <button type="button" class="cm-all" data-cm-all<?= $n > $shown ? '' : ' hidden' ?>>See all the comments</button>
            <div data-cm-thread><?php require __DIR__ . '/includes/community-comments.php'; ?></div>
            <?php if ($user): ?>
            <form class="cm-form" data-cm-form>
              <span class="avatar cm-av av-<?= $viewerId % 6 ?>" translate="no"><?= e($user->getInitials()) ?></span>
              <div class="cm-form-box">
                <div class="cm-replying" data-cm-replying hidden><span>Replying to <b data-name translate="no"></b></span><button type="button" data-cm-unreply aria-label="Cancel the reply"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
                <textarea name="content" rows="1" maxlength="<?= CommunityController::COMMENT_MAX ?>" dir="auto" placeholder="Write a comment…" aria-label="Write a comment"></textarea>
                <button type="submit" aria-label="Send the comment"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg></button>
              </div>
              <p class="cm-form-err" role="alert" data-cm-err hidden></p>
            </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
      </div>
      <?php if ($hasMore): ?><a class="btn btn-ghost cm-next" data-cm-next href="<?= e(url('community', array_filter(['topic' => $filters['topic'], 'sort' => $filters['sort'] === 'popular' ? 'popular' : '', 'page' => $filters['page'] + 1]))) ?>">Show more posts</a><?php endif; ?>
    </div>

    <!-- ===== Aside ===== -->
    <aside class="aside-sticky">
      <?php if ($myPosts): ?>
      <div class="card card-pad">
        <h3 class="cm-aside-h">My posts</h3>
        <?php foreach ($myPosts as $p): [$badge, $label] = CommunityPostModel::STATUSES[$p->getStatus()]; ?>
        <div class="cm-mine">
          <p translate="no" dir="auto"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', $p->getContent()), 0, 90, '…')) ?></p>
          <div class="flex between"><span class="badge <?= $badge ?>"><?= $label ?></span>
            <?php if ($p->getStatus() === 'APPROVED'): ?><a class="cm-mine-link" href="<?= e(url('community', ['post' => $p->getId()])) ?>">Open</a>
            <?php else: ?><form method="POST" action="<?= e(url('community_delete')) ?>" data-confirm="This post will be deleted." data-confirm-title="Delete this post?" data-confirm-ok="Yes, delete"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $p->getId() ?>"><button type="submit" class="link-btn">Delete</button></form><?php endif; ?></div>
          <?php if ($p->getStatus() === 'REJECTED'): ?><small class="cm-reason"><b>Reason:</b> <span data-mt dir="auto"><?= e($p->getRejectReason()) ?></span></small><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <nav class="card card-pad" aria-label="Topics">
        <h3 class="cm-aside-h">Topics</h3>
        <a class="cm-tlink<?= $filters['topic'] === '' ? ' active' : '' ?>" href="<?= e(url('community')) ?>"><i translate="no">💬</i>All the posts<b translate="no"><?= $total ?></b></a>
        <?php foreach (CommunityPostModel::TOPICS as $k => $l): ?>
        <a class="cm-tlink t-<?= strtolower($k) ?><?= $filters['topic'] === $k ? ' active' : '' ?>" href="<?= e(url('community', ['topic' => $k])) ?>"><i translate="no"><?= $topicIcon[$k] ?></i><?= e($l) ?><b translate="no"><?= (int) ($topicCounts[$k] ?? 0) ?></b></a>
        <?php endforeach; ?>
      </nav>
      <div class="card card-pad cm-rules">
        <h3 class="cm-aside-h">House rules</h3>
        <p>Every post is read by our team before it appears.</p>
        <p>Criticise ideas and services, never people. Insults are refused automatically, in every language.</p>
        <p>Ask before you photograph someone. Never publish a phone number or an address.</p>
        <p>An emergency? Do not post it: <a href="<?= e(url('sos')) ?>">open the SOS page</a>.</p>
      </div>
    </aside>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="js/community.js?v=<?= filemtime(__DIR__ . '/../js/community.js') ?>"></script>
</body>
</html>
