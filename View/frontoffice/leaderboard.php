<?php
/**
 * View/frontoffice/leaderboard.php — Win Event: top 10 of the month, how to earn points, the badges (A5.5).
 * Only the first name and an initial are shown.
 * Expects: $ranking (rows id, full_name, governorate, points, attended, badges), $governorate, $myPoints (?array), $badges, $user
 */
$eventTab = 'leaderboard';
$page = 'events'; $title = 'Leaderboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>

</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-event">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('events')) ?>">Win Event</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Leaderboard</span></div>
        <h1>Citizens who make things move</h1>
        <p>Come to the events, propose, vote: every action gives points. The ranking starts again on the first day of each month.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-chart"/></svg></span>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/event-nav.php'; ?>

<section class="container m-event ev-page">
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <div class="with-aside">
    <div>
      <div class="ev-h2-row" style="margin-top:0">
        <h2 class="ev-h2"><?= e(date('M Y')) ?></h2>
        <form method="GET" action="<?= e(BASE_URL) ?>index.php"><input type="hidden" name="action" value="leaderboard">
          <select class="select" name="governorate" data-autosend aria-label="Governorate"><option value="">All of Tunisia</option><?php foreach (AuthController::GOVERNORATES as $g): ?><option value="<?= e($g) ?>" <?= $governorate === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select>
          <noscript><button class="btn btn-navy btn-sm" type="submit">Filter</button></noscript></form>
      </div>
      <?php if (!$ranking): ?>
      <div class="empty"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-chart"/></svg></div><h3>Nobody has points this month yet</h3><p>Attend an event and you will be the first of this list.</p><a class="btn btn-primary btn-sm" href="<?= e(url('events')) ?>">See the events</a></div>
      <?php else: $best = max(1, (int) $ranking[0]['points']); ?>
      <ol class="card evl">
        <?php foreach ($ranking as $i => $r): $isMe = $user && $user->getId() === (int) $r['id']; ?>
        <li class="<?= $i < 3 ? 'top-' . ($i + 1) : '' ?><?= $isMe ? ' is-me' : '' ?>">
          <span class="evl-rank"><?= $i + 1 ?></span>
          <div class="grow"><b><i translate="no"><?= e(CommunityPostModel::publicName($r['full_name'])) ?></i><?= $isMe ? ' <span class="badge b-violet">You</span>' : '' ?></b><small class="muted"><i translate="no"><?= e($r['governorate']) ?></i><?php if ($r['attended']): ?> · <span><?= (int) $r['attended'] ?> event(s) attended</span><?php endif; ?></small>
            <span class="evl-bar"><i style="width:<?= round($r['points'] / $best * 100) ?>%"></i></span></div>
          <span class="evl-badges" aria-hidden="true"><?= e($r['badges']) ?></span>
          <span class="evl-pts"><b><?= (int) $r['points'] ?></b> points</span>
        </li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
    </div>
    <aside class="aside-sticky">
      <?php if ($myPoints): ?>
      <a class="card card-pad evl-mine" href="<?= e(url('account')) ?>#t-points"><span>My points</span><b><?= $myPoints['total'] ?></b><small>See my badges and my history</small></a>
      <?php endif; ?>
      <div class="card card-pad">
        <h3 style="font-size:16px">How to earn points</h3>
        <ul class="evl-how">
          <?php foreach (['Your proposal is accepted' => 30, 'You attend an event' => 10, 'A proposal you voted for is accepted' => 5, 'You cancel less than 24 h before' => -2, 'You have a place and do not come' => -5] as $t => $n): ?>
          <li><span><?= $t ?></span><b class="<?= $n < 0 ? 'is-minus' : '' ?>"><?= $n > 0 ? '+' . $n : '−' . -$n ?></b></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="card card-pad">
        <h3 style="font-size:16px">Badges</h3>
        <ul class="evl-how"><?php foreach ($badges as $b): ?><li><i class="evl-ico" aria-hidden="true"><?= e($b['icon']) ?></i><span class="grow"><b><?= e($b['name']) ?></b><small class="muted"><?= e($b['description']) ?></small></span></li><?php endforeach; ?></ul>
      </div>
    </aside>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>

</body>
</html>
