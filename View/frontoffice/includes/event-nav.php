<?php /* Sections of Win Event. Expects $eventTab: events | events_map | events_calendar | proposals | leaderboard. */ ?>
<nav class="nw-nav ev-nav m-event" aria-label="Win Event sections">
  <div class="container">
    <?php foreach (['events' => ['i-event', 'Events'], 'events_map' => ['i-map', 'Map'], 'events_calendar' => ['i-calendar', 'Calendar'],
                    'proposals' => ['i-flag', 'Proposals'], 'leaderboard' => ['i-chart', 'Leaderboard']] as $route => [$ico, $label]): ?>
    <a href="<?= e(url($route)) ?>"<?= $eventTab === $route ? ' class="active" aria-current="page"' : '' ?>><svg class="ico ico-sm"><use href="img/icons.svg#<?= $ico ?>"/></svg><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</nav>
