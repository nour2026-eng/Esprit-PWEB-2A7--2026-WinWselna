<?php /* Sections of Win Event. Expects $eventTab: events | events_map | events_calendar | proposals | leaderboard. */ ?>
<nav class="nw-nav ev-nav m-event" aria-label="Win Event sections">
  <div class="container">
    <?php foreach (['events' => ['i-event', 'Events'], 'events_map' => ['i-map', 'Map'], 'events_calendar' => ['i-calendar', 'Calendar'],
                    'proposals' => ['i-flag', 'Proposals'], 'leaderboard' => ['i-trophy', 'Leaderboard']] as $route => [$ico, $label]): ?>
    <a href="<?= e(url($route)) ?>"<?= $eventTab === $route ? ' class="active" aria-current="page"' : '' ?>><?= ico($ico, 'ico ico-sm') ?><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</nav>
