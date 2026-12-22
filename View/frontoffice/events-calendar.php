<?php
/**
 * View/frontoffice/events-calendar.php — Win Event: month / week / list view of every scheduled event (A2.7).
 * FullCalendar 6 (free, unpkg pinned + integrity). The events are written by the server in a hidden list, so their
 * titles are translated like everywhere else; js/events-calendar.js reads it.
 * Expects: $events (EventModel[]), $myMap (event id => ParticipationModel)
 */
$eventTab = 'events_calendar';
$page = 'events'; $title = 'Events calendar';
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
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('events')) ?>">Win Event</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Calendar</span></div>
        <h1>Which day suits you?</h1>
        <p>All the scheduled events, by month or by week. Those you are registered to are highlighted; click an event to open its page.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-calendar"/></svg></span>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/event-nav.php'; ?>

<section class="container m-event ev-page">
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <div class="card evc">
    <div class="evc-legend">
      <?php foreach (EventModel::TYPES as $k => $l): ?><span><i class="evc-key t-<?= strtolower($k) ?>"></i><?= e($l) ?></span><?php endforeach; ?>
      <?php if ($myMap): ?><span><i class="evc-key is-mine"></i>My registrations</span><?php endif; ?>
    </div>
    <div data-calendar></div>
    <ul hidden data-calendar-events>
      <?php foreach ($events as $ev): $mine = $myMap[$ev->getId()] ?? null; ?>
      <li data-id="<?= $ev->getId() ?>" data-start="<?= e(date('Y-m-d\TH:i:s', $ev->startsAt())) ?>" data-end="<?= e(date('Y-m-d\TH:i:s', $ev->endsAt())) ?>" data-type="<?= e(strtolower($ev->getType())) ?>"
          data-mine="<?= $mine ? '1' : '' ?>" data-icon="<?= $ev->weatherIcon() ?>" data-url="<?= e(url('event', ['id' => $ev->getId()])) ?>"><bdi data-mt><?= e($ev->getTitle()) ?></bdi></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="https://unpkg.com/fullcalendar@6.1.22/index.global.min.js" integrity="sha256-Zfkn8YAss1QoucXiqNInZjOIConuXqX5p3J/eYknhuo=" crossorigin=""></script>
<script src="js/events-calendar.js?v=<?= filemtime(__DIR__ . '/../js/events-calendar.js') ?>"></script>
</body>
</html>
