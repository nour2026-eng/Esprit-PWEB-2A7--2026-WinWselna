<?php
/* Sidebar — the calling page sets $page; isActive() marks the current link.
   The back office is for administrators only: every route is protected by AuthController::requireRole(['ADMIN'])
   in index.php (agents work from their agent space on the website). */
if (!function_exists('isActive')) {
  function isActive($name) {
    global $page;
    return (isset($page) && $page === $name) ? 'active' : '';
  }
}
$sbMenu = [
  // section => [route, page, icon, text, module class]
  'Win Account'   => [['admin_users', 'users', 'users', 'Users & roles', 'm-user']],
  'Win News'      => [['admin_categories', 'categories', 'layers', 'Categories', 'm-news'], ['admin_articles', 'articles', 'news', 'Articles', 'm-news'], ['admin_community', 'community', 'chat', 'Community', 'm-news'], ['admin_news_stats', 'news-stats', 'chart', 'Statistics', 'm-news']],
  'Win Projects'  => [['admin_projects', 'projects', 'projects', 'Projects', 'm-projects'], ['admin_milestones', 'milestones', 'flag', 'Milestones', 'm-projects']],
  'Win Safe'      => [['admin_reclamations', 'reclamations', 'safe', 'Reclamations', 'm-safe'], ['admin_responses', 'responses', 'reply', 'Responses', 'm-safe']],
  'Win Transport' => [['admin_lines', 'lines', 'transport', 'Transport lines', 'm-transport'], ['admin_tickets', 'tickets', 'ticket', 'Tickets', 'm-transport']],
  'Win Event'     => [['admin_events', 'events', 'event', 'Events', 'm-event'], ['admin_proposals', 'proposals', 'flag', 'Proposals', 'm-event'], ['admin_participations', 'participations', 'users', 'Participations', 'm-event'], ['admin_checkin', 'checkin', 'qr', 'Check-in (scan)', 'm-event'], ['admin_event_stats', 'event-stats', 'chart', 'Statistics', 'm-event']],
  'Win Jobs'      => [['admin_job_offers', 'job-offers', 'jobs', 'Job offers', 'm-jobs'], ['admin_applications', 'applications', 'file', 'Applications', 'm-jobs']],
];
?>
<aside class="sidebar" aria-label="Dashboard navigation">
  <a href="<?= e(url('admin')) ?>" class="sb-brand"><span class="logo-disc"><img class="logo-l" src="img/logo.svg" alt=""><img class="logo-d" src="img/logo-white.svg" alt=""></span><div>WIN WSELNA<span>?</span><small>Administrator</small></div></a>
  <nav class="sb-nav">
    <a href="<?= e(url('admin')) ?>" class="sb-link <?= isActive('dashboard') ?>"><img class="ico" src="img/ico/dashboard.svg" alt="">Dashboard</a>
    <?php foreach ($sbMenu as $section => $links): ?>
      <div class="sb-label"><?= e($section) ?></div>
      <?php foreach ($links as $l): ?>
        <a href="<?= e(url($l[0])) ?>" class="sb-link <?= $l[4] ?> <?= isActive($l[1]) ?>"><?= ico($l[2], 'ico') ?><?= e($l[3]) ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>

    <div class="sb-label">My account</div>
    <a href="<?= e(url('admin_profile')) ?>" class="sb-link <?= isActive('profile') ?>"><img class="ico" src="img/ico/user.svg" alt="">My profile</a>
    <a href="<?= e(url('home')) ?>" class="sb-link"><img class="ico" src="img/ico/globe.svg" alt="">View the website</a>
    <a href="<?= e(url('logout')) ?>" class="sb-link"><img class="ico" src="img/ico/logout.svg" alt="">Log out</a>
  </nav>
  <div class="sb-foot"><div class="sb-help"><span class="am3"><img src="img/am3.webp" alt=""></span><div><b>3am Win</b><br>Session expires after 30 min of inactivity</div></div></div>
</aside>
<div class="overlay"></div>
